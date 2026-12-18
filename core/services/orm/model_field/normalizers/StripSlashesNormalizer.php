<?php

namespace EventEspresso\core\services\orm\model_field\normalizers;

use EE_Model_Field_Base;

/**
 * Removes the slashes that WordPress adds to request data, the same as the text fields do by default.
 *
 * @since 5.0.64
 */
class StripSlashesNormalizer extends StringNormalizer implements ModelInputNormalizer
{
    public static function normalizeModelInput($value, EE_Model_Field_Base $field)
    {
        return self::mapStrings($value, 'stripslashes');
    }
}
