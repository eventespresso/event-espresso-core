<?php

namespace EventEspresso\PaymentMethods\PayPalCommerce\PayPalCheckout\forms;

use EE_Payment_Method_Form;
use EE_PMT_Base;
use EE_PMT_PayPalCheckout;
use EE_Payment_Method;
use EE_Error;
use EE_Form_Section_HTML;
use EE_Select_Input;
use EE_Checkbox_Multi_Input;
use EED_PayPalOnboard;
use EEH_HTML;
use EventEspresso\PaymentMethods\PayPalCommerce\domain\Domain;
use EventEspresso\PaymentMethods\PayPalCommerce\tools\extra_meta\PayPalExtraMetaManager;
use ReflectionException;

/**
 * Class SettingsForm
 *
 * @package     Event Espresso
 * @subpackage  eea-paypal-commerce
 * @author      Nazar Kolivoshka
 */
class SettingsForm extends EE_Payment_Method_Form
{
    /**
     *  Payment method.
     *
     * @var EE_PMT_Base|null
     */
    protected $payment_method = null;

    /**
     *  Payment method instance.
     *
     * @var EE_PMT_Base|null
     */
    protected $pm_instance = null;


    /**
     * Class constructor.
     *
     * @param EE_PMT_PayPalCheckout $payment_method
     * @param EE_Payment_Method     $pm_instance
     * @throws EE_Error
     * @throws ReflectionException
     */
    public function __construct(EE_PMT_PayPalCheckout $payment_method, EE_Payment_Method $pm_instance)
    {
        $form_parameters      = [];
        $this->payment_method = $payment_method;
        $this->pm_instance    = $pm_instance;
        // Allow Advanced Card Checkout if PPCP checkout type was possible and selected when onboarding.
        $allowed_type = PayPalExtraMetaManager::getPmOption($pm_instance, Domain::META_KEY_ALLOWED_CHECKOUT_TYPE);
        $is_onboard   = EED_PayPalOnboard::isOnboard($pm_instance);
        if ($is_onboard) {
            if ($allowed_type === Domain::CHECKOUT_TYPE_PPCP || $allowed_type === Domain::CHECKOUT_TYPE_ALL) {
                $form_parameters = $this->addCheckoutTypeSelect($form_parameters);
            }
            // If the checkout type is currently set to ACDC only, don't add funding options
            if ($pm_instance->get_extra_meta(Domain::META_KEY_CHECKOUT_TYPE, true) !== Domain::CHECKOUT_TYPE_PPCP) {
                $form_parameters = $this->addFundingOptions($form_parameters);
            }
        }
        // Build the PM form.
        parent::__construct($form_parameters);
        // Add a form for PayPal Onboard.
        $this->addOnboardingForm($payment_method, $pm_instance);
        // Add the clear data button.
        $this->clearMetadataButton($pm_instance);
        // Disable inputs if needed.
        $this->toggleSubsections($pm_instance);
    }


    /**
     * Adds an onboarding form as a subsection.
     *
     * @param EE_PMT_PayPalCheckout $payment_method
     * @param EE_Payment_Method     $pm_instance
     * @return void
     */
    public function addOnboardingForm(EE_PMT_PayPalCheckout $payment_method, EE_Payment_Method $pm_instance): void
    {
        // Add the connect button before the app id field.
        try {
            $this->add_subsections(
                [
                    'paypal_onboard' => new OnboardingForm($payment_method, $pm_instance),
                ],
                'PMD_debug_mode',
                false
            );
        } catch (EE_Error $e) {
            // Simply don't add the form.
        }
    }


    /**
     * Add a checkout type select.
     *
     * @param array $form_parameters
     * @return array
     * @throws EE_Error
     * @throws ReflectionException
     */
    public function addCheckoutTypeSelect(array $form_parameters): array
    {
        $pm_slug = $this->pm_instance->slug();
        // Section to be displayed if onboard.
        $form_parameters['extra_meta_inputs'][ Domain::META_KEY_CHECKOUT_TYPE ] = new EE_Select_Input(
            [
                Domain::CHECKOUT_TYPE_EXPRESS => esc_html__('Express Checkout', 'event_espresso'),
                Domain::CHECKOUT_TYPE_PPCP    => esc_html__('Advanced Credit and Debit Card payments', 'event_espresso'),
                Domain::CHECKOUT_TYPE_ALL     => esc_html__('Both, Express Checkout and ACDC', 'event_espresso'),
            ],
            [
                'html_name'  => "eep_checkout_type_option_$pm_slug",
                'html_id'    => "eep_checkout_type_option_$pm_slug",
                'html_class' => "eep-checkout-type-option-$pm_slug",
                'required'   => true,
                'default'    => PayPalExtraMetaManager::getPmOption(
                    $this->pm_instance,
                    Domain::META_KEY_ALLOWED_CHECKOUT_TYPE
                ),
            ]
        );
        return $form_parameters;
    }


