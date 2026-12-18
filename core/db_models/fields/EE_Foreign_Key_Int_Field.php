<?php

use EventEspresso\core\services\orm\model_field\SchemaType;
use EventEspresso\core\services\request\DataType;

class EE_Foreign_Key_Int_Field extends EE_Foreign_Key_Field_Base
{
    /**
     * @param string          $table_column  name fo column for field
     * @param string          $nice_name     should eb internationalized with esc_html__('blah','event_espresso')
     * @param boolean         $nullable
     * @param mixed           $default_value if this is an integer field, it should be an int.
     *                               if it's a string field, it should be a string
     * @param string|string[] $model_name    eg 'Event','Answer','Term', etc. Basically its the model class's name without the
     *                               "EEM_"
     */
    public function __construct(string $table_column, string $nice_name, bool $nullable, $default_value, $model_name)
    {
        parent::__construct($table_column, $nice_name, $nullable, $default_value, $model_name);
        $this->setSchemaType(SchemaType::INTEGER);
        $this->setDataType(DataType::INTEGER);
    }


    /**
     * @param EE_Base_Class|int|null $value a new value that was provided for the model object field
     * @return int
     * @throws EE_Error
     * @throws ReflectionException
     */
    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        if ($this->is_model_obj_of_type_pointed_to($value)) {
            $value = $value->ID();
        }
        return absint($value);
    }

    public function prepare_for_set_from_db($value)
    {
        if ($this->hasDatabaseOutputNormalizer()) {
            return $this->normalizeDatabaseOutput($value);
        }
        return intval($value);
    }
}
