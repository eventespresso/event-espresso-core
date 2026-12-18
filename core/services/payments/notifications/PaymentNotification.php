<?php

namespace EventEspresso\core\services\payments\notifications;

use EE_Payment_Method;

/**
 * Class PaymentNotification
 * Immutable object handed to a PaymentNotificationReceiver: the payment method the notification was
 * addressed to, the exact request body bytes (needed for signature verification), the request headers
 * and the parsed request parameters. Transport-agnostic so the contract does not expose WP_REST_Request.
 *
 * @package    Event Espresso
 * @subpackage core/services/payments/notifications
 * @author     Tony Warwick
 * @since      5.0.64
 */
final class PaymentNotification
{
    private EE_Payment_Method $payment_method;

    private string $raw_body;

    private array $headers;

    private array $params;

    private ?array $json_body = null;

    private bool $json_decoded = false;


    /**
     * @param EE_Payment_Method $payment_method
     * @param string            $raw_body exact bytes of the request body, never trimmed or re-encoded
     * @param array             $headers  header name => value or list of values
     * @param array             $params   parsed request parameters (without the route's own slug param)
     */
    public function __construct(EE_Payment_Method $payment_method, string $raw_body, array $headers, array $params)
    {
        $this->payment_method = $payment_method;
        $this->raw_body       = $raw_body;
        $this->headers        = [];
        foreach ($headers as $name => $value) {
            $this->headers[ PaymentNotification::canonicalHeaderName((string) $name) ] = $value;
        }
        $this->params = $params;
    }


    public function paymentMethod(): EE_Payment_Method
    {
        return $this->payment_method;
    }


    public function rawBody(): string
    {
        return $this->raw_body;
    }


    /**
     * Headers keyed by canonical name (lower case, hyphens as underscores), as WP_REST_Request::get_headers()
     * returns them.
     *
     * @return array
     */
    public function headers(): array
    {
        return $this->headers;
    }


    /**
     * First value of the named header, or '' when absent. `X-ANET-Signature` and `x_anet_signature` both match.
     * A gateway whose signature scheme needs every value of a multi-value header must read headers() instead.
     *
     * @param string $name
     * @return string
     */
    public function header(string $name): string
    {
        $value = $this->headers[ PaymentNotification::canonicalHeaderName($name) ] ?? '';
        if (is_array($value)) {
            $value = reset($value);
        }
        return is_scalar($value) ? (string) $value : '';
    }


    public function params(): array
    {
        return $this->params;
    }


    /**
     * The body decoded as JSON, memoized; null when the body is not a JSON object or array.
     *
     * @return array|null
     */
    public function jsonBody(): ?array
    {
        if (! $this->json_decoded) {
            $decoded            = json_decode($this->raw_body, true);
            $this->json_body    = is_array($decoded) ? $decoded : null;
            $this->json_decoded = true;
        }
        return $this->json_body;
    }


    /**
     * Mirrors WP_REST_Request::canonicalize_header_name().
     *
     * @param string $name
     * @return string
     */
    private static function canonicalHeaderName(string $name): string
    {
        return str_replace('-', '_', strtolower($name));
    }
}
