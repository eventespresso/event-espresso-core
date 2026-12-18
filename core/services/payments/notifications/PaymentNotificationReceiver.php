<?php

namespace EventEspresso\core\services\payments\notifications;

use EventEspresso\core\exceptions\TemporaryPaymentFailureException;

/**
 * Interface PaymentNotificationReceiver
 * Opt-in contract for a gateway class (on-site or off-site) that wants to receive processor
 * notifications (IPNs, webhooks, silent posts) posted to the payment method's notification URL.
 * Core detects it with `instanceof` on the gateway object; nothing on EE_Gateway, EE_Onsite_Gateway,
 * EE_Offsite_Gateway or EE_PMT_Base changes and EE_PMT_Base::handle_unclaimed_ipn() is not consulted.
 *
 * Contract:
 * - Authenticate the notification first (signature, shared secret or equivalent) using the raw body
 *   and headers; return PaymentNotificationOutcome::rejected() before touching any payment data.
 * - Then either record the payment through PaymentClaim::record() and return
 *   PaymentNotificationOutcome::fromClaim(), or populate the payment yourself and return
 *   PaymentNotificationOutcome::recorded() so core post-processes it once per request.
 *   recorded() takes no lock: when the processor can deliver the same notification concurrently,
 *   or the return URL can run at the same time, use PaymentClaim::record().
 * - Return PaymentNotificationOutcome::ignored() for a recognised notification that needs no action.
 * - Throw TemporaryPaymentFailureException when the processor could not be reached; core answers with
 *   a retry-inducing status. Any other exception is treated as a rejection.
 *
 * @package    Event Espresso
 * @subpackage core/services/payments/notifications
 * @author     Tony Warwick
 * @since      5.0.64
 */
interface PaymentNotificationReceiver
{
    /**
     * @param PaymentNotification $notification
     * @return PaymentNotificationOutcome
     * @throws TemporaryPaymentFailureException when the notification should be retried later
     */
    public function receivePaymentNotification(PaymentNotification $notification): PaymentNotificationOutcome;
}
