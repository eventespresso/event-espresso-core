const paypal_payment_methods = {};

/**
 * @namespace paypal
 * @type {{
 *  Buttons: function,
 *  CardFields: function,
 * }}
 */

jQuery(document).ready(function ($) {
    // Initialize and run all versions of this payment method (EE Payment Methods Pro add-on allows PM versions).
    for (const slug in eeaPPCommerceParameters.pm_versions) {
        paypal_payment_methods[slug] = new EeaPayPalCheckout(slug);
        paypal_payment_methods[slug].initialize();
    }


    /**
     * @namespace eeaPPCommerceParameters
     * @type {{
     *    pm_versions: array,
     *    payment_currency: string,
     *    checkout_type: string,
     *    currency_sign: string,
     *    pp_order_nonce: string,
     *    currency: string,
     *    txn_id: int,
     *    org_country: string,
     *    decimal_places: int,
     *    site_name: string,
     *    active_states: array,
     *    no_spco_error: string,
     *    no_pm_error: string,
     *    browser_not_supported: string,
     *    get_token_error: string,
     *    form_validation_notice: string,
     *    no_verification_token: string,
     *    error_response: string,
     *    payment_error: string,
     *    no_order_id: string,
     *    general_pp_error: string,
     *    pp_canceled_msg: string,
     *    cf_render_error: string,
     *    pm_capture_error: string,
     *    not_acdc_eligible: string,
     *    contact_support_msg: string,
     *    processor_response: string,
     * }}
     */
    function EeaPayPalCheckout(pm_slug) {
        this.slug = pm_slug;
        this.paypal = {};
        this.transaction = {};
        this.spco = window.SPCO || null;

        /**
         * Initial setup.
         * @function
         */
        this.initialize = async function () {
            this.initializeObjects();
            // Ensure that the SPCO has loaded.
            if (typeof this.spco == null) {
                this.hidePm();
                this.throwError(eeaPPCommerceParameters.no_spco_error, '', this.slug, false);
                return false;
            }
            // Ensure that PayPal scripts loaded.
            if (typeof paypal === 'undefined') {
                this.hidePm();
                this.throwError(eeaPPCommerceParameters.no_pm_error, '', this.slug);
                return false;
            }
            // Prevent loading on registration page.
            if (!this.billing_form.length) {
                return false;
            }
            // PayPal components will require re-setup even if PM already initialized.
            if (this.initialized) {
                this.initiatePayPalSetup();
                this.disableSubmitButtons();
                return true;
            }
            this.selected = true;
            this.disableSubmitButtons();
            this.getTransactionData();
            this.initialized = true;
        };


        /**
         * Request the transaction information and store it in local variables.
         * @function
         * @return boolean
         */
        this.initializeObjects = function () {
            this.pp_order_id = this.pp_order_status = this.thrown_messages = '';
            this.pp_order_nonce = eeaPPCommerceParameters.pp_order_nonce;
            // True when the last submitted payment came from the card fields.
            this.paid_with_card = false;
            this.button_container_id = 'eep-' + pm_slug + '-payment-buttons';
            this.payment_method_select_lbl = $('#ee-available-payment-method-inputs-' + pm_slug + '-lbl');
            this.payment_method_info_div = $('#spco-payment-method-info-' + pm_slug);
            this.billing_form = $('#pp-' + pm_slug + '-billing-form');
            // PP order details
            this.order_nonce_input = $('#eea-' + pm_slug + '-order-nonce');
            // Seed the hidden input so the capture form submit carries the nonce.
            this.order_nonce_input.val(this.pp_order_nonce);
            this.order_id_input = $('#eea-' + pm_slug + '-order-id');
            this.order_status_input = $('#eea-' + pm_slug + '-order-status');
            // PP credit card fields
            this.card_name_id = this.slug + '-card-name';
            this.card_number_input_id = this.slug + '-card-number';
            this.card_cvv_input_id = this.slug + '-cvv';
            this.card_expiration_input_id = this.slug + '-expiration-date';
            this.type_separator_id = '#eep-ppc-separator-holder';
            this.card_fields_class = '.' + this.slug + '-card-fields';
            this.payment_form = this.order_nonce_input.parents('form:first');
            this.new_state_form_id = '#new_state_micro_form';
            // Billing inputs.
            this.bill_address = $('#pp-' + this.slug + '-billing-form-address');
            this.bill_address2 = $('#pp-' + this.slug + '-billing-form-address2');
            this.bill_city = $('#pp-' + this.slug + '-billing-form-city');
            this.bill_state = $('#pp-' + this.slug + '-billing-form-state');
            this.bill_country = $('#pp-' + this.slug + '-billing-form-country');
            this.bill_zip = $('#pp-' + this.slug + '-billing-form-zip');
            this.bill_phone = $('#pp-' + this.slug + '-billing-form-phone');
            this.add_new_state = $('#pp-' + this.slug + '-billing-form-nsmf_add_new_state');
        };


        /**
         * Requests the transaction information and saves it to local variables.
         * @function
         * @return boolean
         */
        this.getTransactionData = function () {
            const this_pm = this;
            const request_parameters = {
                step: 'payment_options',
                action: 'get_transaction_details_for_gateways',
                selected_method_of_payment: this_pm.slug,
                generate_reg_form: false,
                process_form_submission: false,
                noheader: true,
                ee_front_ajax: true,
                EESID: eei18n.EESID,
                revisit: eei18n.revisit,
                e_reg_url_link: eei18n.e_reg_url_link
            };

            $.ajax({
                type: "POST",
                url: eei18n.ajax_url,
                data: request_parameters,
                dataType: "json",
                beforeSend: function () {
                    this_pm.spco.do_before_sending_ajax();
                },
                success: function (response) {
                    // If we can't get a transaction data we can't set up a checkout.
                    if (response['error'] || typeof response['TXN_ID'] == 'undefined' || response['TXN_ID'] == null) {
                        return this_pm.spco.submit_reg_form_server_error();
                    }
                    // Save transaction data.
                    this_pm.transaction = response;
                    // Now we can set up PayPal. PayPal buttons and/or Card Fields.
                    this_pm.initiatePayPalSetup();
                    this_pm.spco.end_ajax();
                    return true;
                },
                error: function () {
                    this_pm.spco.end_ajax();
                    this_pm.spco.submit_reg_form_server_error();
                    return false;
                }
            });
        };


        /**
         * Initiates the PayPal checkout setup.
         * @function
         */
        this.initiatePayPalSetup = function () {
            const bothEnabled = eeaPPCommerceParameters.checkout_type === 'all';
            // Card fields show for ACDC-only or both.
            if (bothEnabled || eeaPPCommerceParameters.checkout_type === 'ppcp') {
                this.setupCardSession();
            }
            // PayPal buttons (with the enabled funding stack) show for express checkout or both.
            if (bothEnabled || eeaPPCommerceParameters.checkout_type === 'express_checkout') {
                this.setupPayPalSession();
            }
        };


        /**
         * Renders the PayPal (and enabled funding) buttons.
         * @function
         */
        this.setupPayPalSession = function () {
            const this_pm = this;
            this_pm.spco.do_before_sending_ajax();
            paypal.Buttons({
                createOrder: function () {
                    return this_pm.createOrder(null, 'paypal');
                },
                onApprove: function (data) {
                    this_pm.hideACDCForm();
                    this_pm.paid_with_card = false;
                    this_pm.pp_order_id = data.orderID;
                    this_pm.order_id_input.val(data.orderID);
                    this_pm.completePayment(this_pm);
                },
                onError: function (error) {
                    console.error(eeaPPCommerceParameters.general_pp_error, error);
                    if (String(error).includes('PAYMENT_ALREADY_DONE')) {
                        // Hide any return to cart buttons, etc.
                        $('.hide-me-after-successful-payment-js').hide();
                        this_pm.saveOrderData();
                        this_pm.hideACDCForm();
                        this_pm.spco.enable_submit_buttons();
                        this_pm.order_nonce_input.parents('form:first').find('.spco-next-step-btn').trigger('click');
                    } else {
                        this_pm.throwError(eeaPPCommerceParameters.payment_error, error, this_pm.slug);
                    }
                },
                onCancel: function () {
                    console.error(eeaPPCommerceParameters.pp_canceled_msg);
                    this_pm.displayError(eeaPPCommerceParameters.pp_canceled_msg);
                },
            }).render('#' + this_pm.button_container_id);
            this_pm.spco.end_ajax();
        };


        /**
         * Renders the advanced Card Fields. 3D Secure is triggered via the order's verification method.
         * @function
         */
        this.setupCardSession = function () {
            const this_pm = this;
            this_pm.spco.do_before_sending_ajax();
            const cardFields = paypal.CardFields({
                createOrder: function () {
                    return this_pm.createOrder(null, 'card');
                },
                onApprove: function (data) {
                    this_pm.paid_with_card = true;
                    this_pm.pp_order_id = data.orderID;
                    this_pm.order_id_input.val(data.orderID);
                    this_pm.completePayment(this_pm);
                },
                onError: function (error) {
                    console.error(eeaPPCommerceParameters.pm_capture_error, error);
                    this_pm.spco.end_ajax();
                    this_pm.highlightCardFieldsError(true);
                },
                style: {
                    'input': {
                        'font-size': '16px',
                        'font-family': 'helvetica, tahoma, calibri, sans-serif',
                        'color': '#3a3a3a',
                        'padding': '0.5rem 0.75rem',
                    },
                    'input::placeholder': {'color': 'rgba(58, 58, 58, 0.5)'},
                    ':focus': {'color': '#000000'},
                    '.invalid': {'color': '#c0392b'},
                },
            });
            // Only render the fields if the merchant is eligible for advanced card payments.
            if (cardFields.isEligible()) {
                Promise.all([
                    cardFields.NumberField().render('#' + this_pm.card_number_input_id),
                    cardFields.CVVField().render('#' + this_pm.card_cvv_input_id),
                    cardFields.ExpiryField().render('#' + this_pm.card_expiration_input_id),
                    cardFields.NameField().render('#' + this_pm.card_name_id),
                ]).catch(function (err) {
                    this_pm.throwError(eeaPPCommerceParameters.cf_render_error, err || '', this_pm.slug);
                });
                this_pm.addCardFieldsListener(cardFields);
            } else {
                this_pm.hideACDCForm();
                this_pm.displayError(eeaPPCommerceParameters.not_acdc_eligible);
                this_pm.logError(
                    'Card fields not rendered: this PayPal account is not eligible for advanced card payments.',
                    this_pm.slug
                );
            }
            this_pm.spco.end_ajax();
        };


        /**
         * Submit the card fields payment. The SDK creates the order (via the createOrder callback),
         * runs 3D Secure, and fires onApprove on success.
         * @function
         */
        this.submitCardPayment = function (cardFields, billing_info) {
            const this_pm = this;
            return cardFields.submit({
                billingAddress: {
                    addressLine1: billing_info.address,
                    addressLine2: billing_info.address2,
                    adminArea2: billing_info.city,
                    adminArea1: billing_info.state,
                    postalCode: billing_info.zip,
                    countryCode: billing_info.country,
                }
            }).catch(function (err) {
                // Make sure we don't leave the checkout silently stuck.
                this_pm.spco.end_ajax();
                this_pm.highlightCardFieldsError(true);
                // No order id means createOrder() already reported the failure.
                if (! this_pm.pp_order_id) {
                    return;
                }
                // The order existed but the 3D Secure / capture step failed, so this catch is the only handler.
                this_pm.throwError(eeaPPCommerceParameters.pm_capture_error, err || '', this_pm.slug);
            });
        };


        /**
         * Listener for the card fields submit action.
         * @function
         */
        this.addCardFieldsListener = function (cardFields) {
            const this_pm = this;
            // Namespaced + rebound so re-selecting the PM never stacks a second handler.
            $("#" + this_pm.slug + "-submit").off('click.eepPpc').on('click.eepPpc', function (event) {
                event.preventDefault();
                // Clear any error highlights from a previous declined attempt.
                this_pm.highlightCardFieldsError(false);
                // Validate the EE billing form.
                if (! this_pm.payment_form.valid()) {
                    this_pm.displayError(
                        eeaPPCommerceParameters.form_validation_notice,
                        $('#' + this_pm.card_number_input_id)
                    );
                    return;
                }
                // If we already have a completed order, just finish the payment (don't re-capture).
                if (this_pm.pp_order_id && this_pm.pp_order_status === 'COMPLETED') {
                    this_pm.completePayment(this_pm);
                    return;
                }
                const billing_info = this_pm.getBillingInfo();
                if (! billing_info.address2) {
                    billing_info.address2 = '';
                }
                // Submit the card fields (creates the order and runs 3D Secure; onApprove handles success).
                this_pm.submitCardPayment(cardFields, billing_info);
            });
        };


        /**
         * Toggle an error highlight on the card field containers (the fields are in iframes,
         * so the highlight goes on their wrappers).
         * @function
         */
        this.highlightCardFieldsError = function (show) {
            const container_ids = [
                this.card_number_input_id,
                this.card_cvv_input_id,
                this.card_expiration_input_id,
                this.card_name_id,
            ];
            container_ids.forEach((container_id) => {
                $('#' + container_id).toggleClass('eep-ppc-field-error', show);
            });
        };


        this.getBillingInfo = function () {
            const state_id = this.bill_state.val();
            let state = '';
            for (const key in eeaPPCommerceParameters.active_states) {
                if (state_id === key) {
                    state = eeaPPCommerceParameters.active_states[key];
                }
            }
            let bill_address2 = this.bill_address2.val();
            if (!bill_address2) {
                bill_address2 = '';
            }
            return {
                address: this.bill_address.val(),
                address2: bill_address2,
                city: this.bill_city.val(),
                state: state,
                state_id: state_id,
                country: this.bill_country.val(),
                zip: this.bill_zip.val(),
            };
        };


        /**
         * Send a request to the server side to create an Order through the PayPal API.
         * @function
         */
        this.createOrder = function (billing_info, source) {
            console.log('function createOrder()');
            this.spco.do_before_sending_ajax();
            // Do we already have a complete order?
            if (this.pp_order_id && this.pp_order_status && this.pp_order_status === 'COMPLETED') {
                this.spco.end_ajax();
                return this.pp_order_id;
            }
            // Create a new order.
            const this_pm = this;
            const request_data = new FormData();
            request_data.append('action', 'eeaPPCCreateOrder');
            // EE loads the visitor's session only for EE AJAX requests; the server checks the session checkout.
            request_data.append('ee_front_ajax', 1);
            // The page's EE session, as SPCO requests send it; the PHP session cookie may name another one.
            request_data.append('EESID', eei18n.EESID);
            request_data.append('txn_id', this_pm.transaction['TXN_ID']);
            request_data.append('pp_order_nonce', eeaPPCommerceParameters.pp_order_nonce);
            request_data.append('payment_method', this.slug);
            request_data.append('billing_info', JSON.stringify(billing_info));
            // Which payment source this order is for ('card' orders get 3D Secure verification server-side).
            request_data.append('payment_source', source || 'paypal');
            // Do a request to create an Order.
            return fetch(eei18n.ajax_url, {
                method: 'POST',
                body: request_data
            })
                .then((response) => response.json())
                .then((response_data) => {
                    console.log('-- createOrder response:', response_data);
                    if (typeof response_data.pp_order_id !== 'undefined') {
                        this_pm.saveOrderData(response_data);
                        this_pm.spco.end_ajax();
                        return response_data.pp_order_id;
                    } else {
                        let message = eeaPPCommerceParameters.no_order_id;
                        if (typeof response_data.error !== 'undefined') {
                            message = response_data.error;
                        }
                        // Creation failed, so drop any prior Order ID.
                        this_pm.pp_order_id = '';
                        this_pm.throwError(message, response_data, this_pm.slug, false);
                        console.log('-- createOrder return false!');
                        this_pm.spco.end_ajax();
                        return false;
                    }
                })
                .catch((error) => {
                    this_pm.pp_order_id = '';
                    this_pm.throwError(eeaPPCommerceParameters.payment_error, error, this_pm.slug);
                });
        };


        /**
         * Hide the advanced credit debit card fields.
         * @function
         */
        this.hideACDCForm = function () {
            const card_fields = [
                $(this.card_fields_class),
                $(this.type_separator_id),
                $(this.new_state_form_id),
            ];
            const bill_fields = [
                this.bill_address,
                this.bill_address2,
                this.bill_city,
                this.bill_state,
                this.bill_country,
                this.bill_zip,
                this.bill_phone,
                this.add_new_state,
            ];
            // No need to validate this form, disable inputs.
            SPCO.remove_previous_validation_rules();
            // Send additional POST data with the form submit
            SPCO.additional_post_data += '&eep_ppc_skip_form_validation=true';
            $.each(bill_fields, function (index, field) {
                    field.parent().hide();
                    field.removeAttr('required');
                }
            );
            // Hide card fields as well.
            $.each(card_fields, function (index, field) {
                    field.hide();
                }
            );
        };


        /**
         * Add order data to the payment form to pass it to the gateway.
         * @function
         */
        this.saveOrderData = function (order_data) {
            console.log('function saveOrderData()', order_data);
            // Check each parameter before setting its value.
            if (typeof order_data.pp_order_id !== 'undefined' && order_data.pp_order_id) {
                this.pp_order_id = order_data.pp_order_id;
                this.order_id_input.val(order_data.pp_order_id);
            }
            if (typeof order_data.pp_order_status !== 'undefined' && order_data.pp_order_status) {
                this.pp_order_status = order_data.pp_order_status;
                this.order_status_input.val(order_data.pp_order_status);
            }
        };


        /**
         * Complete the payment. Do the required last steps to submit this payment.
         * @function
         */
        this.completePayment = function (this_pm) {
            // Hide any return to cart buttons, etc.
            $('.hide-me-after-successful-payment-js').hide();
            // Trigger click event on SPCO "Proceed to Next Step" button.
            this_pm.spco.enable_submit_buttons();
            this_pm.order_nonce_input.parents('form:first').find('.spco-next-step-btn').trigger('click');
            this_pm.spco.end_ajax();
            // Namespaced + rebound so it never stacks a duplicate listener across payment attempts.
            this_pm.spco.main_container.off('spco_process_response.eepPpc').on('spco_process_response.eepPpc', (event, nextStep, response) => {
                // Disable the spco submit button in case there was an error response.
                if (!response.success) {
                    this_pm.disableSubmitButtons();
                    // A declined card capture (e.g. do_direct_payment failure) flags the still-visible card fields.
                    if (this_pm.paid_with_card) {
                        this_pm.highlightCardFieldsError(true);
                    }
                }
            });
            this_pm.clearOrder();
        };


        /**
         * Clear order data.
         * @function
         */
        this.clearOrder = function () {
            console.log('function clearOrder()');
            this.pp_order_id = '';
            return true;
        };


        /**
         * Display a message for the buyer, and log the technical detail separately.
         *
         * The buyer sees `message` only. PayPal's own wording, its JSON and the earlier messages of
         * this instance go to the console and the payment method log.
         *
         * @function
         * @param message       Buyer-facing and translated.
         * @param details       Technical detail, for the console and the log.
         * @param pm_slug
         * @param log_error
         * @param display_error
         */
        this.throwError = function (message, details, pm_slug, log_error, display_error) {
            let diagnostic = eeaPPCommerceParameters.error_response;
            const this_pm = this;
            if (message) {
                diagnostic = diagnostic + ': ' + message;
            }
            if (typeof details.message !== 'undefined') {
                diagnostic = diagnostic + ' ' + eeaPPCommerceParameters.processor_response + details.message;
            }
            // Also account for already thrown messages in this instance, in case there are more that are thrown.
            diagnostic = diagnostic + '<br/><br/>' + this_pm.thrown_messages;
            this_pm.thrown_messages = diagnostic;
            // But clear them after 15 seconds.
            setTimeout(function () {
                this_pm.thrown_messages = '';
            }, 15000);
            console.error(diagnostic, details);
            // front-end message
            if (display_error !== false) {
                this.displayError(message + ' ' + eeaPPCommerceParameters.contact_support_msg);
            }
            // add to PM logs
            if (typeof log_error === 'undefined' || log_error === true) {
                if (details && typeof details !== 'string') {
                    details = JSON.stringify(details);
                }
                diagnostic += details ? ' | ' + details : '';
                this.logError(diagnostic, pm_slug);
            }
        };


        /**
         * Simply hides the PM selector.
         * @function
         */
        this.hidePm = function () {
            this.payment_method_select_lbl.hide();
            this.payment_method_info_div.hide();
        };


        /**
         * Scroll to top and display the error message.
         * @function displayError
         */
        this.displayError = function (message, item) {
            let notification = this.spco.generate_message_object('', '', message);
            if (typeof item === 'undefined' || typeof item.offset() === 'undefined') {
                item = this.spco.main_container;
            }
            this.spco.scroll_to_top_and_display_messages(item, notification, true);
        };


        /**
         * Logs this error in the EE system (Payment Methods >> Logs).
         * @function
         * @param  {string} message
         * @param  {EeaPayPalCheckout} pm_slug
         */
        this.logError = function (message, pm_slug) {
            const ajax_url = typeof ajaxurl === 'undefined' ? eei18n.ajax_url : ajaxurl;
            $.ajax({
                type: 'POST',
                dataType: 'json',
                url: ajax_url,
                data: {
                    action: 'eeaPPCommerceLogError',
                    pm_slug: pm_slug,
                    txn_id: eeaPPCommerceParameters.txn_id,
                    message: message,
                }
            });
        };


        /**
         * Deactivate SPCO submit buttons to prevent submitting with no payment.
         * @function disableSubmitButtons
         */
        this.disableSubmitButtons = function () {
            if (this.selected && this.order_nonce_input.length > 0) {
                this.spco.allow_enable_submit_buttons = false;
                this.spco.disable_submit_buttons();
            }
        };


        /**
         * This disassembles current payment method's setup.
         * @function tearDown
         */
        this.tearDown = function () {
            // Head out if this PM is not initialized anymore.
            if (!this.initialized) {
                return;
            }
            // Unbind the submit handler and clear the rendered widgets so re-selecting this PM
            // doesn't stack duplicate handlers or duplicate buttons/card fields.
            $("#" + this.slug + "-submit").off('click.eepPpc');
            $('#' + this.button_container_id).empty();
            $('#' + this.card_number_input_id).empty();
            $('#' + this.card_cvv_input_id).empty();
            $('#' + this.card_expiration_input_id).empty();
            $('#' + this.card_name_id).empty();
            // Drop any lingering decline highlight so it doesn't reappear when this PM is re-selected.
            this.highlightCardFieldsError(false);
            // Reset the setup.
            this.initialized = false;
        };


        // Initialize this PM if SPCO reg step changes to "payment_options".
        this.spco.main_container.on('spco_display_step', (event, step_to_show) => {
            if (typeof step_to_show !== 'undefined' && step_to_show === 'payment_options') {
                this.initialize();
            }
        });

        // Also initialize this PM if the selected method of payment changes.
        this.spco.main_container.on('spco_switch_payment_methods', (event, payment_method) => {
            if (typeof payment_method !== 'undefined' && payment_method === this.slug) {
                this.selected = true;
                this.initialize();
            } else {
                this.selected = false;
                this.tearDown();
            }
        });
    }
});
