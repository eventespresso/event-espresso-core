<?php

namespace EventEspresso\core\services\orm\model_field\normalizers;

use EE_Model_Field_Base;

/**
 * Normalizes the value of the model field that client code reads. Replaces the default logic of prepare_for_get().
 *
 * @since 5.0.64
 */
interface ModelOutputNormalizer extends FieldNormalizer
{
    /**
     * Returns the value that client code gets when it reads the field.
     * Must not throw, must not keep state, and must give the same result for the same value and field.
     *
     * @since 5.0.64
     * @param mixed               $value
     * @param EE_Model_Field_Base $field the field that the value belongs to
     * @return mixed the normalized value
     */
    public static function normalizeModelOutput($value, EE_Model_Field_Base $field);
}
