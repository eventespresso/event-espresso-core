<?php

/**
 * EE_Maybe_Serialized_Simple_HTML_Field
 *
 * @package               Event Espresso
 * @subpackage            includes/models/
 * @author                Michael Nelson
 *                        Model field for representing a column that CAN contain serialized text, or a regular string.
 *                        But either way, the string or the array's values can ONLY contain simple HTML tags.
 *                        If you want to allow Full HTML in the value, use EE_Maybe_Serialized_Text_Field
 */
class EE_Maybe_Serialized_Simple_HTML_Field extends EE_Maybe_Serialized_Text_Field
{
    /**
     * removes all non-basic tags when setting
     *
     * @param string $value a new value that was provided for the model object field
     * @return string
     */
    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        return parent::prepare_for_set($this->_remove_tags($value));
    }

    /**
     * Remove any non-"simple" HTML tags. @see EE_Simple_HTML_Field
     *
     * @param array|string $value
     * @return array|string
     */
    protected function _remove_tags($value)
    {
        if (is_array($value)) {
            foreach ($value as $key => $v) {
                $value[ $key ] = $this->_remove_tags($v);
            }
        } elseif (is_string($value)) {
            $value = wp_kses("$value", $this->_get_allowed_tags());
        }
        return $value;
    }

    /**
     * In case unsafe data somehow got inserted into the database, we want to remove tags again
     *
     * @param array|string $value a value that was just retrieved from the DB for the model object field
     * @return array|string
     */
    public function prepare_for_set_from_db($value)
    {
        if ($this->hasDatabaseOutputNormalizer()) {
            return $this->normalizeDatabaseOutput($value);
        }
        return $this->_remove_tags(parent::prepare_for_set_from_db($value));
    }


    /**
     * Determines what tags to allow in this model field
     *
     * @global array $allowedtags
     * @return array
     */
    public function _get_allowed_tags(): array
    {
        return apply_filters(
            'FHEE__EE_Maybe_Serialized_Simple_HTML_Field___get_allowed_tags',
            EEH_HTML::get_simple_tags(),
            $this
        );
    }
}
