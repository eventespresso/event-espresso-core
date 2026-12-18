<?php

namespace EventEspresso\core\services\payments\notifications;

use EE_Payment;
use EventEspresso\core\services\payments\PaymentClaimResult;

/**
 * Class PaymentNotificationOutcome
 * What a gateway decided about a notification: recorded (a payment to post-process, or already
 * post-processed by PaymentClaim), ignored (recognised, no action) or rejected (not authentic).
 * Carries only allow-listed, sanitized fields for the gateway log; never the raw body, headers or PII.
 *
 * @package    Event Espresso
 * @subpackage core/services/payments/notifications
 * @author     Tony Warwick
 * @since      5.0.64
 */
final class PaymentNotificationOutcome
{
    // words used in the HTTP response body
    const RECORDED    = 'recorded';

    const IGNORED     = 'ignored';

    const REJECTED    = 'rejected';

    const UNAVAILABLE = 'unavailable';

    const NOT_FOUND   = 'not_found';

    // words used only in the gateway log
    const DUPLICATE   = 'duplicate';

    const DEFERRED    = 'deferred';

    const RECOVERED   = 'recovered';

    const ERROR       = 'error';

    const LOG_FIELDS  = ['processor_txn_id', 'event', 'amount', 'currency'];

    private ?EE_Payment $payment;

    private string $status;

    private bool $post_processed;

    private string $log_outcome;

    private array $log_fields;

    private string $reason;

    private int $http_status;


    private function __construct(
        string $status,
        ?EE_Payment $payment,
        bool $post_processed,
        string $log_outcome,
        array $log_fields,
        string $reason,
        int $http_status
    ) {
        $this->status         = $status;
        $this->payment        = $payment;
        $this->post_processed = $post_processed;
        $this->log_outcome    = $log_outcome;
        $this->log_fields     = PaymentNotificationOutcome::sanitizeLogFields($log_fields);
        $this->reason         = sanitize_text_field($reason);
        $this->http_status    = $http_status;
    }


    /**
     * The gateway populated $payment itself; core saves it and updates the transaction once per request, with no
     * lock. A gateway whose notifications can arrive concurrently records through PaymentClaim and fromClaim().
     *
     * @param EE_Payment $payment
     * @param array      $log_fields
     * @return PaymentNotificationOutcome
     */
    public static function recorded(EE_Payment $payment, array $log_fields = []): PaymentNotificationOutcome
    {
        return new PaymentNotificationOutcome(
            PaymentNotificationOutcome::RECORDED,
            $payment,
            false,
            PaymentNotificationOutcome::RECORDED,
            $log_fields,
            '',
            200
        );
    }


    /**
     * The payment went through PaymentClaim::record(), which already post-processed it.
     *
     * @param PaymentClaimResult $result
     * @param array              $log_fields
     * @return PaymentNotificationOutcome
     */
    public static function fromClaim(PaymentClaimResult $result, array $log_fields = []): PaymentNotificationOutcome
    {
        return new PaymentNotificationOutcome(
            PaymentNotificationOutcome::RECORDED,
            $result->payment(),
            true,
            $result->logOutcome(),
            $log_fields,
            '',
            200
        );
    }


    /**
     * Recognised notification that needs no action (unknown event type, non-payment event, etc.).
     *
     * @param array           $log_fields
     * @param EE_Payment|null $payment
     * @return PaymentNotificationOutcome
     */
    public static function ignored(array $log_fields = [], ?EE_Payment $payment = null): PaymentNotificationOutcome
    {
        return new PaymentNotificationOutcome(
            PaymentNotificationOutcome::IGNORED,
            $payment,
            false,
            PaymentNotificationOutcome::IGNORED,
            $log_fields,
            '',
            200
        );
    }


    /**
     * The notification could not be authenticated or is otherwise not acceptable; nothing was changed.
     *
     * @param string $reason      logged only, never returned in the HTTP body
     * @param int    $http_status a client-error status
     * @return PaymentNotificationOutcome
     */
    public static function rejected(string $reason = '', int $http_status = 401): PaymentNotificationOutcome
    {
        return new PaymentNotificationOutcome(
            PaymentNotificationOutcome::REJECTED,
            null,
            false,
            PaymentNotificationOutcome::REJECTED,
            [],
            $reason,
            $http_status
        );
    }


    public function status(): string
    {
        return $this->status;
    }


    public function payment(): ?EE_Payment
    {
        return $this->payment;
    }


    public function isPostProcessed(): bool
    {
        return $this->post_processed;
    }


    public function logOutcome(): string
    {
        return $this->log_outcome;
    }


    /**
     * @return array only processor_txn_id, event, amount and currency, as sanitized strings
     */
    public function logFields(): array
    {
        return $this->log_fields;
    }


    public function reason(): string
    {
        return $this->reason;
    }


    public function httpStatus(): int
    {
        return $this->http_status;
    }


    /**
     * Applies the allow-list and coerces every surviving value to a sanitized scalar string.
     *
     * @param array $log_fields
     * @return array
     */
    private static function sanitizeLogFields(array $log_fields): array
    {
        $allowed   = array_intersect_key($log_fields, array_flip(PaymentNotificationOutcome::LOG_FIELDS));
        $sanitized = [];
        foreach ($allowed as $key => $value) {
            $sanitized[ $key ] = is_scalar($value) ? sanitize_text_field((string) $value) : '';
        }
        return $sanitized;
    }
}
