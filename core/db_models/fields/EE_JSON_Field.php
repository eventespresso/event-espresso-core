<?php

use EventEspresso\core\services\json\JsonDataHandler;
use EventEspresso\core\services\orm\model_field\SchemaType;
use EventEspresso\core\services\request\DataType;

class EE_JSON_Field extends EE_Model_Field_Base
{
    private JsonDataHandler $json_data_handler;


    /**
     * @param string $table_column
     * @param string $nice_name
     * @param bool   $nullable
     * @param null   $default_value
     */
    public function __construct(
        string $table_column,
        string $nice_name,
        bool $nullable,
        $default_value = null
    ) {
        $this->json_data_handler = new JsonDataHandler();
        $this->json_data_handler->configure(
            JsonDataHandler::DATA_TYPE_OBJECT
        );
        parent::__construct($table_column, $nice_name, $nullable, $default_value);
        $this->setSchemaType(SchemaType::STRING);
        $this->setDataType(DataType::STRING);
    }


    /**
     * When creating a brand-new model object, or setting a particular value for one of its fields, this function
     * is called before setting it on the model object. We may want to strip slashes, unserialize the value, etc.
     * By default, we do nothing.
     *
     * If the model field is going to perform any validation on the input, this is where it should be done
     * (once the value is on the model object, it may be used in other ways besides putting it into the DB
     * so it's best to validate it right away).
     *
     * @param mixed $value a new value that was provided for the model object field
     * @return string
     */
    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        return $this->json_data_handler->encodeData($value);
    }


    /**
     * When inserting or updating a field on a model object, run this function on each
     * value to prepare it for insertion into the db. Generally this converts
     * the validated input on the model object into the format used in the DB.
     *
     * @param mixed $value the value set on the model object field
     * @return string
     */
    public function prepare_for_use_in_db($value)
    {
        if ($this->hasDatabaseInputNormalizer()) {
            return $this->normalizeDatabaseInput($value);
        }
        return $this->json_data_handler->encodeData($value);
    }
}
