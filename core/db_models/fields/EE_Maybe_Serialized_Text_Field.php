<?php

class EE_Maybe_Serialized_Text_Field extends EE_Serialized_Text_Field
{
    /**
     * Value could be an array or a string. If it's an array, serialize it. Otherwise, leave it as a string
     *
     * @param array|string $value the value set on the model object field
     * @return string (possibly serialized)
     */
    public function prepare_for_use_in_db($value)
    {
        if ($this->hasDatabaseInputNormalizer()) {
            return $this->normalizeDatabaseInput($value);
        }
        return is_array($value) ? parent::prepare_for_use_in_db($value) : $value;
    }

    /**
     * Formats the array (or string) according to $schema. Right now, just implode with commas
     *
     * @param mixed       $value the model object field value to be displayed
     * @param string|null $schema
     * @return string
     */
    public function prepare_for_pretty_echoing($value, ?string $schema = null)
    {
        return is_array($value) ? parent::prepare_for_pretty_echoing($value, $schema) : $value;
    }
}
