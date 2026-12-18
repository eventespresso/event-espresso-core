<?php

use EventEspresso\core\services\orm\model_field\SchemaType;
use EventEspresso\core\services\request\DataType;

/**
 * Text_Fields is a base class for any fields which are have text value. (Exception: foreign and private key fields.
 * Wish PHP had multiple-inheritance for this...)
 */
abstract class EE_Text_Field_Base extends EE_Model_Field_Base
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
        $this->setSchemaType(SchemaType::STRING);
        $this->setDataType(DataType::STRING);
    }


    /**
     * Gets the value in the format expected when being set.
     * For display on the front-end, usually you would use prepare_for_pretty_echoing() instead.
     *
     * @param mixed $value the value set on the model object field
     * @return mixed|string
     */
    public function prepare_for_get($value)
    {
        if ($this->hasModelOutputNormalizer()) {
            return $this->normalizeModelOutput($value);
        }
        if ($value === null) {
            return $this->is_nullable() ? null : '';
        }
        return $value;
    }


    /**
     * Accepts schema of 'form_input' which formats the string for echoing in form input's value.
     *
     * @param mixed       $value the model object field value to be displayed
     * @param string|null $schema
     * @return string
     */
    public function prepare_for_pretty_echoing($value, ?string $schema = null)
    {
        if ($schema === 'form_input') {
            $value = htmlentities((string) $value, ENT_QUOTES, 'UTF-8');
        }
        return parent::prepare_for_pretty_echoing($value);
    }


    /**
     * Data received from the user should be exactly as they hope to save it in the DB, with the exception that
     * quotes need to have slashes added to it. This method takes care of removing the slashes added by WP
     * in magic-quotes fashion. We used to call html_entity_decode on the value here,
     * because we called htmlentities when in EE_Text_Field_Base::prepare_for_pretty_echoing, but that's not necessary
     * because web browsers always decode HTML entities in element attributes, like a form element's value attribute.
     * So if we do it again here, we'll be removing HTML entities the user intended to have.
     *
     * @param string|null $value
     * @return string
     */
    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        return stripslashes((string) parent::prepare_for_set($value));
    }
}
