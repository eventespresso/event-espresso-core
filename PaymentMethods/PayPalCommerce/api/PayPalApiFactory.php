<?php

namespace EventEspresso\PaymentMethods\PayPalCommerce\api;

use EE_Error;
use EE_Payment_Method;
use EventEspresso\PaymentMethods\PayPalCommerce\domain\Domain;
use EventEspresso\PaymentMethods\PayPalCommerce\tools\extra_meta\PayPalExtraMetaManager;
use EventEspresso\PaymentMethods\PayPalCommerce\tools\tokens\TokenManager;
use ReflectionException;

/**
 * Class PayPalApiFactory
 *
 * Builds the appropriate PayPal API object (first or third party) for a payment method.
 *
 * @package     Event Espresso
 * @subpackage  eea-paypal-commerce
 * @author      Nazar Kolivoshka
 */
class PayPalApiFactory
{
    /**
     * Return a PayPal API object, or null on failure.
     *
     * @param EE_Payment_Method $paypal_pm
     * @return PayPalApi|null
     * @throws EE_Error
     * @throws ReflectionException
     */
    public static function getPayPalApi(EE_Payment_Method $paypal_pm): ?PayPalApi
    {
        // Try getting the first party credentials to determine if this is a first party integration that's active.
        $client_id     = PayPalExtraMetaManager::getPmOption($paypal_pm, Domain::META_KEY_CLIENT_ID);
        $client_secret = PayPalExtraMetaManager::getPmOption($paypal_pm, Domain::META_KEY_CLIENT_SECRET);
        $bn_code       = PayPalExtraMetaManager::getPmOption($paypal_pm, Domain::META_KEY_BN_CODE);
        if ($client_id && $client_secret) {
            return new FirstPartyPayPalApi($client_id, $client_secret, $bn_code, $paypal_pm->debug_mode());
        }
        // Third party integration credentials:
        $access_token = TokenManager::getPartnerAccessToken($paypal_pm);
        if (! $access_token || ! $bn_code) {
            return null;
        }
        $partner_client_id = PayPalExtraMetaManager::getPmOption($paypal_pm, Domain::META_KEY_PARTNER_CLIENT_ID) ?: '';
        $payer_id          = PayPalExtraMetaManager::getPmOption($paypal_pm, Domain::META_KEY_SELLER_MERCHANT_ID) ?: '';
        return new ThirdPartyPayPalApi(
            $access_token,
            $bn_code,
            $partner_client_id,
            $payer_id,
            $paypal_pm->debug_mode()
        );
    }


    /**
     * Whether this payment method uses a third party integration.
     *
     * @param EE_Payment_Method $paypal_pm
     * @return bool
     * @throws EE_Error
     * @throws ReflectionException
     */
    public static function isThirdParty(EE_Payment_Method $paypal_pm): bool
    {
        $pp_meta_data = PayPalExtraMetaManager::getAllData($paypal_pm);
        return ! empty($pp_meta_data[ Domain::META_KEY_SELLER_MERCHANT_ID ])
               && ! empty($pp_meta_data[ Domain::META_KEY_ACCESS_TOKEN ]);
    }
}
