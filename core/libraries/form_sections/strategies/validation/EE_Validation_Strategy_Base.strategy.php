<?php

/**
 * Class EE_Validation_Strategy_Base
 *
 * @package               Event Espresso
 * @subpackage            core
 * @author                Mike Nelson
 * @since                 4.6
 */
abstract class EE_Validation_Strategy_Base extends EE_Form_Input_Strategy_Base
{
    protected $_validation_error_message = '';



    /**
     * @param null $validation_error_message
     */
    public function __construct($validation_error_message = null)
    {
        $this->_validation_error_message = $validation_error_message === null
            ? esc_html__('Input invalid', 'event_espresso')
            : $validation_error_message;
        parent::__construct();
    }



    /**
     * Performs validation on the request data that corresponds to this field.
     * If validation fails, should throw an EE_Validation_Error.
     * Note: most validate() functions should allow $normalized_value to be empty,
     * as its the job of the EE_Required_Validation_Strategy to ensure that the field isn't empty.
     *
     * @param mixed $normalized_value ready for validation. May very well be NULL (which, unless
     *                                this validation strategy is the 'required' validation strategy,
     *                                most should be OK with a null, empty string, etc)
     */
    public function validate($normalized_value)
    {
        // by default, the validation strategy does no validation. this should be implemented
    }


    /**
     * Whether wp_kses() removes or changes markup in the value. The value is stored as typed, so it passes
     * only when it ends outside a tag or comment and its markup matches the output of wp_kses().
     * Compare tags, attributes and comments while ignoring line break rewrites in ordinary text.
     *
     * @param string $value        The submitted text.
     * @param array  $allowed_tags Tag names as keys, arrays of allowed attributes as values.
     */
    protected function containsDisallowedHtml(string $value, array $allowed_tags): bool
    {
        $filtered = wp_kses($value, $allowed_tags);
        // Before WP 6.5 the tag processor can not detect an unfinished tag, and wp_kses() keeps valid HTML as typed.
        if (! method_exists(WP_HTML_Tag_Processor::class, 'paused_at_incomplete_token')) {
            return strlen($value) > strlen($filtered);
        }
        $markup = $this->markupTokens($value);
        return $markup === null || $markup !== $this->markupTokens($filtered);
    }


    /**
     * Lists the tags and comments of the HTML as a browser reads them, with attribute names and decoded values.
     * Returns null when the HTML ends inside a tag or comment.
     *
     * @param string $html The HTML to read.
     */
    private function markupTokens(string $html): ?array
    {
        $tokens    = [];
        $processor = new WP_HTML_Tag_Processor($html);
        while ($processor->next_token()) {
            if ($processor->get_token_type() === '#text') {
                continue;
            }
            $attributes = [];
            foreach ((array) $processor->get_attribute_names_with_prefix('') as $name) {
                $attributes[ $name ] = $processor->get_attribute($name);
            }
            ksort($attributes);
            // WordPress includes textarea and title text in the tag token and KSES can encode CR as &#xD;.
            $token_name = $processor->get_token_name();
            $tokens[]   = [
                $token_name,
                $processor->is_tag_closer(),
                $attributes,
                in_array($token_name, ['TEXTAREA', 'TITLE'], true) ? '' : $processor->get_modifiable_text(),
            ];
        }
        return $processor->paused_at_incomplete_token() ? null : $tokens;
    }



    /**
     * Gets the JS code for use in the jQuery validation js corresponding to this field when displaying.
     * For documentation, see http://jqueryvalidation.org/
     * Eg to generate the following js for validation, <br><code>
     *  $( "#myform" ).validate({
     *      rules: {
     *          field_name: {
     *              required: true,
     *              minlength: 3,
     *              equalTo: "#password"
     *          }
     *      }
     *  });
     * </code>
     * this function should return array('required'=>true,'minlength'=>3,'equalTo'=>'"#password"' ).
     * This is done so that if we are applying multiple sanitization strategies to a field,
     * we can easily combine them.
     *
     * @return array
     */
    public function get_jquery_validation_rule_array()
    {
        return array();
    }



    /**
     * Gets the i18n validation error message for when this validation strategy finds
     * the input is invalid. Used for both frontend and backend validation.
     *
     * @return string
     */
    public function get_validation_error_message()
    {
        return $this->_validation_error_message;
    }



    /**
     * Adds js variables for localization to the $other_js_data. These should be put
     * in each form's "other_data" javascript object.
     *
     * @param array $other_js_data
     * @return array
     */
    public function get_other_js_data($other_js_data = array())
    {
        return $other_js_data;
    }

    /**
     * Opportunity for this display strategy to call wp_enqueue_script and wp_enqueue_style.
     * This should be called during wp_enqueue_scripts
     */
    public function enqueue_js()
    {
    }
}
