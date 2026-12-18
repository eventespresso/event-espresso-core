<?php

namespace EventEspresso\core\services\orm\model_field\normalizers;

/**
 * Base class for normalizers that change strings, also the strings inside arrays.
 *
 * @since 5.0.64
 */
abstract class StringNormalizer implements FieldNormalizer
{
    /**
     * Runs the callback on a string, or on every string inside an array. Keeps array keys.
     * Returns any other value unchanged, and does not look inside objects.
     *
     * @param mixed    $value
     * @param callable $callback receives a string and returns a string
     * @return mixed
     */
    protected static function mapStrings($value, callable $callback)
    {
        if (is_string($value)) {
            return $callback($value);
        }
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[ $key ] = static::mapStrings($item, $callback);
            }
        }
        return $value;
    }
}
