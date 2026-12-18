<?php

use EventEspresso\core\services\orm\model_field\SchemaType;
use EventEspresso\core\services\request\DataType;

class EE_Primary_Key_Int_Field extends EE_Primary_Key_Field_Base
{
    /**
     * @param string $table_column
     * @param string $nice_name
     */
    public function __construct(string $table_column, string $nice_name)
    {
        parent::__construct($table_column, $nice_name, 0);
        $this->setSchemaType(SchemaType::INTEGER);
        $this->setDataType(DataType::INTEGER);
    }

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

    public function is_auto_increment(): bool
    {
        return true;
    }
}
