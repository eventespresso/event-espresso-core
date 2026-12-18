<?php

namespace EventEspresso\PaymentMethods\PayPalCommerce\PayPalCheckout;

use EE_Attendee;
use EE_Error;
use EE_Payment;
use EE_Payment_Method;
use EE_PMT_Base;
use EE_Registration;
use EE_Transaction;
use ReflectionException;

/**
 * Class BillingDetails
 *
 * Saves the billing information of a PayPal Checkout payment against the registration's attendee.
 *
 * @package     Event Espresso
 * @subpackage  eea-paypal-commerce
 * @author      Nazar Kolivoshka
 * @since       5.0.64
 */
class BillingDetails
{
    /**
     * Save transaction details, like billing information.
     *
     * @param EE_Transaction $transaction
     * @param array          $order
     * @param array          $billing
     * @param EE_Payment     $payment
     * @return void
     * @throws EE_Error
     * @throws ReflectionException
     */
    public static function save(
        EE_Transaction $transaction,
        array          $order,
        array          $billing,
        EE_Payment     $payment
    ): void {
        $primary_reg = $transaction->primary_registration();
        $att         = $primary_reg instanceof EE_Registration ? $primary_reg->attendee() : null;
        if (! $att instanceof EE_Attendee) {
            // Just save what we have.
            $payment->set_details($order);
            return;
        }
        $billing = self::withAttendeeDefaults($billing, $att);
        $billing = self::withPayerDetails($billing, $order);
        // Update attendee billing info in the transaction details.
        update_post_meta($att->ID(), self::postMetaName($transaction), $billing);
    }


    /**
     * Fill every field the billing form left blank with the attendee's own contact details.
     *
     * @param array       $billing
     * @param EE_Attendee $att
     * @return array
     * @throws EE_Error
     * @throws ReflectionException
     */
    private static function withAttendeeDefaults(array $billing, EE_Attendee $att): array
    {
        // Defaults:
        $billing['credit_card'] = 'empty';
        $billing['first_name']  = empty($billing['first_name']) ? ($att->fname() ?: 'empty') : $billing['first_name'];
        $billing['last_name']   = empty($billing['last_name']) ? ($att->lname() ?: 'empty') : $billing['last_name'];
        $billing['email']       = empty($billing['email']) ? ($att->email() ?: 'empty') : $billing['email'];
        $billing['country']     = empty($billing['country']) ? ($att->country() ?: 'empty') : $billing['country'];
        $billing['city']        = empty($billing['city']) ? ($att->city() ?: 'empty') : $billing['city'];
        $billing['state']       = empty($billing['state']) ? ($att->state_name() ?: 'empty') : $billing['state'];
        $billing['address']     = empty($billing['address']) ? ($att->address() ?: 'empty') : $billing['address'];
        $billing['address2']    = empty($billing['address2']) ? ($att->address2() ?: 'empty') : $billing['address2'];
        $billing['zip']         = empty($billing['zip']) ? ($att->zip() ?: 'empty') : $billing['zip'];
        $billing['phone']       = empty($billing['phone']) ? ($att->phone() ?: 'empty') : $billing['phone'];
        return $billing;
    }


    /**
     * Overwrite the billing details with what the order's payment source reports about the payer.
     *
     * @param array $billing
     * @param array $order
     * @return array
     */
    private static function withPayerDetails(array $billing, array $order): array
    {
        // Try getting the payer information from the payment source (PayPal).
        $payer = [];
        // A card (ACDC) payment ?
        if (! empty($order['payment_source']['card'])) {
            $payer = $order['payment_source']['card'];
            // Or maybe a PayPal Express payment ?
        } elseif (! empty($order['payment_source']['paypal'])) {
            $payer = $order['payment_source']['paypal'];
        }
        if (empty($payer)) {
            return $billing;
        }
        if (! empty($payer['name'])) {
            $billing = self::withPayerName($billing, $payer['name']);
        }
        // Possible info on the payer.
        $billing['credit_card'] = $payer['last_digits'] ?? $billing['credit_card'];
        $billing['email']       = $payer['email_address'] ?? $billing['email'];
        $billing['country']     = $payer['address']['country_code'] ?? $billing['country'];
        $billing['city']        = $payer['address']['city'] ?? $billing['city'];
        $billing['state']       = $payer['address']['state'] ?? $billing['state'];
        $billing['address']     = $payer['address']['address'] ?? $billing['address'];
        $billing['zip']         = $payer['address']['zip'] ?? $billing['zip'];
        return $billing;
    }


    /**
     * Apply the payer name that the order's payment source reports.
     *
     * @param array        $billing
     * @param array|string $name
     * @return array
     */
    private static function withPayerName(array $billing, $name): array
    {
        // Yup, payment_source card vs PayPal have different info about the payer. So need to differentiate.
        if (is_string($name)) {
            $full_name             = explode(' ', $name);
            $billing['first_name'] = $full_name[0] ?? $billing['first_name'];
            $billing['last_name']  = $full_name[1] ?? $billing['last_name'];
        }
        // PayPal info on the Payment:
        if (is_array($name)) {
            $billing['first_name'] = $name['given_name'] ?? $billing['first_name'];
            $billing['last_name']  = $name['surname'] ?? $billing['last_name'];
        }
        return $billing;
    }


    /**
     * The attendee post meta key that holds the billing info of this transaction's payment method.
     *
     * @param EE_Transaction $transaction
     * @return string
     * @throws EE_Error
     * @throws ReflectionException
     */
    private static function postMetaName(EE_Transaction $transaction): string
    {
        $payment_method = $transaction->payment_method();
        return $payment_method instanceof EE_Payment_Method
               && $payment_method->type_obj() instanceof EE_PMT_Base
            ? 'billing_info_' . $payment_method->type_obj()->system_name()
            : '';
    }
}
