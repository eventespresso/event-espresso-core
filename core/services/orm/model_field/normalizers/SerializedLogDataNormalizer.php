<?php

namespace EventEspresso\core\services\orm\model_field\normalizers;

use EE_Model_Field_Base;
use EventEspresso\core\services\converters\SerializedData;

/**
 * For serialized columns that hold log data, where our own code can store an object next to request data.
 * No PHP object is ever created from the stored value: a stored object reads back as __PHP_Incomplete_Class,
 * and the rest of the value stays readable.
 *
 * @since 5.0.64
 */
class SerializedLogDataNormalizer extends UntrustedSerializedDataNormalizer
{
    public static function normalizeDatabaseOutput($value, EE_Model_Field_Base $field)
    {
        return SerializedData::maybeUnserialize($value, false);
    }
}
