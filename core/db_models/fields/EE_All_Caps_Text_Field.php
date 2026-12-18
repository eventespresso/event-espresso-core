<?php

/**
 * Text_Fields is a base class for any fields which are have text value. (Exception: foreign and private key fields.
 * Wish PHP had multiple-inheritance for this...)
 */
class EE_All_Caps_Text_Field extends EE_Text_Field_Base
{
    /**
     * makes it all upper case, and key-like
     *
     * @param string $value a new value that was provided for the model object field
     * @return string
     */
    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        return strtoupper(sanitize_key($value));
    }
}
