<?php

namespace EventEspresso\core\services\payments;

use EE_Error;
use EE_Payment;
use EE_Payment_Method;
use EE_Processor_Base;
use EE_Transaction;
use EEM_Payment;
use EEM_Payment_Method;
use EventEspresso\core\exceptions\TemporaryPaymentFailureException;
use EventEspresso\core\services\database\NamedLock;
use InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * Class PaymentClaim
 * Guarantees a single Event Espresso payment per processor transaction ID across every channel that may
 * report it (checkout, notification, retry, admin). Callers for the same processor transaction ID are
 * serialised with a database named lock; under it a finalized payment is returned without contacting the
 * processor, otherwise a gateway-supplied verification step populates the payment, and PaymentPostProcessor
 * saves it and updates the transaction once.
 *
 * @package    Event Espresso
 * @subpackage core/services/payments
 * @author     Tony Warwick
 * @since      5.0.64
 */
class PaymentClaim
{
    const UPDATE_HOOK = 'AHEE__EE_Payment_Processor__update_txn_based_on_payment';

    private EEM_Payment $payment_model;

    private NamedLock $lock;

    private PaymentPostProcessor $post_processor;

    /**
     * processor transaction IDs whose lock this request keeps past claimAtCheckout(), keyed by ID
     */
    private array $retained_locks = [];


    public function __construct(EEM_Payment $payment_model, NamedLock $lock, PaymentPostProcessor $post_processor)
    {
        $this->payment_model  = $payment_model;
        $this->lock           = $lock;
        $this->post_processor = $post_processor;
    }


    /**
     * The payment carrying this processor transaction ID for this payment method, in any transaction;
     * a finalized one is preferred over a placeholder.
     *
     * @param EE_Payment_Method $payment_method
     * @param string            $processor_txn_id
     * @return EE_Payment|null
     * @throws EE_Error
     * @throws ReflectionException
     */
    public function findPayment(EE_Payment_Method $payment_method, string $processor_txn_id): ?EE_Payment
    {
        $payments = $this->payment_model->get_all(
            [
                [
                    'PMD_ID'              => $payment_method->ID(),
                    'PAY_txn_id_chq_nmbr' => $processor_txn_id,
                ],
                'order_by' => ['PAY_ID' => 'ASC'],
            ]
        );
        foreach ($payments as $payment) {
            if ($this->isFinal($payment)) {
                return $payment;
            }
        }
        $first = reset($payments);
        return $first instanceof EE_Payment ? $first : null;
    }


    /**
     * Whether a payment's outcome is settled; pending and failed payments get re-verified when reported again.
     *
     * @param EE_Payment $payment
     * @return bool
     * @throws EE_Error
     */
    public function isFinal(EE_Payment $payment): bool
    {
        return $this->payment_model->isFinalStatus((string) $payment->status());
    }


    /**
     * Records a processor-reported payment from a notification, cron retry or admin action.
     *
     * @param EE_Transaction    $transaction
     * @param EE_Payment_Method $payment_method
     * @param string            $processor_txn_id
     * @param callable          $verify callable(EE_Payment): void populating status, amount, gateway response;
     *                                  runs only when no finalized payment exists; a throw leaves nothing saved
     * @return PaymentClaimResult
     * @throws TemporaryPaymentFailureException when the lock wait timed out or post-processing failed after save
     * @throws InvalidArgumentException when the processor transaction ID is empty
     * @throws EE_Error when the processor transaction ID belongs to another transaction
     * @throws ReflectionException
     */
    public function record(
        EE_Transaction $transaction,
        EE_Payment_Method $payment_method,
        string $processor_txn_id,
        callable $verify
    ): PaymentClaimResult {
        EE_Processor_Base::set_IPN(true);
        $this->acquireLock($processor_txn_id);
        try {
            $transaction = $this->freshTransaction($transaction);
            // a finalized payment (the common duplicate case) is post-processed under the lock too, so a
            // concurrent delivery cannot run the transaction update, and its notification hooks, a second time
            $existing = $this->findPayment($payment_method, $processor_txn_id);
            $this->assertNotClaimedElsewhere($existing, $transaction, $processor_txn_id);
            if ($existing instanceof EE_Payment && $this->isFinal($existing)) {
                return new PaymentClaimResult($existing, $this->postProcess($transaction, $existing), false);
            }
            $payment = $existing ?? $this->newPlaceholder($transaction, $payment_method, $processor_txn_id);
            $verify($payment);
            return new PaymentClaimResult(
                $payment,
                $this->postProcess($transaction, $payment),
                $existing === null
            );
        } finally {
            $this->lock->release($this->lockKey($processor_txn_id));
        }
    }


