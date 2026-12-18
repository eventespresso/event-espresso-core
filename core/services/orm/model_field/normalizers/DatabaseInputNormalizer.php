<?php

namespace EventEspresso\core\services\orm\model_field\normalizers;

use EE_Model_Field_Base;

/**
 * Normalizes the value of the model field that is saved or used in a query.
 * Replaces the default logic of prepare_for_use_in_db().
 *
 * @since 5.0.64
 */
interface DatabaseInputNormalizer extends FieldNormalizer
{
    /**
     * Returns the value that goes into the query.
     * Must not throw, must not keep state, and must give the same result for the same value and field.
     *
     * @since 5.0.64
     * @param mixed               $value
     * @param EE_Model_Field_Base $field the field that the value belongs to
     * @return mixed the normalized value
     */
    public static function normalizeDatabaseInput($value, EE_Model_Field_Base $field);
}
