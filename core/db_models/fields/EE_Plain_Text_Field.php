<?php

class EE_Plain_Text_Field extends EE_Text_Field_Base
{
    /**
     * removes all tags when setting
     *
     * @param string|null $value a new value that was provided for the model object field
     * @return string
     * @throws WP_Exception
     */
    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        return wp_strip_all_tags((string) parent::prepare_for_set($value));
    }
}
