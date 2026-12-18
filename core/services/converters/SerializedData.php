<?php

namespace EventEspresso\core\services\converters;

/**
 * SerializedData
 *
 * @package    Event Espresso
 * @subpackage EventEspresso\core\services\converters
 * @author     Brent Christensen
 * @since      5.0.64
 */
class SerializedData
{
    /**
     * for detecting serialized classes
     */
    public const TYPE_CLASS = 'C';

    /**
     * for detecting serialized Enums
     */
    public const TYPE_ENUM = 'E';

    /**
     * for detecting serialized objects
     */
    public const TYPE_OBJECT = 'O';


    /**
     * @param mixed  $value usually a string, but could be an array or object
     * @param string $token one of the TYPE_* constants from above
     * @return bool
     * @since  5.0.64
     */
    private static function isSerializedDataType($value, string $token): bool
    {
        return is_string($value) && preg_match("/^$token:[0-9]+:/", trim($value)) === 1;
    }


    /**
     * true for text like C:11:"ArrayObject":21:{...} which is_serialized() does not match
     *
     * @param mixed $value usually a string, but could be an array or object
     * @return bool        true if string is a serialized class: "C:{...}"
     * @since  5.0.64
     */
    public static function isSerializedClass($value): bool
    {
        return SerializedData::isSerializedDataType($value, SerializedData::TYPE_CLASS);
    }


    /**
     * @param mixed $value usually a string, but could be an array or object
     * @return bool        true if string is a serialized enum: "E:{...}"
     * @since  5.0.64
     */
    public static function isSerializedEnum($value): bool
    {
        return SerializedData::isSerializedDataType($value, SerializedData::TYPE_ENUM);
    }


    /**
     * @param mixed $value usually a string, but could be an array or object
     * @return bool        true if string is a serialized object: "O:{...}"
     * @since  5.0.64
     */
    public static function isSerializedObject($value): bool
    {
        return SerializedData::isSerializedDataType($value, SerializedData::TYPE_OBJECT);
    }


    /**
     *  ▄▄
     *  ██ ██▄  ▄██ █████▄ ▄████▄ █████▄  ██████ ▄████▄ ███  ██ ██████  ██
     *  ██ ██ ▀▀ ██ ██▄▄█▀ ██  ██ ██▄▄██▄   ██   ██▄▄██ ██ ▀▄██   ██    ██
     *  ██ ██    ██ ██     ▀████▀ ██   ██   ██   ██  ██ ██   ██   ██    ▄▄
     *
     * If $allow_objects is true, this will unserialize EVERYTHING including ALL objects AND classes,
     * and should ONLY be used for content that is 100% trusted with zero public user access.
     * Uses `maybe_unserialize` under the hood.
     * Also accounts for a WP bug: http://core.trac.wordpress.org/ticket/26118
     * and unserializes a second time if the value is a serialized class, and $allow_objects is true.
     * If $allow_objects is false, then no object is created: each one is returned as a `__PHP_Incomplete_Class`.
     *
     * @param mixed $value         usually a string, but could be an array or object
     * @param bool  $allow_objects When false, no PHP object is created from the data.
     * @return mixed the UN-serialized data
     */
    public static function maybeUnserialize($value, bool $allow_objects = true)
    {
        return $allow_objects
            ? SerializedData::maybeUnserializeAll($value)
            : SerializedData::maybeUnserializeSafely($value);
    }


    /**
     * ▄▄
     * ██ ██▄  ▄██ █████▄ ▄████▄ █████▄  ██████ ▄████▄ ███  ██ ██████  ██
     * ██ ██ ▀▀ ██ ██▄▄█▀ ██  ██ ██▄▄██▄   ██   ██▄▄██ ██ ▀▄██   ██    ██
     * ██ ██    ██ ██     ▀████▀ ██   ██   ██   ██  ██ ██   ██   ██    ▄▄
     *
     * This will unserialize EVERYTHING including ALL objects AND classes,
     * and should ONLY be used for content that is 100% trusted with zero public user access.
     *
     * @param mixed $value usually a string, but could be an array or object
     * @return mixed
     * @since  5.0.64
     */
    public static function maybeUnserializeAll($value)
    {
        // it's possible that this still has serialized data if it's the session.
        // WP has a bug, http://core.trac.wordpress.org/ticket/26118 that doesn't unserialize this automatically.
        return SerializedData::maybeUnserializeClass(maybe_unserialize($value));
    }


    /**
     * This will unserialize EVERYTHING by default, but allows list of specific classes to use as filter.
     * Unlike maybeUnserializeAll(), it only unserializes once.
     *
     * @param mixed $value   usually a string, but could be an array or object
     * @param array{
     *      allowed_classes?: bool|list<class-string>,
     *      max_depth?: int
     *  }           $options defaults to [], which allows all classes
     * @return mixed|string
     * @since  5.0.64
     */
    public static function maybeUnserializeAndAllowClasses($value, array $options = [])
    {
        $data = is_serialized($value)
            ? SerializedData::unserialize($value, $options)
            : $value;
        return is_string($data) ? trim($data) : $data;
    }


    /**
     * will unserialize supplied value only if it is a serialized class; ex: "C:{...}"
     *
     * @param mixed $value usually a string, but could be an array or object
     * @return mixed
     * @since  5.0.64
     */
    private static function maybeUnserializeClass($value)
    {
        $data = SerializedData::isSerializedClass($value)
            ? SerializedData::unserialize($value)
            : $value;
        return is_string($data) ? trim($data) : $data;
    }


    /**
     * This will NOT create objects: each one in the data is returned as a `__PHP_Incomplete_Class`
     *
     * @param mixed $value usually a string, but could be an array or object
     * @return mixed|string
     * @since  5.0.64
     */
    public static function maybeUnserializeSafely($value)
    {
        $data = is_serialized($value)
            ? SerializedData::unserialize($value, ['allowed_classes' => false])
            : $value;
        return is_string($data) ? trim($data) : $data;
    }


    /**
     * @param mixed $value usually a string, but could be an array or object
     * @return array|mixed|object|string
     * @since  5.0.64
     */
    public static function serialize($value)
    {
        // maybe_serialize() does not see the "C:" format as serialized, so it would store that text as is
        return SerializedData::isSerializedClass($value) ? serialize($value) : maybe_serialize($value);
    }


    /**
     * @param string $value a string that has already been confirmed to be serialized data
     * @param array{
     *     allowed_classes?: bool|list<class-string>,
     *     max_depth?: int
     * }             $options
     * @return mixed
     * @since  5.0.64
     */
    public static function unserialize(string $value, array $options = [])
    {
        return @unserialize(trim($value), $options);
    }
}
