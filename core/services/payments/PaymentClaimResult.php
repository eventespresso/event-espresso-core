<?php

namespace EventEspresso\core\services\payments;

use EE_Payment;

/**
 * Class PaymentClaimResult
 * Result of PaymentClaim::record(): the single payment for the processor transaction ID, the
 * post-processing outcome word, and whether this call created the payment row.
 *
 * @package    Event Espresso
 * @subpackage core/services/payments
 * @author     Tony Warwick
 * @since      5.0.64
 */
final class PaymentClaimResult
{
    private EE_Payment $payment;

    private string $log_outcome;

    private bool $created;


    public function __construct(EE_Payment $payment, string $log_outcome, bool $created)
    {
        $this->payment     = $payment;
        $this->log_outcome = $log_outcome;
        $this->created     = $created;
    }


    public function payment(): EE_Payment
    {
        return $this->payment;
    }


    /**
     * @return string PaymentNotificationOutcome::RECORDED | RECOVERED | DUPLICATE | DEFERRED
     */
    public function logOutcome(): string
    {
        return $this->log_outcome;
    }


    public function wasCreated(): bool
    {
        return $this->created;
    }
}