    /**
     * Claims the processor transaction ID on the checkout placeholder so a concurrent notification finalizes
     * that row instead of creating another. No transaction update here: PaymentProcessor::processPayment()
     * runs it after the gateway returns, and the lock is kept until that update has fired its hooks (see
     * retainLock()), so a notification for the same ID then finds the payment already absorbed.
     *
     * @param EE_Payment $placeholder      the payment passed to do_direct_payment()
     * @param string     $processor_txn_id
     * @param callable   $verify           callable(EE_Payment): void
     * @return EE_Payment the placeholder, or an existing payment for the same processor transaction ID
     *                     (finalized, or a pending row now populated by $verify) the caller must use instead
     * @throws TemporaryPaymentFailureException when the lock wait timed out
     * @throws InvalidArgumentException when the processor transaction ID is empty
     * @throws EE_Error when the processor transaction ID belongs to another transaction
     * @throws ReflectionException
     */
    public function claimAtCheckout(EE_Payment $placeholder, string $processor_txn_id, callable $verify): EE_Payment
    {
        $this->acquireLock($processor_txn_id);
        try {
            $claimed = $this->claimRow($placeholder, $processor_txn_id, $verify);
        } catch (Throwable $e) {
            $this->lock->release($this->lockKey($processor_txn_id));
            throw $e;
        }
        $this->retainLock($processor_txn_id);
        return $claimed;
    }


    /**
     * Releases a lock kept by claimAtCheckout() once the caller's transaction update has run for the payment.
     * Hooked to PaymentClaim::UPDATE_HOOK after every other listener.
     *
     * @param mixed           $transaction unused
     * @param EE_Payment|null $payment
     */
    public function releaseAfterTransactionUpdate($transaction, $payment = null): void
    {
        $processor_txn_id = $payment instanceof EE_Payment ? (string) $payment->txn_id_chq_nmbr() : '';
        if (isset($this->retained_locks[ $processor_txn_id ])) {
            $this->releaseRetainedLock($processor_txn_id);
        }
    }


    /**
     * Shutdown fallback for a checkout request that never reached its transaction update (a throw after the
     * claim, or a caller that skips the update).
     */
    public function releaseRetainedLocks(): void
    {
        foreach (array_keys($this->retained_locks) as $processor_txn_id) {
            $this->releaseRetainedLock((string) $processor_txn_id);
        }
    }


    /**
     * Under the lock: another channel may already have recorded a payment for this processor transaction ID
     * on a different row, in which case checkout converges on it (a finalized one as-is, a pending one
     * populated by $verify) so it never creates a second payment for the same ID.
     *
     * @param EE_Payment $placeholder
     * @param string     $processor_txn_id
     * @param callable   $verify
     * @return EE_Payment
     * @throws EE_Error
     * @throws ReflectionException
     */
    private function claimRow(EE_Payment $placeholder, string $processor_txn_id, callable $verify): EE_Payment
    {
        $payment_method = $placeholder->payment_method();
        $existing       = $payment_method instanceof EE_Payment_Method
            ? $this->findPayment($payment_method, $processor_txn_id)
            : null;
        $transaction = $placeholder->transaction();
        if ($transaction instanceof EE_Transaction) {
            $this->assertNotClaimedElsewhere($existing, $transaction, $processor_txn_id);
        }
        if ($existing instanceof EE_Payment && $existing->ID() !== $placeholder->ID()) {
            if (! $this->isFinal($existing)) {
                $verify($existing);
            }
            return $existing;
        }
        $placeholder->set_txn_id_chq_nmbr($processor_txn_id);
        $placeholder->save();
        $verify($placeholder);
        return $placeholder;
    }


    /**
     * The caller of claimAtCheckout() (EE_PMT_Base, then PaymentProcessor::processPayment()) saves the payment
     * and updates the transaction after do_direct_payment() returns. Keeping the lock through that phase makes
     * a notification for the same processor transaction ID wait (or answer "retry later" after the lock
     * timeout) until the update and its hooks have finished, so it then finds the transaction has absorbed the
     * payment and records a duplicate instead of a second update.
     *
     * @param string $processor_txn_id
     */
    private function retainLock(string $processor_txn_id): void
    {
        // GET_LOCK nests on one connection: give back this extra hold so the retained one is the only release
        if (isset($this->retained_locks[ $processor_txn_id ])) {
            $this->lock->release($this->lockKey($processor_txn_id));
            return;
        }
        $this->retained_locks[ $processor_txn_id ] = true;
        add_action(PaymentClaim::UPDATE_HOOK, [$this, 'releaseAfterTransactionUpdate'], PHP_INT_MAX, 2);
        add_action('shutdown', [$this, 'releaseRetainedLocks']);
    }


