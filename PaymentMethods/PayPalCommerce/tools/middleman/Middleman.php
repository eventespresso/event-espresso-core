<?php

namespace EventEspresso\PaymentMethods\PayPalCommerce\tools\middleman;

use EE_Error;
use EE_Payment_Method;
use EventEspresso\PaymentMethods\PayPalCommerce\tools\logging\PayPalLogger;
use ReflectionException;

/**
 * Class Middleman
 *
 * Shared helper for sending requests to the Event Espresso middleman (connect) server.
 *
 * @package     Event Espresso
 * @subpackage  eea-paypal-commerce
 * @author      Nazar Kolivoshka
 */
class Middleman
{
    /**
     * Send a request and return a decoded response body.
     *
     * @param EE_Payment_Method $paypal_pm
     * @param string            $request_url
     * @param array             $request_args
     * @return array
     */
    public static function sendRequest(EE_Payment_Method $paypal_pm, string $request_url, array $request_args): array
    {
        $error_return = ['error' => true];
        $response     = wp_remote_request($request_url, $request_args);
        if (is_wp_error($response)) {
            $message = $response->get_error_message();
            PayPalLogger::errorLog($message, [$request_url, $request_args, $response], $paypal_pm);
            $error_return['message'] = $message;
            return $error_return;
        }
        $response_body = (isset($response['body']) && $response['body']) ? json_decode($response['body'], true) : [];
        if (empty($response_body) || isset($response_body['error'])) {
            $message = $response_body['error_description']
                ?? sprintf(
                    esc_html__('Unknown response received while sending a request to: %1$s', 'event_espresso'),
                    $request_url
                );
            PayPalLogger::errorLog($message, [$request_url, $request_args, $response], $paypal_pm);
            $error_return['message'] = $message;
            return $error_return;
        }
        return $response_body;
    }


    /**
     * Returns the base URL to the middleman server.
     * If LOCAL_MIDDLEMAN_SERVER is defined and true, requests will be sent to connect.eventespresso.test
     *
     * @param EE_Payment_Method $payment_method
     * @return string
     * @throws EE_Error
     * @throws ReflectionException
     */
    public static function getBaseUrl(EE_Payment_Method $payment_method): string
    {
        $target = defined('LOCAL_MIDDLEMAN_SERVER') && LOCAL_MIDDLEMAN_SERVER ? 'test' : 'com';
        // If this PM is used under different provider accounts, you might need an account indicator.
        $account = defined('EE_PAYPAL_COMMERCE_ACCOUNT_INDICATOR') ? EE_PAYPAL_COMMERCE_ACCOUNT_INDICATOR : '';
        $postfix = $payment_method->debug_mode() ? '_sandbox' : '';
        return "https://connect.eventespresso.$target/paypal_commerce$account$postfix/";
    }
}