    /**
     * Add a checkout type select.
     *
     * @param array $form_parameters
     * @return array
     * @throws EE_Error
     * @throws ReflectionException
     */
    public function addFundingOptions(array $form_parameters): array
    {
        $pm_slug = $this->pm_instance->slug();
        // Drop any outdated funding options (e.g. giropay/sofort) from the saved value.
        SettingsForm::normalizeFundingOptions($this->pm_instance);
        // Section to be displayed if onboard.
        $form_parameters['extra_meta_inputs'][ Domain::META_KEY_FUNDING_OPTIONS ] = new EE_Checkbox_Multi_Input(
            [
                'venmo'       => esc_html__('Venmo', 'event_espresso'),
                'paylater'    => esc_html__('Pay Later', 'event_espresso'),
                'credit'      => esc_html__('PayPal Credit', 'event_espresso'),
                'bancontact'  => esc_html__('Bancontact', 'event_espresso'),
                'blik'        => esc_html__('BLIK', 'event_espresso'),
                'eps'         => esc_html__('EPS', 'event_espresso'),
                'ideal'       => esc_html__('iDEAL', 'event_espresso'),
                'mercadopago' => esc_html__('Mercado Pago', 'event_espresso'),
                'mybank'      => esc_html__('MyBank', 'event_espresso'),
                'p24'         => esc_html__('Przelewy24', 'event_espresso'),
                'sepa'        => esc_html__('SEPA', 'event_espresso'),
            ],
            [
                'html_name'       => "eep_checkout_funding_options_$pm_slug",
                'html_id'         => "eep_checkout_funding_options_$pm_slug",
                'html_class'      => "eep-checkout-funding-options-$pm_slug",
                'html_label_text' => esc_html__('Enable PayPal funding options:', 'event_espresso'),
                'default'         => Domain::FUNDING_OPTIONS,
            ]
        );
        return $form_parameters;
    }


    /**
     * Rewrites the stored funding options to the currently supported set, once, if it holds outdated values.
     *
     * @param EE_Payment_Method $pm_instance
     * @return void
     * @throws EE_Error
     * @throws ReflectionException
     */
    public static function normalizeFundingOptions(EE_Payment_Method $pm_instance): void
    {
        $stored = $pm_instance->get_extra_meta(Domain::META_KEY_FUNDING_OPTIONS, true, []);
        if (! is_array($stored)) {
            return;
        }
        $supported = array_values(array_intersect($stored, Domain::FUNDING_OPTIONS));
        // Rewrite if the stored list actually holds outdated options.
        if ($supported !== $stored) {
            PayPalExtraMetaManager::savePmOption($pm_instance, Domain::META_KEY_FUNDING_OPTIONS, $supported);
        }
    }


    /**
     * Adds a button for clearing the PM metadata.
     *
     * @param EE_Payment_Method $pm_instance
     * @return void
     * @throws ReflectionException
     */
    public function clearMetadataButton(EE_Payment_Method $pm_instance): void
    {
        try {
            $is_onboard = EED_PayPalOnboard::isOnboard($pm_instance);
            if ($is_onboard) {
                return;
            }
            $button_text = sprintf(
                esc_html__('Clear %1$s metadata', 'event_espresso'),
                $pm_instance->admin_name()
            );
            $this->add_subsections(
                [
                    'clear_pm_metadata' => new EE_Form_Section_HTML(
                        EEH_HTML::tr(
                            EEH_HTML::th(esc_html__('Clear PM metadata ?', 'event_espresso')) .
                            EEH_HTML::td(
                                EEH_HTML::link(
                                    '',
                                    $button_text,
                                    $button_text,
                                    'eea_clear_metadata_' . $pm_instance->slug(),
                                    'espresso-button button button--secondary'
                                )
                            )
                        )
                    ),
                ],
                'PMD_order',
                false
            );
        } catch (EE_Error $e) {
            // Don't add the button if there's some error.
        }
    }


    /**
     * Toggles subsections depending on the OAuth status etc.
     *
     * @param EE_Payment_Method $pm_instance
     * @return void
     * @throws EE_Error
     */
    private function toggleSubsections(EE_Payment_Method $pm_instance): void
    {
        $onboard = EED_PayPalOnboard::isOnboard($pm_instance);
        // Don't allow changing the debug mode setting while connected.
        if ($onboard) {
            $debug_mode_input = $this->get_input('PMD_debug_mode', false);
            if (method_exists($debug_mode_input, 'isDisabled')) {
                $debug_mode_input->disable();
            }
        }
    }
}
