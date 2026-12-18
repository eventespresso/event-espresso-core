<?php

class EE_Slug_Field extends EE_Text_Field_Base
{
    /**
     * ensures string is usable in URLs
     *
     * @param string|null $value a new value that was provided for the model object field
     * @return string
     */
    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        // reminder: function prepares for use in URLs, not making human-readable.
        return sanitize_title((string) $value);
    }
}
