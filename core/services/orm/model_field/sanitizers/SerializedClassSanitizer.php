<?php

namespace EventEspresso\core\services\orm\model_field\sanitizers;

use UnexpectedValueException;

/**
 * Refuses serialized PHP classes, also inside arrays and inside other serialized data.
 * Serialized data without a class, like a serialized array of strings, is allowed.
 *
 * @since 5.0.64
 */
class SerializedClassSanitizer implements FieldSanitizer
{
    /**
     * @since 5.0.64
     * @param mixed $value
     * @return mixed the same value
     * @throws UnexpectedValueException When the value is, or holds, a serialized PHP class.
     */
    public static function sanitize($value)
    {
        if (self::holdsSerializedClass($value)) {
            throw new UnexpectedValueException(esc_html__('Serialized classes are not allowed.', 'event_espresso'));
        }
        return $value;
    }


    /**
     * @param mixed $value
     * @param bool  $was_serialized true when the value came out of serialized data, so any object in it is refused
     */
    private static function holdsSerializedClass($value, bool $was_serialized = false): bool
    {
        if (is_object($value)) {
            return $was_serialized;
        }
        if (is_array($value)) {
            foreach ($value as $item) {
                if (self::holdsSerializedClass($item, $was_serialized)) {
                    return true;
                }
            }
            return false;
        }
        if (! is_string($value)) {
            return false;
        }
        $text = trim($value);
        // is_serialized() does not match the "C:" format
        if (! is_serialized($text) && ! preg_match('/^C:[0-9]+:/', $text)) {
            return false;
        }
        // never creates an object: a class becomes __PHP_Incomplete_Class
        $data = @unserialize($text, ['allowed_classes' => false]);
        if ($data === false && $text !== 'b:0;') {
            // PHP can not read it, so look for the start of a class, an old style class or an enum:
            // O:8:"stdClass", C:11:"ArrayObject" or E:7:"Foo:Bar" at the start, or after a ';' or '{'
            return (bool) preg_match('/(?:^|[;{])[OCE]:[0-9]+:"/', $text);
        }
        // the data can hold more serialized text, so check what came out of it too
        return self::holdsSerializedClass($data, true);
    }
}
