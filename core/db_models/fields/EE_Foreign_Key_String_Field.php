<?php

use EventEspresso\core\services\request\DataType;

class EE_Foreign_Key_String_Field extends EE_Foreign_Key_Field_Base
{
    /**
     * Whether the value should be converted to uppercase on insertion.
     *
     * @var bool
     */
    protected bool $is_uppercase;


    /**
     * @param string          $table_column  name of column for field
     * @param string          $nice_name     should be internationalized with __('blah','event_espresso')
     * @param boolean         $nullable
     * @param int|string      $default_value data type should match field type
     * @param string|string[] $model_name    eg 'Event','Answer','Term', etc.
     *                                       Basically its the model class's name without the "EEM_"
     * @param boolean         $is_uppercase  Whether the value should be converted to uppercase on insertion.
     */
    public function __construct(
        string $table_column,
        string $nice_name,
        bool $nullable,
        $default_value,
        $model_name,
        bool $is_uppercase = true
    ) {
        $this->is_uppercase = $is_uppercase;
        parent::__construct($table_column, $nice_name, $nullable, $default_value, $model_name);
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
        $clean_value = wp_strip_all_tags((string) $value);
        return $this->is_uppercase ? strtoupper($clean_value) : $clean_value;
    }
}
