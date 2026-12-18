<?php

namespace EventEspresso\core\services\orm\model_field\normalizers;

use EE_Model_Field_Base;
use EventEspresso\core\services\converters\SerializedData;

/**
 * For a column that holds text, or an array that the model system serializes.
 * Unlike the default logic of the serialized field types, it NEVER unserializes a value that client code sets.
 *  - set:     the value stays as given, so a string in serialized format stays text
 *  - save:    arrays and objects are serialized. A string in serialized format is serialized once more,
 *             so it reads back as the same text
 *  - read:    the stored value is unserialized once. The child class decides whether that may create objects.
 *             When it may not, a stored value that holds a class reads as null, or as the default of a required field.
 *             Like the default logic, a string that is read has its outer whitespace removed
 *
 * @since 5.0.64
 */
abstract class SerializedDataNormalizer implements
    ModelInputNormalizer,
    DatabaseInputNormalizer,
    DatabaseOutputNormalizer
{
    /**
     * Whether a value read from the database may be unserialized into PHP objects.
     */
    abstract protected static function allowClasses(): bool;


    public static function normalizeModelInput($value, EE_Model_Field_Base $field)
    {
        return $value;
    }


    public static function normalizeDatabaseInput($value, EE_Model_Field_Base $field)
    {
        return SerializedData::serialize($value);
    }


    public static function normalizeDatabaseOutput($value, EE_Model_Field_Base $field)
    {
        if (! static::allowClasses()) {
            $data = SerializedData::maybeUnserialize($value, false);
            if (! self::hasOrIsObject($data)) {
                return $data;
            }
            return ! $field->is_nullable() ? $field->get_default_value() : null;
        }
        if (SerializedData::isSerializedClass($value)) {
            // unserialize once: a stored value in "C:" format becomes an object, text inside it stays text
            return SerializedData::unserialize($value);
        }
        return SerializedData::maybeUnserializeAndAllowClasses($value);
    }


    /**
     * @param mixed $data
     */
    private static function hasOrIsObject($data): bool
    {
        if (is_object($data)) {
            return true;
        }
        if (is_array($data)) {
            foreach ($data as $item) {
                if (self::hasOrIsObject($item)) {
                    return true;
                }
            }
        }
        return false;
    }
}
