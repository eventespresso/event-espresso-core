<?php

namespace EventEspresso\core\services\orm\model_field\normalizers;

use EE_Model_Field_Base;

/**
 * Normalizes a value that the model system read from the database.
 * Replaces the default logic of prepare_for_set_from_db().
 *
 * @since 5.0.64
 */
interface DatabaseOutputNormalizer extends FieldNormalizer
{
    /**
     * Returns the value that the field keeps after a read from the database.
     * Must not throw, must not keep state, and must give the same result for the same value and field.
     *
     * @since 5.0.64
     * @param mixed               $value
     * @param EE_Model_Field_Base $field the field that the value belongs to
     * @return mixed the normalized value
     */
    public static function normalizeDatabaseOutput($value, EE_Model_Field_Base $field);
}
