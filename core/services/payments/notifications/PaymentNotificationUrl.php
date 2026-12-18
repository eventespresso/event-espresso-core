<?php

namespace EventEspresso\core\services\payments\notifications;

use EE_Payment_Method;

/**
 * Class PaymentNotificationUrl
 * Builds the per-payment-method notification URL processors are registered with:
 * `ee-webhooks/v1/payments/{pm_slug}`. The `ee-webhooks` namespace groups every inbound EE webhook; `payments`
 * is this feature's path and `pm_slug` selects the gateway. The version is a contract version for the request/
 * response envelope and never moves for core releases or model API versions: a published URL must never change,
 * so nothing here is filterable.
 *
 * @package    Event Espresso
 * @subpackage core/services/payments/notifications
 * @author     Tony Warwick
 * @since      5.0.64
 */
final class PaymentNotificationUrl
{
    const REST_NAMESPACE = 'ee-webhooks/v1';

    const ROUTE = 'payments';

    const SLUG_PATTERN = '[a-zA-Z0-9_-]+';


    /**
     * @param string $slug payment method slug
     * @return string absolute URL; carries a query string only when pretty permalinks are disabled
     */
    public static function forSlug(string $slug): string
    {
        return rest_url(PaymentNotificationUrl::REST_NAMESPACE . '/' . PaymentNotificationUrl::ROUTE . '/' . $slug);
    }


    /**
     * @param EE_Payment_Method $payment_method
     * @return string
     */
    public static function forPaymentMethod(EE_Payment_Method $payment_method): string
    {
        return PaymentNotificationUrl::forSlug((string) $payment_method->slug());
    }


    /**
     * Processors with strict URL rules (no query string) need pretty permalinks.
     *
     * @return bool
     */
    public static function hasPrettyPermalinks(): bool
    {
        return (bool) get_option('permalink_structure');
    }


    /**
     * The relative route registered with register_rest_route(); the slug is captured as `pm_slug`.
     *
     * @return string
     */
    public static function restRoute(): string
    {
        return '/' . PaymentNotificationUrl::ROUTE . '/(?P<pm_slug>' . PaymentNotificationUrl::SLUG_PATTERN . ')';
    }
}
