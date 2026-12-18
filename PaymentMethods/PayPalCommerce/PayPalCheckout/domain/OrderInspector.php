<?php

namespace EventEspresso\PaymentMethods\PayPalCommerce\PayPalCheckout\domain;

use EventEspresso\PaymentMethods\PayPalCommerce\tools\currency\CurrencyManager;

/**
 * Class OrderInspector
 *
 * Methods inspecting a PayPal Checkout order.
 *
 * @package     Event Espresso
 * @subpackage  eea-paypal-commerce
 * @author      Nazar Kolivoshka
 * @since       5.0.64
 */
class OrderInspector
{
    /**
     * Decide whether a card order may be captured based on its 3D Secure authentication result.
     *
     * Capture only when liability shifted to the issuer; decline on failure; ask to retry when unknown.
     *
     * @param array $order
     * @return OrderCheck
     */
    public static function threeDSecureResult(array $order): OrderCheck
    {
        $check = new OrderCheck();
        // Could not fetch/verify the order - fail rather than capturing an unverified payment.
        if (! empty($order['error']) || empty($order['status'])) {
            return $check->fail(
                esc_html__('Could not verify the payment before capture. Please try again.', 'event_espresso')
            );
        }
        $liability_shift = $order['payment_source']['card']['authentication_result']['liability_shift'] ?? '';
        // Under SCA_WHEN_REQUIRED, empty means PayPal didn't require 3DS and POSSIBLE means liability
        // shifted to the issuer. Both are safe to capture.
        if ($liability_shift === '' || $liability_shift === 'POSSIBLE') {
            return $check->pass();
        }
        // Authentication was rejected or failed - liability did not shift, so decline.
        if ($liability_shift === 'NO') {
            return $check->fail(
                esc_html__(
                    'Card authentication (3D Secure) failed, so this payment was declined. Please try a different card.',
                    'event_espresso'
                )
            );
        }
        // UNKNOWN or any unexpected value - fail closed and ask the buyer to try again.
        return $check->fail(
            esc_html__('Card authentication (3D Secure) could not be completed. Please try again.', 'event_espresso')
        );
    }


    /**
     * Whether the ID is shaped like a PayPal order ID.
     *
     * The order ID is concatenated into the orders API URL, so anything else could alter that endpoint.
     */
    public static function isValidOrderId(string $order_id): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9]+$/', $order_id);
    }


    /**
     * Decide whether the order may be captured to pay this transaction.
     *
     * The order has to belong to the transaction and use its currency, and PayPal has to confirm it.
     *
     * @param array $order          Order details from the PayPal API.
     * @param int   $transaction_id The transaction that the payment is for.
     * @return OrderCheck
     */
    public static function orderMatchesTransaction(array $order, int $transaction_id): OrderCheck
    {
        $check = new OrderCheck();
        if (! empty($order['error'])) {
            return $check->fail(
                $order['message'] ?? esc_html__('PayPal could not confirm this order.', 'event_espresso')
            );
        }
        $purchase_unit = $order['purchase_units'][0] ?? [];
        if ((string) ($purchase_unit['custom_id'] ?? '') !== (string) $transaction_id) {
            return $check->fail(
                esc_html__('This PayPal order belongs to another transaction.', 'event_espresso')
            );
        }
        if (($purchase_unit['amount']['currency_code'] ?? '') !== CurrencyManager::currencyCode()) {
            return $check->fail(
                esc_html__('This PayPal order is not in the currency of this registration.', 'event_espresso')
            );
        }
        return $check->pass();
    }


    /**
     * The PayPal reference that EE stores on an approved payment: the capture ID, else the order ID.
     *
     * @param array $response_data Order details from the PayPal API.
     */
    public static function paymentReference(array $response_data): string
    {
        return (string) (
            $response_data['purchase_units'][0]['payments']['captures'][0]['id'] ?? $response_data['id'] ?? ''
        );
    }


    /**
     * Decide whether the captured order completed, so the payment may be approved.
     *
     * @param array $order
     * @param array $capture_status
     * @return OrderCheck
     */
    public static function orderCompleted(array $order, array $capture_status = []): OrderCheck
    {
        $check = new OrderCheck();
        if (! empty($order['error'])) {
            return $check->fail($order['message'] ?? $order['error']);
        }
        if (empty($order['status'])) {
            return $check->fail(
                esc_html__(
                    'There was an error with this payment. The status of the Order could not be determined.',
                    'event_espresso'
                )
            );
        }
        $capture_state = $order['purchase_units'][0]['payments']['captures'][0]['status'] ?? '';
        if (! empty($capture_state) && $capture_state !== OrderStatus::COMPLETED) {
            return $check->fail(
                esc_html__(
                    'This payment was declined or failed validation. Please check the payment and billing information you provided.',
                    'event_espresso'
                )
            );
        }
        if (
            $order['status'] !== OrderStatus::COMPLETED
            // That order status could be 'APPROVED' on an 'ORDER_ALREADY_CAPTURED' event.
            && (empty($capture_status['details'][0]['issue'])
                || $capture_status['details'][0]['issue'] !== OrderIssues::ORDER_ALREADY_CAPTURED
            )
        ) {
            return $check->fail(
                esc_html__('There was an error with this payment. Order was not approved.', 'event_espresso')
            );
        }
        return $check->pass();
    }
}
