<?php

use EventEspresso\core\services\converters\SerializedData;
use EventEspresso\core\services\orm\model_field\SchemaType;

/**
 * Serialized text field should basically: accept either an array or serialized text as input.
 * When initially set by client code (ie, not EEM_Base or children), the value should remain an array.
 * However, when inserting into the DB, it should be serialized.
 * Upon retrieval from the DB, it should be unserialized back into an array.
 */
class EE_Serialized_Text_Field extends EE_Text_Field_Base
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
        $this->setSchemaType([SchemaType::OBJECT, SchemaType::STRING]);
    }


    /**
     * Value SHOULD be an array, and we want to now convert it to a serialized string
     *
     * @param array $value the value set on the model object field
     * @return string
     */
    public function prepare_for_use_in_db($value)
    {
        if ($this->hasDatabaseInputNormalizer()) {
            return $this->normalizeDatabaseInput($value);
        }
        return maybe_serialize($value);
    }


    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        $value = SerializedData::maybeUnserialize($value);
        if (is_string($value)) {
            return parent::prepare_for_set($value);
        }
        if (is_array($value)) {
            return array_map([$this, 'prepare_for_set'], $value);
        }
        // so they passed NULL or an INT or something wack
        return $value;
    }


    /**
     * Value provided should definitely be a serialized string. We should unserialize into an array
     *
     * @param string $value a value that was just retrieved from the DB for the model object field
     * @return array
     */
    public function prepare_for_set_from_db($value)
    {
        if ($this->hasDatabaseOutputNormalizer()) {
            return $this->normalizeDatabaseOutput($value);
        }
        return SerializedData::maybeUnserialize($value);
    }


    /**
     * Gets a string representation of the array
     *
     * @param mixed       $value the model object field value to be displayed
     * @param string|null $schema , possible values are ',', others can be added
     * @return string
     */
    public function prepare_for_pretty_echoing($value, ?string $schema = null)
    {
        switch ($schema) {
            case 'print_r':
                $pretty_value = print_r($value, true);
                break;
            case 'as_table':
                $pretty_value = EEH_Template::layout_array_as_table($value);
                break;
            default:
                $pretty_value = implode(", ", $value);
        }
        return $pretty_value;
    }
}
