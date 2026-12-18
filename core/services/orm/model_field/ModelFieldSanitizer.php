<?php

namespace EventEspresso\core\services\orm\model_field;

use EE_Error;
use EventEspresso\core\services\orm\model_field\sanitizers\FieldSanitizer;
use InvalidArgumentException;
use UnexpectedValueException;
use WP_Exception;

/**
 * Gives a model field its own list of sanitizers. The model system runs them on each value that client code writes.
 * The class that uses this trait provides prepare_for_set(), get_model_name() and get_name().
 * An add-on that attaches a sanitizer must require the core version that ships this trait.
 *
 * @since 5.0.64
 */
trait ModelFieldSanitizer
{
    /**
     * @var FieldSanitizer[]
     */
    private array $field_sanitizers = [];


    /**
     * Adds a sanitizer to the end of this field's list. A field holds one sanitizer per class:
     * a second one of the same class takes the place of the first.
     *
     * @param FieldSanitizer $field_sanitizer
     * @since 5.0.64
     */
    public function addFieldSanitizer(FieldSanitizer $field_sanitizer): void
    {
        $class                            = get_class($field_sanitizer);
        $this->field_sanitizers[ $class ] = $field_sanitizer;
    }


    /**
     * Adds several sanitizers to the end of this field's list, in the order given.
     * A field holds one sanitizer per class: a second one of the same class takes the place of the first.
     *
     * @since 5.0.64
     * @param FieldSanitizer[] $field_sanitizers
     * @throws InvalidArgumentException When an entry is not a FieldSanitizer. The list does not change then.
     */
    public function addFieldSanitizers(array $field_sanitizers): void
    {
        foreach ($field_sanitizers as $field_sanitizer) {
            if (! $field_sanitizer instanceof FieldSanitizer) {
                throw new InvalidArgumentException(
                    sprintf(
                        // translators: %s: the name of a PHP interface.
                        esc_html__('Every field sanitizer must implement %s.', 'event_espresso'),
                        FieldSanitizer::class
                    )
                );
            }
        }
        foreach ($field_sanitizers as $field_sanitizer) {
            $this->addFieldSanitizer($field_sanitizer);
        }
    }


    /**
     * Removes the sanitizer of the given class from this field's list.
     *
     * @param string $sanitizer_class fully qualified class name
     * @since 5.0.64
     */
    public function removeFieldSanitizer(string $sanitizer_class): void
    {
        unset($this->field_sanitizers[ $sanitizer_class ]);
    }


    /**
     * Gets this field's sanitizers, in the order they run.
     *
     * @since 5.0.64
     * @return FieldSanitizer[]
     */
    public function getFieldSanitizers(): array
    {
        return $this->field_sanitizers;
    }


    /**
     * Runs this field's sanitizers on the value, and on the value that prepare_for_set() makes of it.
     * A sanitizer for a field type that unserializes on set must reject serialized data itself.
     * An exception from prepare_for_set() is not a refusal: it leaves this method as it is.
     *
     * @param mixed $value
     * @return mixed the sanitized value, or null when a sanitizer refuses it
     * @throws EE_Error
     * @throws UnexpectedValueException On a refused value, in debug mode.
     * @throws WP_Exception
     * @since 5.0.64
     */
    public function sanitizeField($value)
    {
        if (! $this->field_sanitizers) {
            return $value;
        }
        try {
            foreach ($this->field_sanitizers as $field_sanitizer) {
                $value = $field_sanitizer::sanitize($value);
            }
        } catch (UnexpectedValueException $exception) {
            return $this->refuseValue($exception);
        }
        // prepare_for_set() can uncover a value that a sanitizer refuses, like when it removes an HTML tag
        $prepared_value = $this->prepare_for_set($value);
        if ($prepared_value !== $value) {
            try {
                foreach ($this->field_sanitizers as $field_sanitizer) {
                    $field_sanitizer::sanitize($prepared_value);
                }
            } catch (UnexpectedValueException $exception) {
                return $this->refuseValue($exception);
            }
        }
        return $value;
    }


    /**
     * @param UnexpectedValueException $exception from the sanitizer that refused the value
     * @return null
     * @throws UnexpectedValueException In debug mode.
     * @throws WP_Exception
     */
    private function refuseValue(UnexpectedValueException $exception)
    {
        if (! $this->debug()) {
            error_log(
                sprintf(
                    // translators: %1$s: model name, %2$s: field name, %3$s: error message.
                    __('Invalid or missing value for the %1$s.%2$s model field. %3$s', 'event_espresso'),
                    $this->get_model_name(),
                    $this->get_name(),
                    $exception->getMessage()
                )
            );
            return null;
        }
        throw new UnexpectedValueException(
            sprintf(
                // translators: %1$s: model name, %2$s: field name, %3$s: error message.
                esc_html__('The value for %1$s.%2$s was refused. %3$s', 'event_espresso'),
                $this->get_model_name(),
                $this->get_name(),
                $exception->getMessage()
            ),
            0,
            $exception
        );
    }


    /**
     * true when a refused value throws: the environment type is not "production" and WP_DEBUG is on
     *
     * @return bool
     * @throws WP_Exception
     * @since 5.0.64
     */
    protected function debug(): bool
    {
        return wp_get_environment_type() !== 'production' && defined('WP_DEBUG') && WP_DEBUG;
    }
}
