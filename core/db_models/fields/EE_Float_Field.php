<?php

use EventEspresso\core\services\orm\model_field\SchemaType;
use EventEspresso\core\services\request\DataType;

/**
 * Text_Fields is a base class for any fields which are have float value. (Exception: foreign and private key fields.
 * Wish PHP had multiple-inheritance for this...)
 */
class EE_Float_Field extends EE_Model_Field_Base
{
    protected EE_Currency_Config $currency;


    /**
     * @param string $table_column
     * @param string $nice_name
     * @param bool   $nullable
     * @param null   $default_value
     * @throws EE_Error
     * @throws ReflectionException
     */
    public function __construct(string $table_column, string $nice_name, bool $nullable, $default_value = null)
    {
        $this->currency = EE_Config::instance()->currency instanceof EE_Currency_Config
            ? EE_Config::instance()->currency
            : new EE_Currency_Config();
        parent::__construct($table_column, $nice_name, $nullable, $default_value);
        $this->setSchemaType(SchemaType::NUMBER);
        $this->setDataType(DataType::FLOAT);
    }


    /**
     * If provided a string, strips out number-related formatting, like commas, periods, spaces, other junk, etc.
     * However, treats commas and periods as thousand-separators ro decimal marks, as indicate by the config's currency.
     * So if you want to pass in a string that NEEDS to interpret periods as decimal marks, typecast as float first.
     * Returns a float
     *
     * @param float|string $value a new value that was provided for the model object field
     * @return float
     */
    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        if (! is_string($value)) {
            return (float) $value;
        }
        // scientific notation can just be cast as a float
        if (strpos($value, 'e') || strpos($value, 'E')) {
            return (float) $value;
        }
        // remove whitespaces and thousands separators
        $value = str_replace(
            [" ", $this->currency->thsnds],
            "",
            $value
        );
        // normalize it so periods are decimal marks (we don't care where you're from: we're talking PHP now)
        $value = str_replace(
            $this->currency->dec_mrk,
            ".",
            $value
        );
        // double-check there's absolutely nothing left on this string besides numbers
        $value = preg_replace(
            "/[^0-9,.]/",
            "",
            $value
        );
        return (float) $value;
    }


    /**
     * Returns the number formatted according to local custom (set by the country of the blog).
     *
     * @param float $value the model object field value to be displayed
     * @return string
     */
    public function prepare_for_pretty_echoing($value, ?string $schema = null)
    {
        return number_format(
            $value,
            $this->currency->dec_plc,
            $this->currency->dec_mrk,
            $this->currency->thsnds
        );
    }


    public function prepare_for_set_from_db($value)
    {
        if ($this->hasDatabaseOutputNormalizer()) {
            return $this->normalizeDatabaseOutput($value);
        }
        return (float) $value;
    }
}
