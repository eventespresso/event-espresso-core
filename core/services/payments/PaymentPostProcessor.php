<?php

namespace EventEspresso\core\services\payments;

use EE_Error;
use EE_Payment;
use EE_Transaction;
use EE_Transaction_Payments;
use EEH_Money;
use EEM_Payment;
use EEM_Registration;
use EventEspresso\core\services\payments\notifications\PaymentNotificationOutcome;
use ReflectionException;

/**
 * Class PaymentPostProcessor
 * The exactly-once rule for payments reported out of band: save the payment, then update the transaction
 * (with the IPN flag, so a locked transaction is deferred to cron) only when the payment's status changed,
 * the transaction demonstrably never absorbed the payment, or an earlier update of it never finished.
 * Shared by PaymentClaim and the notification dispatcher so a notification is post-processed once per
 * request regardless of which path recorded it.
 *
 * @package    Event Espresso
 * @subpackage core/services/payments
 * @author     Tony Warwick
 * @since      5.0.64
 */
class PaymentPostProcessor
{
    const DEFERRAL_HOOK = 'AHEE__EE_Cron_Tasks__update_transaction_with_payment_2';

    // payment extra meta present while record() runs the transaction update; left behind if that update throws
    const META_UPDATE_IN_PROGRESS = 'payment_update_in_progress';

    private PaymentProcessor $payment_processor;

    private EE_Transaction_Payments $transaction_payments;

    private EEM_Payment $payment_model;


    public function __construct(
        PaymentProcessor $payment_processor,
        EE_Transaction_Payments $transaction_payments,
        EEM_Payment $payment_model
    ) {
        $this->payment_processor    = $payment_processor;
        $this->transaction_payments = $transaction_payments;
        $this->payment_model        = $payment_model;
    }


    /**
     * Saves the payment and runs the IPN-flagged transaction update at most once for its current state.
     * A finalized payment keeps its saved status, as in PaymentClaim::record(), so a late or replayed notice
     * cannot reverse it. EE_Processor_Base::set_IPN(true) must already have been called by the caller.
     *
     * @param EE_Transaction $transaction
     * @param EE_Payment     $payment
     * @return string PaymentNotificationOutcome::RECORDED | RECOVERED | DUPLICATE | DEFERRED
     * @throws EE_Error
     * @throws ReflectionException
     */
    public function record(EE_Transaction $transaction, EE_Payment $payment): string
    {
        // read before save() overwrites it
        $saved_status   = $this->savedStatus($payment);
        $status_changed = $saved_status !== (string) $payment->status();
        if ($status_changed && $this->payment_model->isFinalStatus($saved_status)) {
            // the shared entity-map object goes back to the saved status, which the gateway log then reports
            $payment->set_status($saved_status);
            return PaymentNotificationOutcome::DUPLICATE;
        }
        // outside WP_DEBUG a failed write returns false instead of throwing; callers turn this into a retry
        if ($payment->save() === false || ! $payment->ID()) {
            throw new EE_Error(esc_html__('The payment could not be saved.', 'event_espresso'));
        }
        // an earlier request hit a locked transaction: the pending cron event owns the update and its hooks
        if ($this->deferralPending($transaction, $payment)) {
            return PaymentNotificationOutcome::DEFERRED;
        }
        if (
            ! $status_changed
            && ! $payment->get_extra_meta(PaymentPostProcessor::META_UPDATE_IN_PROGRESS, true)
            && ! $this->transactionHasNotAbsorbed($transaction, $payment)
        ) {
            return PaymentNotificationOutcome::DUPLICATE;
        }
        $payment->update_extra_meta(PaymentPostProcessor::META_UPDATE_IN_PROGRESS, true);
        // the callee owns the is_locked() check and schedules the deferral itself
        $this->payment_processor->updateTransactionBasedOnPayment($transaction, $payment, true, true);
        // finished, or handed to the cron job, which owns the update from here
        $payment->delete_extra_meta(PaymentPostProcessor::META_UPDATE_IN_PROGRESS);
        if ($this->deferralPending($transaction, $payment)) {
            return PaymentNotificationOutcome::DEFERRED;
        }
        return $status_changed ? PaymentNotificationOutcome::RECORDED : PaymentNotificationOutcome::RECOVERED;
    }


    /**
     * The status in the saved row, or '' for a new payment, so a new payment always counts as changed.
     * Reading the row (rather than EE_Payment::statusHasChanged()) keeps the rule correct for a payment object
     * that was created earlier in the same process and reported again.
     *
     * @param EE_Payment $payment
     * @return string
     * @throws EE_Error
     * @throws ReflectionException
     */
    private function savedStatus(EE_Payment $payment): string
    {
        return $payment->ID()
            ? (string) $this->payment_model->get_var([['PAY_ID' => $payment->ID()]], 'STS_ID')
            : '';
    }


    /**
     * @param EE_Transaction $transaction
     * @param EE_Payment     $payment
     * @return bool
     * @throws EE_Error
     * @throws ReflectionException
     */
    private function deferralPending(EE_Transaction $transaction, EE_Payment $payment): bool
    {
        return (bool) wp_next_scheduled(
            PaymentPostProcessor::DEFERRAL_HOOK,
            [$transaction->ID(), $payment->ID()]
        );
    }


    /**
     * Retry-convergence rule: true when an earlier update of this payment died part way through.
     * (a) the sum of approved payments differs from TXN_paid (failed before the totals were written), or
     * (b) a registration this payment paid in full is still pending payment (failed after the totals
     * but before registration statuses were updated). Both re-runs are data-idempotent.
     *
     * @param EE_Transaction $transaction
     * @param EE_Payment     $payment
     * @return bool
     * @throws EE_Error
     * @throws ReflectionException
     */
    private function transactionHasNotAbsorbed(EE_Transaction $transaction, EE_Payment $payment): bool
    {
        $total_paid = $this->transaction_payments->recalculate_total_payments_for_transaction($transaction);
        if (EEH_Money::compare_floats($total_paid, $transaction->paid(), '!==')) {
            return true;
        }
        if (! $payment->is_approved() || $payment->amount() <= 0) {
            return false;
        }
        return EEM_Registration::instance()->exists(
            [
                [
                    'TXN_ID'                      => $transaction->ID(),
                    'STS_ID'                      => EEM_Registration::status_id_pending_payment,
                    'REG_final_price'             => ['>', 0],
                    'REG_final_price*'            => ['<=', 'REG_paid', true],
                    'Registration_Payment.PAY_ID' => $payment->ID(),
                ],
            ]
        );
    }
}
