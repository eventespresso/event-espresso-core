<?php

use EventEspresso\core\services\orm\model_field\SchemaType;
use EventEspresso\core\services\request\DataType;

/**
 * Text_Fields is a base class for any fields which are have integer value. (Exception: foreign and private key fields.
 * Wish PHP had multiple-inheritance for this...)
 */
class EE_Integer_Field extends EE_Model_Field_Base
{
    /**
     * @param string $table_column
     * @param string $nice_name
     * @param bool   $nullable
     * @param null   $default_value
     */
    public function __construct(string $table_column, string $nice_name, bool $nullable, $default_value = null)
    {
        parent::__construct($table_column, $nice_name, $nullable, $default_value);
        $this->setSchemaType(SchemaType::INTEGER);
        $this->setDataType(DataType::INTEGER);
    }


    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        return intval($value);
    }

    public function prepare_for_set_from_db($value)
    {
        if ($this->hasDatabaseOutputNormalizer()) {
            return $this->normalizeDatabaseOutput($value);
        }
        return intval($value);
    }
}
