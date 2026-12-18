<?php

namespace EventEspresso\core\services\orm\model_field\normalizers;

/**
 * For serialized columns that can hold data from people who are not logged in,
 * like registration form answers and logs of request data.
 * No PHP object is ever created from the stored value, and none of a stored value that holds a class is used:
 * that value reads as null, or as the default of a required field. A read does not change the database row.
 * A save of the loaded model object writes the value that was read over the stored value.
 *
 * @since 5.0.64
 */
class UntrustedSerializedDataNormalizer extends SerializedDataNormalizer
{
    protected static function allowClasses(): bool
    {
        return false;
    }
}
