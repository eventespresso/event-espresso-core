<?php

namespace EventEspresso\core\services\orm\model_field\normalizers;

use EE_Maybe_Serialized_Simple_HTML_Field;
use EE_Model_Field_Base;
use EEH_HTML;

/**
 * Removes all HTML tags except the simple ones, from input and from values read from the database.
 *
 * @since 5.0.64
 */
class SimpleHtmlNormalizer extends StringNormalizer implements ModelInputNormalizer, DatabaseOutputNormalizer
{
    public static function normalizeModelInput($value, EE_Model_Field_Base $field)
    {
        return self::removeTags($value, $field);
    }


    public static function normalizeDatabaseOutput($value, EE_Model_Field_Base $field)
    {
        return self::removeTags($value, $field);
    }


    /**
     * @param mixed               $value
     * @param EE_Model_Field_Base $field
     * @return mixed
     */
    private static function removeTags($value, EE_Model_Field_Base $field)
    {
        // keeps FHEE__EE_Maybe_Serialized_Simple_HTML_Field___get_allowed_tags working for that field type
        $allowed_tags = $field instanceof EE_Maybe_Serialized_Simple_HTML_Field
            ? $field->_get_allowed_tags()
            : EEH_HTML::get_simple_tags();
        return self::mapStrings(
            $value,
            static fn(string $text): string => wp_kses($text, $allowed_tags)
        );
    }
}
