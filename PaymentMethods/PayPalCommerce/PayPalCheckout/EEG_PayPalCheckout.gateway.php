<?php

use EventEspresso\core\services\loaders\LoaderFactory;
use EventEspresso\core\services\request\Request;
use EventEspresso\core\services\request\RequestInterface;
use EventEspresso\PaymentMethods\PayPalCommerce\api\ResponseMessage;
use EventEspresso\PaymentMethods\PayPalCommerce\domain\Domain;
use EventEspresso\PaymentMethods\PayPalCommerce\PayPalCheckout\BillingDetails;
use EventEspresso\PaymentMethods\PayPalCommerce\PayPalCheckout\domain\OrderInspector;
use EventEspresso\PaymentMethods\PayPalCommerce\tools\logging\PayPalLogger;

/**
 * Class EEG_PayPalCheckout
 *
 * @package     Event Espresso
 * @subpackage  eea-paypal-commerce
 * @author      Nazar Kolivoshka
 */
class EEG_PayPalCheckout extends EE_Onsite_Gateway
{
    /**
     * @var $payment EE_Payment|null
     */
    protected ?EE_Payment $payment = null;

    /**
     * @var $payment EE_Transaction|null
     */
    protected ?EE_Transaction $transaction = null;

    /**
     * Currencies supported by this gateway.
     *
     * @var array
     */
    protected $_currencies_supported = [
        'AUD',
        'BRL',
        'CAD',
        'CNY',
        'CZK',
        'DKK',
        'EUR',
        'HKD',
        'HUF',
        'ILS',
        'JPY',
        'MYR',
        'MXN',
        'TWD',
        'NZD',
        'NOK',
        'PHP',
        'PLN',
        'GBP',
        'RUB',
        'SGD',
        'SEK',
        'CHF',
        'THB',
        'USD',
    ];


    /**
     * Override the parent.
     *
     * @param EE_Payment|null $payment
     * @param array|null      $billing_info
     * @return EE_Payment
     * @throws EE_Error|ReflectionException
     */
    public function do_direct_payment($payment, $billing_info = null)
    {
        $request         = LoaderFactory::getLoader()->getShared(RequestInterface::class);
        $post_parameters = $request instanceof Request ? $request->postParams() : $_POST;
        // Check the payment.
        if (! $payment instanceof EE_Payment) {
            return EEG_PayPalCheckout::updatePaymentStatus(
                EE_Payment::new_instance(),
                $this->_pay_model->failed_status(),
                $post_parameters,
                esc_html__('Error. No associated payment was found.', 'event_espresso')
            );
        }
        $this->payment = $payment;
        // Verify the nonce before capturing payment for this (possibly logged-out) request.
        $order_nonce = (string) ($post_parameters['pp_order_nonce'] ?? '');
        if (! wp_verify_nonce($order_nonce, Domain::CAPTURE_ORDER_NONCE_NAME)) {
            return $this->decline(
                $post_parameters,
                esc_html__('Security check failed. Please refresh the page and try again.', 'event_espresso')
            );
        }
        $this->transaction = $this->validateTransaction($this->payment, $post_parameters);
        if (! $this->transaction instanceof EE_Transaction) {
            return $this->payment;
        }
        $payment_method = $this->transaction->payment_method();
        if (! $payment_method instanceof EE_Payment_Method) {
            return $this->payment;
        }
        if (empty($post_parameters['pp_order_id'])) {
            return $this->decline(
                $post_parameters,
                esc_html__('Can\'t charge the Order. The Order ID is missing.', 'event_espresso')
            );
        }
        return $this->processDirectPayment($payment_method, $post_parameters, $billing_info);
    }


    /**
     * Validate and process the direct payment.
     *
     * @param EE_Payment_Method $payment_method
     * @param array             $post_parameters
     * @param array             $billing_info
     * @return EE_Payment
     * @throws EE_Error
     * @throws ReflectionException
     */
    public function processDirectPayment(
        EE_Payment_Method $payment_method,
        array             $post_parameters,
        array             $billing_info
    ): EE_Payment {
        // Get the order details.
        $order_id = sanitize_text_field($post_parameters['pp_order_id']);
        // The ID is concatenated into the orders API URL, so check its shape before anything else uses it.
        if (! OrderInspector::isValidOrderId($order_id)) {
            return $this->decline(
                $post_parameters,
                esc_html__('The Order ID is not valid.', 'event_espresso')
            );
        }
        if ($order_id !== $this->transaction->get_extra_meta(Domain::META_KEY_ORDER_ID, true, '')) {
            return $this->decline(
                $post_parameters,
                esc_html__('This PayPal order belongs to another transaction.', 'event_espresso')
            );
        }
        $pre_capture_order = $this->getOrderDetails($order_id, $payment_method);
        // Check that the order can pay this transaction before any money moves.
        $order_check = OrderInspector::orderMatchesTransaction($pre_capture_order, $this->transaction->ID());
        if (! $order_check->passed()) {
            return $this->decline($pre_capture_order, $order_check->message());
        }
        // 3D Secure only applies to card payments.
        if (
            empty($pre_capture_order['status'])
            || ! empty($pre_capture_order['payment_source']['card'])
        ) {
            $three_d_secure = OrderInspector::threeDSecureResult($pre_capture_order);
            if (! $three_d_secure->passed()) {
                return $this->decline($pre_capture_order, $three_d_secure->message());
            }
        }
        // Capture the order.
        $capture_status = $this->captureOrder($order_id, $payment_method);
        // Check the order status.
        $order_details = $this->getOrderDetails($order_id, $payment_method);
        $order_status  = OrderInspector::orderCompleted($order_details, $capture_status);
        if (! $order_status->passed()) {
            return $this->decline($order_details, $order_status->message());
        }
        $reference = OrderInspector::paymentReference($order_details);
        if (
            $reference
            && EEM_Payment::instance()->exists(
                [['PAY_txn_id_chq_nmbr' => $reference, 'PAY_ID' => ['!=', $this->payment->ID()]]]
            )
        ) {
            return $this->decline(
                $order_details,
                esc_html__('This PayPal payment is already recorded on another payment.', 'event_espresso')
            );
        }
        // Looks like all is good. Mark payment as a success.
        BillingDetails::save($this->transaction, $order_details, $billing_info, $this->payment);
        return EEG_PayPalCheckout::updatePaymentStatus(
            $this->payment,
            EEM_Payment::status_id_approved,
            $order_details
        );
    }


