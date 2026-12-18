<?php

use EventEspresso\core\services\orm\model_field\SchemaType;
use EventEspresso\core\services\request\DataType;

class EE_Boolean_Field extends EE_Model_Field_Base
{
    /**
     * @param string     $table_column
     * @param string     $nice_name
     * @param bool       $nullable
     * @param mixed|null $default_value
     */
    public function __construct(string $table_column, string $nice_name, bool $nullable, $default_value = null)
    {
        parent::__construct($table_column, $nice_name, $nullable, $default_value);
        $this->setSchemaType(SchemaType::BOOLEAN);
        $this->setDataType(DataType::BOOLEAN);
    }


    /**
     * Double-checks the value being returned is a boolean.
     *
     * @param mixed $value the value set on the model object field
     * @return boolean
     * @since 4.9.74.p
     */
    public function prepare_for_get($value)
    {
        if ($this->hasModelOutputNormalizer()) {
            return $this->normalizeModelOutput($value);
        }
        return (bool) parent::prepare_for_get($value);
    }


    /**
     * @param $value a new value that was provided for the model object field
     * @return boolean
     * @since 4.9.74.p
     */
    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }


    /**
     * Make sure we're returning booleans
     *
     * @param string $value a value that was just retrieved from the DB for the model object field
     * @return boolean
     */
    public function prepare_for_set_from_db($value)
    {
        if ($this->hasDatabaseOutputNormalizer()) {
            return $this->normalizeDatabaseOutput($value);
        }
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }


    /**
     * Gets a nice Yes/No value for this field
     *
     * @param boolean $value the model object field value to be displayed
     * @return string Yes or No
     */
    public function prepare_for_pretty_echoing($value)
    {
        return apply_filters(
            'FHEE__EE_Boolean_Field__prepare_for_pretty_echoing__return',
            $value ? esc_html__('Yes', 'event_espresso') : esc_html__('No', 'event_espresso'),
            $value
        );
    }
}
