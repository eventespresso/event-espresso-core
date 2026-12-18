<?php

namespace EventEspresso\PaymentMethods\PayPalCommerce\tools\tokens;

use EE_Error;
use EE_Payment_Method;
use EventEspresso\PaymentMethods\Manager;
use EventEspresso\PaymentMethods\PayPalCommerce\api\clients\ClientToken;
use EventEspresso\PaymentMethods\PayPalCommerce\api\PayPalApi;
use EventEspresso\PaymentMethods\PayPalCommerce\api\PayPalApiFactory;
use EventEspresso\PaymentMethods\PayPalCommerce\domain\Domain;
use EventEspresso\PaymentMethods\PayPalCommerce\tools\extra_meta\PayPalExtraMetaManager;
use EventEspresso\PaymentMethods\PayPalCommerce\tools\logging\PayPalLogger;
use EventEspresso\PaymentMethods\PayPalCommerce\tools\middleman\Middleman;
use ReflectionException;

/**
 * Class TokenManager
 *
 * Handles acquisition, caching and validation of the partner access token and the client token.
 *
 * @package     Event Espresso
 * @subpackage  eea-paypal-commerce
 * @author      Nazar Kolivoshka
 */
class TokenManager
{
    /**
     * Get partner access token.
     *
     * @param EE_Payment_Method $paypal_pm
     * @return string
     * @throws EE_Error
     * @throws ReflectionException
     */
    public static function getPartnerAccessToken(EE_Payment_Method $paypal_pm): string
    {
        // See if it's already saved.
        $access_token = PayPalExtraMetaManager::getPmOption($paypal_pm, Domain::META_KEY_ACCESS_TOKEN);
        // If we don't have it, request/update it.
        if (! $access_token) {
            return TokenManager::requestPartnerAccessToken($paypal_pm);
        }
        if (TokenManager::partnerAccessTokenExpired($paypal_pm)) {
            return TokenManager::requestPartnerAccessToken($paypal_pm);
        }
        // Access token is saved as encrypted, but return decrypted.
        return $access_token;
    }


    /**
     * Whether the saved partner access token has expired (or is close to expiring).
     *
     * @param EE_Payment_Method $paypal_pm
     * @return bool
     * @throws EE_Error
     * @throws ReflectionException
     */
    public static function partnerAccessTokenExpired(EE_Payment_Method $paypal_pm): bool
    {
        $expires_at = (int) PayPalExtraMetaManager::getPmOption($paypal_pm, Domain::META_KEY_TOKEN_EXPIRES_IN);
        if (! $expires_at) {
            return true;
        }
        $minutes_left = round(($expires_at - time()) / 60);
        // Refresh 2 hours early: the token is relayed by the middleman, so the life left can be
        // shorter than the expires_in this expiry was anchored to.
        if ($minutes_left <= 60 * 2) {
            return true;
        }
        return false;
    }


    /**
     * Request the partner access token from PayPal and save/update it.
     *
     * @param EE_Payment_Method $paypal_pm
     * @return string
     * @throws EE_Error
     * @throws ReflectionException
     */
    public static function requestPartnerAccessToken(EE_Payment_Method $paypal_pm): string
    {
        // Request the access token.
        $response = Middleman::sendRequest(
            $paypal_pm,
            // PayPal Post URL
            Middleman::getBaseUrl($paypal_pm) . 'get_token',
            // post args
            [
                'method'    => 'POST',
                'body'      => [
                    'nonce'                       => wp_create_nonce('eea_pp_commerce_get_access_token'),
                    'api_version'                 => 'v1',
                    Domain::META_KEY_SANDBOX_MODE => $paypal_pm->debug_mode() ? '1' : '0',
                ],
                'sslverify' => Manager::verifySSL(),
            ]
        );
        if (isset($response['error'])) {
            return '';
        }
        // Check the data we received.
        if (! TokenManager::partnerTokenResponseValid($response, $paypal_pm)) {
            return '';
        }
        // If we are here all seems to be ok. Save the token and it's data.
        $saved = PayPalExtraMetaManager::savePartnerAccessToken($paypal_pm, $response);
        if (! $saved) {
            return '';
        }
        return $response['access_token'];
    }