    /**
     * Decline the current payment and log the response that caused it.
     *
     * @param array|string $response_data
     * @param string       $update_message
     * @return EE_Payment
     * @throws EE_Error
     * @throws ReflectionException
     * @since 5.0.64
     */
    protected function decline($response_data, string $update_message): EE_Payment
    {
        return EEG_PayPalCheckout::updatePaymentStatus(
            $this->payment,
            EEM_Payment::status_id_declined,
            $response_data,
            $update_message
        );
    }


    /**
     * Fetch order details from PayPal for the current transaction.
     *
     * @param string            $order_id
     * @param EE_Payment_Method $payment_method
     * @return array
     * @throws EE_Error
     * @throws ReflectionException
     */
    protected function getOrderDetails(string $order_id, EE_Payment_Method $payment_method): array
    {
        return EED_PayPalCommerce::getOrderDetails($order_id, $this->transaction, $payment_method);
    }


    /**
     * Capture the PayPal order for the current transaction.
     *
     * @param string            $order_id
     * @param EE_Payment_Method $payment_method
     * @return array
     * @throws EE_Error
     * @throws ReflectionException
     */
    protected function captureOrder(string $order_id, EE_Payment_Method $payment_method): array
    {
        return EED_PayPalCommerce::captureOrder($this->transaction, $payment_method, $order_id);
    }


    /**
     * Set a payment error and log the data.
     *
     * @param EE_Payment   $payment
     * @param string       $status
     * @param array|string $response_data
     * @param string       $update_message
     * @return EE_Payment
     * @throws EE_Error|ReflectionException
     */
    public static function updatePaymentStatus(
        EE_Payment $payment,
        string     $status,
                   $response_data,
        string     $update_message = ''
    ): EE_Payment {
        $paypal_pm = ! empty($payment->payment_method())
            ? EEM_Payment_Method::instance()->get_one_by_slug($payment->payment_method()->name())
            : null;
        // Is this a successful payment?
        if ($status === EEM_Payment::status_id_approved) {
            $default_message = esc_html__('Successful payment.', 'event_espresso');
            $amount          = $response_data['purchase_units'][0]['payments']['captures'][0]['amount']['value'] ?? 0;
            // Don't set the amount if there is no info on that with this order.
            if (! empty($amount)) {
                $payment->set_amount((float) $amount);
            }
            $payment->set_txn_id_chq_nmbr(OrderInspector::paymentReference($response_data));
        } else {
            $default_message = sprintf(
                esc_html__(
                    'Your payment could not be processed successfully due to an error.%1$sPlease try again or contact %2$s for assistance.',
                    'event_espresso'
                ),
                '<br/>',
                EE_Registry::instance()->CFG->organization->get_pretty('email')
            );
        }
        // SPCO shows the gateway response to the attendee, so it carries the plain message only.
        $buyer_message    = $update_message ?: $default_message;
        $response_message = ResponseMessage::forResponse($response_data, $buyer_message);
        PayPalLogger::errorLog($response_message, $response_data, $paypal_pm, false, $payment->transaction());
        $payment->set_status($status);
        $payment->set_details($response_message);
        $payment->set_gateway_response($buyer_message);
        return $payment;
    }


    /**
     * Validate the transaction.
     *
     * @param EE_Payment|null $payment
     * @param array           $post_parameters
     * @return EE_Transaction|null
     * @throws EE_Error
     * @throws ReflectionException
     */
    public function validateTransaction(?EE_Payment $payment, array $post_parameters): ?EE_Transaction
    {
        // Check the transaction.
        $transaction = $payment->transaction();
        if (! $transaction instanceof EE_Transaction) {
            return null;
        }
        if (! empty($post_parameters['spco_transaction_id'])) {
            $spco_transaction_id = (int) sanitize_text_field($post_parameters['spco_transaction_id']);
            if ($transaction->ID() !== $spco_transaction_id) {
                $error_message = esc_html__(
                    'Sorry, but this registration transaction was abandoned or got outdated and cannot be processed anymore. This can happen if you have started another registration checkout in a different browser tab or window. Please finish the last checkout or start over.',
                    'event_espresso'
                );
                $this->payment = EEG_PayPalCheckout::updatePaymentStatus(
                    $payment,
                    $this->_pay_model->failed_status(),
                    $post_parameters,
                    $error_message
                );
                return null;
            }
        }
        return $transaction;
    }
}
