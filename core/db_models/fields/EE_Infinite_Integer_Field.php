<?php

use EventEspresso\core\services\orm\model_field\SchemaType;
use EventEspresso\core\services\request\DataType;

/**
 * For storing integers which can assume the value of INFINITY. They're stored in the DB as -1,
 * but in the code they're delivered as EE_INF (the constant representing Infinity).
 * Note: this field isn't a good choice if it can acquire the value of -1 through means
 * other than explicitly setting it to EE_INF.
 * Makes use of constant EE_INF_IN_DB set in espresso.php, and EE_INF, which is a PHP constant defined in the ether
 */
class EE_Infinite_Integer_Field extends EE_Model_Field_Base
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
        $this->setSchemaType([SchemaType::INTEGER, SchemaType::NULL]);
        $this->setDataType(DataType::INTEGER);
    }


    public function prepare_for_use_in_db($value)
    {
        if ($this->hasDatabaseInputNormalizer()) {
            return $this->normalizeDatabaseInput($value);
        }
        if ($value === EE_INF) {
            return EE_INF_IN_DB;
        }
        return (int) $value;
    }


    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        if (
            $value === EE_INF_IN_DB ||
            $value === EE_INF ||
            $value === "EE_INF" ||
            $value === ""
        ) {
            return EE_INF;
        }
        return (int) $value;
    }


    public function prepare_for_set_from_db($value)
    {
        if ($this->hasDatabaseOutputNormalizer()) {
            return $this->normalizeDatabaseOutput($value);
        }
        $intval = (int) $value;
        if ($intval == EE_INF_IN_DB) {
            return EE_INF;
        }
        return $intval;
    }


    /**
     * For outputting this field's value. If you want to output it into an input or something,
     * use $schema=='input', as it will replace EE_INF with ''. If you want a readable version, use $schema=='text'
     * as it will replace EE_INF with i18n Infinite
     *
     * @param mixed       $value the model object field value to be displayed
     * @param string|null $schema input, symbol, text; or any string you want to show if the value equals EE_INF
     * @return string
     */
    public function prepare_for_pretty_echoing($value, ?string $schema = null)
    {
        if ($value === EE_INF) {
            switch ($schema) {
                case 'input':
                case 'form_input':
                    return '';
                case 'symbol':
                    return "&infin;";
                case 'text':
                case null:
                    return esc_html__("Unlimited", "event_espresso");
                default:
                    return $schema;
            }
        }
        return $value;
    }
}