    /**
     * Requests a client token.
     *
     * @param EE_Payment_Method $paypal_pm
     * @return array
     * @throws EE_Error
     * @throws ReflectionException
     */
    public static function requestClientToken(EE_Payment_Method $paypal_pm): array
    {
        $error      = ['error' => 'GET_CLIENT_TOKEN_FAULT'];
        $paypal_api = PayPalApiFactory::getPayPalApi($paypal_pm);
        if (! $paypal_api instanceof PayPalApi) {
            $error['message'] = esc_html__('Got an error while trying to get the client token.', 'event_espresso');
            return $error;
        }
        $client_token_api = new ClientToken($paypal_api, $paypal_pm->debug_mode());
        $client_token     = $client_token_api->getToken();
        if (isset($client_token['error'])) {
            return $client_token;
        }
        if (empty($client_token)) {
            $error['message'] = esc_html__('Client token not valid.', 'event_espresso');
            return $error;
        }
        // Save the client token so we don't request a new one on every checkout page load.
        PayPalExtraMetaManager::savePartnerClientToken($paypal_pm, $client_token);
        return $client_token;
    }


    /**
     * Get the client token. Returns a saved (cached) token if still valid, otherwise requests a new one.
     *
     * @param EE_Payment_Method $paypal_pm
     * @return string
     * @throws EE_Error
     * @throws ReflectionException
     */
    public static function getClientToken(EE_Payment_Method $paypal_pm): string
    {
        // See if it's already saved.
        $client_token = PayPalExtraMetaManager::getPmOption($paypal_pm, Domain::META_KEY_CLIENT_TOKEN);
        // If we don't have it, or it's expired, request/update it.
        if (! $client_token || TokenManager::clientTokenExpired($paypal_pm)) {
            $token_response = TokenManager::requestClientToken($paypal_pm);
            return $token_response['client_token'] ?? '';
        }
        // Client token is saved as encrypted, but return decrypted.
        return $client_token;
    }


    /**
     * Checks whether the saved client token has expired (or is about to).
     *
     * @param EE_Payment_Method $paypal_pm
     * @return bool
     * @throws EE_Error
     * @throws ReflectionException
     */
    public static function clientTokenExpired(EE_Payment_Method $paypal_pm): bool
    {
        $expires_at = (int) PayPalExtraMetaManager::getPmOption($paypal_pm, Domain::META_KEY_CLIENT_TOKEN_EXPIRES_IN);
        if (! $expires_at) {
            return true;
        }
        $minutes_left = round(($expires_at - time()) / 60);
        // Refresh 15 minutes early so the JS SDK never gets a token that expires mid checkout.
        if ($minutes_left <= 15) {
            return true;
        }
        return false;
    }


    /**
     * Check the response for a partner token request.
     *
     * @param array             $response
     * @param EE_Payment_Method $paypal_pm
     * @return bool
     */
    public static function partnerTokenResponseValid(array $response, EE_Payment_Method $paypal_pm): bool
    {
        // Check the data we received.
        if (
            empty($response['nonce'])
            || ! wp_verify_nonce($response['nonce'], 'eea_pp_commerce_get_access_token')
            || empty($response['access_token'])
            || empty($response['app_id'])
            || empty($response['expires_in'])
            || empty($response['partner_client_id'])
            || empty($response['partner_merchant_id'])
        ) {
            // This is an error.
            PayPalLogger::errorLog(
                esc_html__('Incoming parameter validation failed.', 'event_espresso'),
                $response,
                $paypal_pm
            );
            return false;
        }
        return true;
    }
}
