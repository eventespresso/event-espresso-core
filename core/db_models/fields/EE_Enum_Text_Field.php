<?php

use EventEspresso\core\services\orm\model_field\SchemaType;
use EventEspresso\core\services\request\DataType;

/**
 * Class EE_Enum_Text_Field
 * Description
 *
 * @package               Event Espresso
 * @subpackage            core
 * @author                Mike Nelson
 */
class EE_Enum_Text_Field extends EE_Text_Field_Base
{
    public array $_allowed_enum_values;


    /**
     * @param string  $table_column
     * @param string  $nice_name
     * @param boolean $nullable
     * @param mixed   $default_value
     * @param array   $allowed_enum_values keys are values to be used in the DB, values are how they should be displayed
     */
    public function __construct(
        string $table_column,
        string $nice_name,
        bool $nullable,
        $default_value,
        array $allowed_enum_values
    ) {
        $this->_allowed_enum_values = $allowed_enum_values;
        parent::__construct($table_column, $nice_name, $nullable, $default_value);
        $this->setSchemaType(SchemaType::OBJECT);
        $this->setDataType(DataType::STRING);
    }


    /**
     * Returns the list of allowed enum options, but filterable.
     * This is used internally
     *
     * @return array
     */
    protected function _allowed_enum_values(): array
    {
        return (array) apply_filters(
            'FHEE__EE_Enum_Text_Field___allowed_enum_options',
            $this->_allowed_enum_values,
            $this
        );
    }


    /**
     * When setting, just verify that the value being used matches what we've defined as allowable enum values.
     * If not, throw an error (but if WP_DEBUG is false, just set the value to default).
     *
     * @param string $value a new value that was provided for the model object field
     * @return string
     */
    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        if (
            $value !== null
            && ! array_key_exists($value, $this->_allowed_enum_values())
        ) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                $msg  = sprintf(
                    esc_html__('System is assigning incompatible value "%1$s" to field "%2$s"', 'event_espresso'),
                    $value,
                    $this->_name
                );
                $msg2 = sprintf(
                    esc_html__('Allowed values for "%1$s" are "%2$s". You provided: "%3$s"', 'event_espresso'),
                    $this->_name,
                    implode(', ', array_keys($this->_allowed_enum_values())),
                    $value
                );
                EE_Error::add_error("$msg||$msg2", __FILE__, __FUNCTION__, __LINE__);
            }
            return $this->get_default_value();
        }
        return $value;
    }


    /**
     * Gets the pretty version of the enum's value.
     *
     * @param int|string  $value the model object field value to be displayed
     * @param string|null $schema
     * @return    string
     */
    public function prepare_for_pretty_echoing($value, ?string $schema = null)
    {
        $options = $this->_allowed_enum_values();
        return $options[ $value ] ?? $value;
    }


    /**
     * When retrieving something from the DB, don't enforce the enum's options. If it's in the DB, we just have to live
     * with that. Note also: when we're saving to the DB again, we also don't enforce the enum options. It's ONLY
     * when we're receiving USER input from prepare_for_set() that we enforce the enum options.
     *
     * @param mixed $value a value that was just retrieved from the DB for the model object field
     * @return mixed
     */
    public function prepare_for_set_from_db($value)
    {
        if ($this->hasDatabaseOutputNormalizer()) {
            return $this->normalizeDatabaseOutput($value);
        }
        return $value;
    }


    public function getSchemaProperties(): array
    {
        return [
            'raw'    => [
                'description' => sprintf(
                    esc_html__('%s - the value in the database.', 'event_espresso'),
                    $this->get_nicename()
                ),
                'type'        => SchemaType::STRING,
                'enum'        => array_keys($this->_allowed_enum_values),
            ],
            'pretty' => [
                'description' => sprintf(
                    esc_html__('%s - the value for display.', 'event_espresso'),
                    $this->get_nicename()
                ),
                'type'        => SchemaType::STRING,
                'enum'        => array_values($this->_allowed_enum_values),
                'read_only'   => true,
            ],
        ];
    }
}
