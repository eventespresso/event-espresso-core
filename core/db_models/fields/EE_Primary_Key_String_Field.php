<?php

use EventEspresso\core\services\request\DataType;

class EE_Primary_Key_String_Field extends EE_Primary_Key_Field_Base
{
    /**
     * @param string $table_column
     * @param string $nice_name
     */
    public function __construct(string $table_column, string $nice_name)
    {
        parent::__construct($table_column, $nice_name, null);
        $this->setDataType(DataType::STRING);
    }


    /**
     * removes all tags when setting
     *
     * @param EE_Base_Class|string|null $value a new value that was provided for the model object field
     * @return string
     * @throws EE_Error
     * @throws ReflectionException
     * @throws WP_Exception
     */
    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        if ($this->is_model_obj_of_type_pointed_to($value)) {
            $value = $value->ID();
        }
        return wp_strip_all_tags((string) $value);
    }
}