    private function releaseRetainedLock(string $processor_txn_id): void
    {
        unset($this->retained_locks[ $processor_txn_id ]);
        $this->lock->release($this->lockKey($processor_txn_id));
    }


    /**
     * Recording against, or converging on, a payment of another transaction would misattribute the money.
     *
     * @param EE_Payment|null $existing
     * @param EE_Transaction  $transaction
     * @param string          $processor_txn_id
     * @throws EE_Error
     */
    private function assertNotClaimedElsewhere(
        ?EE_Payment $existing,
        EE_Transaction $transaction,
        string $processor_txn_id
    ): void {
        if ($existing instanceof EE_Payment && $existing->TXN_ID() !== $transaction->ID()) {
            throw new EE_Error(
                sprintf(
                    /* translators: 1: processor transaction ID, 2: Event Espresso transaction ID */
                    esc_html__(
                        'Processor transaction ID "%1$s" is already recorded against transaction #%2$d.',
                        'event_espresso'
                    ),
                    esc_html($processor_txn_id),
                    absint($existing->TXN_ID())
                )
            );
        }
    }


    /**
     * @param string $processor_txn_id
     * @throws InvalidArgumentException
     * @throws TemporaryPaymentFailureException
     */
    private function acquireLock(string $processor_txn_id): void
    {
        // an empty ID would match every payment saved without one
        if ($processor_txn_id === '') {
            throw new InvalidArgumentException(
                esc_html__('A processor transaction ID is required to claim a payment.', 'event_espresso')
            );
        }
        if (! $this->lock->acquire($this->lockKey($processor_txn_id), NamedLock::DEFAULT_TIMEOUT)) {
            throw new TemporaryPaymentFailureException(
                esc_html__('This processor transaction is being recorded by another request.', 'event_espresso')
            );
        }
    }


    /**
     * A failure after the payment was saved must reach the processor as "retry later", not as a rejection,
     * because the helper runs inside the gateway's notification handler.
     *
     * @param EE_Transaction $transaction
     * @param EE_Payment     $payment
     * @return string
     * @throws TemporaryPaymentFailureException
     */
    private function postProcess(EE_Transaction $transaction, EE_Payment $payment): string
    {
        try {
            return $this->post_processor->record($transaction, $payment);
        } catch (Throwable $e) {
            throw new TemporaryPaymentFailureException(
                esc_html__(
                    'The payment was saved but the transaction could not be updated; the processor should retry.',
                    'event_espresso'
                ),
                0,
                $e
            );
        }
    }


    /**
     * @param EE_Transaction    $transaction
     * @param EE_Payment_Method $payment_method
     * @param string            $processor_txn_id
     * @return EE_Payment unsaved
     * @throws EE_Error
     * @throws ReflectionException
     */
    private function newPlaceholder(
        EE_Transaction $transaction,
        EE_Payment_Method $payment_method,
        string $processor_txn_id
    ): EE_Payment {
        return EE_Payment::new_instance(
            [
                'TXN_ID'              => $transaction->ID(),
                'PMD_ID'              => $payment_method->ID(),
                'STS_ID'              => EEM_Payment::status_id_failed,
                'PAY_source'          => EEM_Payment_Method::scope_cart,
                'PAY_amount'          => 0.0,
                'PAY_timestamp'       => time(),
                'PAY_txn_id_chq_nmbr' => $processor_txn_id,
            ]
        );
    }


    /**
     * The transaction as currently saved: the caller may have loaded it before another request, which held the
     * lock, updated it, and a stale TXN_paid would make that payment look unabsorbed and re-run the update.
     *
     * @param EE_Transaction $transaction
     * @return EE_Transaction
     * @throws EE_Error
     * @throws ReflectionException
     */
    private function freshTransaction(EE_Transaction $transaction): EE_Transaction
    {
        $fresh = $transaction->get_model()->refresh_entity_map_from_db($transaction->ID());
        return $fresh instanceof EE_Transaction ? $fresh : $transaction;
    }


    private function lockKey(string $processor_txn_id): string
    {
        return 'claim_' . $processor_txn_id;
    }
}
