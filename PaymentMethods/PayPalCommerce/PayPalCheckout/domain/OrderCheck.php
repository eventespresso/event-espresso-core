<?php

namespace EventEspresso\PaymentMethods\PayPalCommerce\PayPalCheckout\domain;

/**
 * Class OrderCheck
 *
 * The outcome of one check on a PayPal Checkout order: whether the order passed it, and the
 * message to show the buyer when it did not. A new check has not passed and carries no message.
 *
 * @package     Event Espresso
 * @subpackage  eea-paypal-commerce
 * @author      Nazar Kolivoshka
 * @since       5.0.64
 */
final class OrderCheck
{
    private bool   $passed  = false;

    private string $message = '';


    /**
     * The order passed the check.
     *
     * @return OrderCheck
     */
    public function pass(): OrderCheck
    {
        $this->passed  = true;
        $this->message = '';
        return $this;
    }


    /**
     * The order failed the check. The message tells the buyer why.
     *
     * @param string $message
     * @return OrderCheck
     */
    public function fail(string $message): OrderCheck
    {
        $this->passed  = false;
        $this->message = $message;
        return $this;
    }


    public function passed(): bool
    {
        return $this->passed;
    }


    /**
     * Empty when the order passed the check.
     *
     * @return string
     */
    public function message(): string
    {
        return $this->message;
    }
}
