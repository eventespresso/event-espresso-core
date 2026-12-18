<?php

use EventEspresso\core\domain\entities\DbSafeDateTime;
use EventEspresso\core\domain\values\DateFormat;
use EventEspresso\core\domain\values\TimeFormat;
use EventEspresso\core\exceptions\InvalidDataTypeException;
use EventEspresso\core\exceptions\InvalidInterfaceException;
use EventEspresso\core\services\orm\model_field\SchemaFormat;
use EventEspresso\core\services\orm\model_field\SchemaType;
use EventEspresso\core\services\request\DataType;

/**
 * EE_Datetime_Field
 * Text_Fields is a base class for any fields which are have integer value. (Exception: foreign and private key fields.
 * Wish PHP had multiple-inheritance for this...)
 *
 * @package               Event Espresso
 * @subpackage            /core/db_models/fields/EE_Datetime_Field.php
 * @author                Darren Ethier
 */
class EE_Datetime_Field extends EE_Model_Field_Base
{
    /**
     * The pattern we're looking for is if only the characters 0-9 are found and there are only
     * 10 or more numbers (because 9 numbers even with all 9's would be sometime in 2001 )
     *
     * @type string unix_timestamp_regex
     */
    const unix_timestamp_regex = '/[0-9]{10,}/';

    /**
     * @type string mysql_timestamp_format
     */
    const mysql_timestamp_format = 'Y-m-d H:i:s';

    /**
     * @type string mysql_date_format
     */
    const mysql_date_format = 'Y-m-d';

    /**
     * @type string mysql_time_format
     */
    const mysql_time_format = 'H:i:s';

    /**
     * Const for using in the default value. If the field's default is set to this,
     * then we will return the time of calling `get_default_value()`, not
     * just the current time at construction
     */
    const now = 'now';

    /**
     * The following properties hold the default formats for date and time.
     * Defaults are set via the constructor and can be overridden on class instantiation.
     * However they can also be overridden later by the set_format() method
     * (and corresponding set_date_format, set_time_format methods);
     */

    protected string $_date_format        = '';

    protected string $_time_format        = '';

    protected string $_pretty_date_format = '';

    protected string $_pretty_time_format = '';

    protected ?DateTimeZone $_DateTimeZone       = null;

    protected ?DateTimeZone $_UTC_DateTimeZone   = null;

    protected ?DateTimeZone $_blog_DateTimeZone  = null;


    /**
     * This property holds how we want the output returned when getting a datetime string.
     * It is set for the set_date_time_output() method. By default, this is empty.
     * When empty, we are assuming that we want both date and time returned via getters.
     *
     * @var mixed (null|string)
     */
    protected $_date_time_output;


    /**
     * timezone string
     * This gets set by the constructor and can be changed by the "set_timezone()" method so that we know what timezone
     * incoming strings|timestamps are in.  This can also be used before a get to set what timezone you want strings
     * coming out of the object to be in.  Default timezone is the current WP timezone option setting
     */
    protected ?string $_timezone_string = null;


    /**
     * This holds whatever UTC offset for the blog (we automatically convert timezone strings into their related
     * offsets for comparison purposes).
     *
     * @var int
     */
    protected int $_blog_offset = 0;


    /**
     * @param string      $table_column
     * @param string      $nice_name
     * @param bool        $nullable
     * @param string|null $default_value
     * @param string|null $timezone_string
     * @param string|null $date_format
     * @param string|null $time_format
     * @param string|null $pretty_date_format
     * @param string|null $pretty_time_format
     * @throws InvalidArgumentException
     * @throws Exception
     */
    public function __construct(
        string $table_column,
        string $nice_name,
        bool $nullable,
        ?string $default_value,
        ?string $timezone_string = '',
        ?string $date_format = '',
        ?string $time_format = '',
        ?string $pretty_date_format = '',
        ?string $pretty_time_format = ''
    ) {
        $this->set_date_format($date_format);
        $this->set_time_format($time_format);
        $this->set_date_format($pretty_date_format, true);
        $this->set_time_format($pretty_time_format, true);

        parent::__construct($table_column, $nice_name, $nullable, $default_value);
        $this->set_timezone($timezone_string);
        $this->setSchemaType(SchemaType::STRING);
        $this->setSchemaFormat(SchemaFormat::DATETIME);
        $this->setDataType(DataType::STRING); // best to url encode the date using DateTime::ATOM
    }


    /**
     * @return DateTimeZone
     * @throws Exception
     */
    public function get_UTC_DateTimeZone(): DateTimeZone
    {
        return $this->_UTC_DateTimeZone instanceof DateTimeZone
            ? $this->_UTC_DateTimeZone
            : $this->_create_timezone_object_from_timezone_string('UTC');
    }


    /**
     * @return DateTimeZone
     * @throws Exception
     */
    public function get_blog_DateTimeZone(): DateTimeZone
    {
        return $this->_blog_DateTimeZone instanceof DateTimeZone
            ? $this->_blog_DateTimeZone
            : $this->_create_timezone_object_from_timezone_string();
    }


    /**
     * this prepares any incoming date data and make sure it's converted to a UTC unix timestamp
     *
     * @param string|int|null $value a new value that was provided for the model object field
     *                               could be a string formatted date time or int unix timestamp
     * @return DateTime
     * @throws Exception
     */
    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        return $this->_get_date_object($value);
    }


    /**
     * This returns the format string to be used by getters depending on what the $_date_time_output property is set at.
     * getters need to know whether we're just returning the date or the time or both.  By default we return both.
     *
     * @param bool $pretty If we're returning the pretty formats or standard format string.
     * @return string    The final assembled format string.
     */
    protected function _get_date_time_output(bool $pretty = false): string
    {
        switch ($this->_date_time_output) {
            case 'time':
                return $pretty
                    ? $this->_pretty_time_format
                    : $this->_time_format;

            case 'date':
                return $pretty
                    ? $this->_pretty_date_format
                    : $this->_date_format;

            default:
                return $pretty
                    ? trim($this->_pretty_date_format . ' ' . $this->_pretty_time_format)
                    : trim($this->_date_format . ' ' . $this->_time_format);
        }
    }


    /**
     * This just sets the $_date_time_output property so we can flag how date and times are formatted before being
     * returned (using the format properties)
     *
     * @param string|null $what acceptable values are 'time' or 'date'.
     *                          Any other value will be set but will always result
     *                          in both 'date' and 'time' being returned.
     * @return void
     */
    public function set_date_time_output(?string $what = null)
    {
        $this->_date_time_output = $what;
    }


    /**
     * See $_timezone property for description of what the timezone property is for.  This SETS the timezone internally
     * for being able to reference what timezone we are running conversions on when converting TO the internal timezone
     * (UTC Unix Timestamp) for the object OR when converting FROM the internal timezone (UTC Unix Timestamp).
     * We also set some other properties in this method.
     *
     * @param string|null $timezone_string A valid timezone string as described by @link
     *                                     http://www.php.net/manual/en/timezones.php
     * @return void
     * @throws InvalidArgumentException
     * @throws InvalidDataTypeException
     * @throws InvalidInterfaceException
     * @throws Exception
     */
    public function set_timezone(?string $timezone_string = '')
    {
        if (empty($timezone_string) && $this->_timezone_string) {
            // leave the timezone AS-IS if we already have one and
            // the function arg didn't provide one
            return;
        }
        $timezone_string        = EEH_DTT_Helper::get_valid_timezone_string($timezone_string);
        $this->_timezone_string = ! empty($timezone_string)
            ? $timezone_string
            : 'UTC';
        $this->_DateTimeZone    = $this->_create_timezone_object_from_timezone_string($this->_timezone_string);
    }


    /**
     * _create_timezone_object_from_timezone_name
     *
     * @access protected
     * @param string|null $timezone_string
     * @return DateTimeZone
     * @throws InvalidArgumentException
     * @throws InvalidDataTypeException
     * @throws InvalidInterfaceException
     * @throws Exception
     */
    protected function _create_timezone_object_from_timezone_string(?string $timezone_string = ''): DateTimeZone
    {
        return new DateTimeZone(EEH_DTT_Helper::get_valid_timezone_string($timezone_string));
    }


    /**
     * This just returns whatever is set for the current timezone.
     *
     * @access public
     * @return string timezone string
     */
    public function get_timezone(): string
    {
        return (string) $this->_timezone_string;
    }


    /**
     * set the $_date_format property
     *
     * @access public
     * @param string $format a new date format (corresponding to formats accepted by PHP date() function)
     * @param bool   $pretty Whether to set pretty format or not.
     * @return void
     */
    public function set_date_format(string $format, bool $pretty = false)
    {
        if ($pretty) {
            $this->_pretty_date_format = new DateFormat($format);
        } else {
            $this->_date_format = new DateFormat($format);
        }
    }


    /**
     * return the $_date_format property value.
     *
     * @param bool $pretty Whether to get pretty format or not.
     * @return string
     */
    public function get_date_format(bool $pretty = false): string
    {
        return $pretty
            ? $this->_pretty_date_format
            : $this->_date_format;
    }


    /**
     * set the $_time_format property
     *
     * @access public
     * @param string $format a new time format (corresponding to formats accepted by PHP date() function)
     * @param bool   $pretty Whether to set pretty format or not.
     * @return void
     */
    public function set_time_format(string $format, bool $pretty = false)
    {
        if ($pretty) {
            $this->_pretty_time_format = new TimeFormat($format);
        } else {
            $this->_time_format = new TimeFormat($format);
        }
    }


    /**
     * return the $_time_format property value.
     *
     * @param bool $pretty Whether to get pretty format or not.
     * @return string
     */
    public function get_time_format(bool $pretty = false): string
    {
        return $pretty
            ? $this->_pretty_time_format
            : $this->_time_format;
    }


    /**
     * set the $_pretty_date_format property
     *
     * @access public
     * @param string|null $format a new pretty date format (corresponding to formats accepted by PHP date() function)
     * @return void
     */
    public function set_pretty_date_format(?string $format)
    {
        $this->set_date_format($format, true);
    }


    /**
     * set the $_pretty_time_format property
     *
     * @access public
     * @param string|null $format a new pretty time format (corresponding to formats accepted by PHP date() function)
     * @return void
     */
    public function set_pretty_time_format(?string $format)
    {
        $this->set_time_format($format, true);
    }


    /**
     * Only sets the time portion of the datetime.
     *
     * @param string|DateTime $time_to_set_string like 8am OR a DateTime object.
     * @param DateTime        $current            current DateTime object for the datetime field
     * @return DateTime
     */
    public function prepare_for_set_with_new_time($time_to_set_string, DateTime $current): DateTime
    {
        // if $time_to_set_string is datetime object, then let's use it to set the parse array.
        // Otherwise parse the string.
        if ($time_to_set_string instanceof DateTime) {
            $parsed = [
                'hour'   => $time_to_set_string->format('H'),
                'minute' => $time_to_set_string->format('i'),
                'second' => $time_to_set_string->format('s'),
            ];
        } else {
            // parse incoming string
            $parsed = date_parse_from_format($this->_time_format, $time_to_set_string);
        }
        EEH_DTT_Helper::setTimezone($current, $this->_DateTimeZone);
        return $current->setTime($parsed['hour'], $parsed['minute'], $parsed['second']);
    }


    /**
     * Only sets the date portion of the datetime.
     *
     * @param string|DateTime $date_to_set_string like "Friday, January 8th" or a DateTime object.
     * @param DateTime        $current            current DateTime object for the datetime field
     * @return DateTime
     */
    public function prepare_for_set_with_new_date($date_to_set_string, DateTime $current): DateTime
    {
        // if $time_to_set_string is datetime object, then let's use it to set the parse array.
        // Otherwise parse the string.
        if ($date_to_set_string instanceof DateTime) {
            $parsed = [
                'year'  => $date_to_set_string->format('Y'),
                'month' => $date_to_set_string->format('m'),
                'day'   => $date_to_set_string->format('d'),
            ];
        } else {
            // parse incoming string
            $parsed = date_parse_from_format($this->_date_format, $date_to_set_string);
        }
        EEH_DTT_Helper::setTimezone($current, $this->_DateTimeZone);
        return $current->setDate($parsed['year'], $parsed['month'], $parsed['day']);
    }


    /**
     * This prepares the EE_DateTime value to be saved to the db as mysql timestamp (UTC +0 timezone).
     * When the datetime gets to this stage it should ALREADY be in UTC time
     *
     * @param int|string|DateTime|null $DateTime
     * @return string formatted date time for given timezone
     * @throws EE_Error
     */
    public function prepare_for_get($DateTime): string
    {
        if ($this->hasModelOutputNormalizer()) {
            return $this->normalizeModelOutput($DateTime);
        }
        return $this->_prepare_for_display($DateTime);
    }


    /**
     * This differs from prepare_for_get in that it considers whether the internal $_timezone differs
     * from the set wp timezone.  If so, then it returns the datetime string formatted via
     * _pretty_date_format, and _pretty_time_format.  However, it also appends a timezone
     * abbreviation to the date_string.
     *
     * @param mixed       $DateTime the model object field value to be displayed
     * @param string|null $schema
     * @return string
     * @throws EE_Error
     */
    public function prepare_for_pretty_echoing($DateTime, ?string $schema = null): string
    {
        $schema = $schema ?: true;
        return $this->_prepare_for_display($DateTime, $schema);
    }


    /**
     * This prepares the EE_DateTime value to be saved to the db as mysql timestamp (UTC +0
     * timezone).
     *
     * @param int|string|DateTime|null $DateTime
     * @param bool|string   $schema
     * @return string
     * @throws EE_Error
     * @throws Exception
     */
    protected function _prepare_for_display($DateTime, $schema = false): string
    {
        if (! $DateTime instanceof DateTime) {
            if ($this->_nullable) {
                return '';
            }
            if (WP_DEBUG) {
                throw new EE_Error(
                    sprintf(
                        esc_html__(
                            'EE_Datetime_Field::_prepare_for_display requires a DateTime class to be the value for the $DateTime argument because the %s field is not nullable.',
                            'event_espresso'
                        ),
                        esc_html($this->get_nicename())
                    )
                );
            }
            $DateTime = new DbSafeDateTime(EE_Datetime_Field::now);
            EE_Error::add_error(
                sprintf(
                    esc_html__(
                        'EE_Datetime_Field::_prepare_for_display requires a DateTime class to be the value for the $DateTime argument because the %s field is not nullable.  When WP_DEBUG is false, the value is set to "now" instead of throwing an exception.',
                        'event_espresso'
                    ),
                    esc_html($this->get_nicename())
                ),
                __FILE__,
                __FUNCTION__,
                __LINE__
            );
        }
        $format_string = $this->_get_date_time_output($schema);
        EEH_DTT_Helper::setTimezone($DateTime, $this->_DateTimeZone);
        if ($schema) {
            $timezone_string = '';
            if ($this->_display_timezone()) {
                // must be explicit because schema could equal true.
                if ($schema === 'no_html') {
                    $timezone_string = ' (' . $DateTime->format('T') . ')';
                } else {
                    $timezone_string = ' <span class="ee_dtt_timezone_string">(' . $DateTime->format('T') . ')</span>';
                }
            }

            return $DateTime->format($format_string) . $timezone_string;
        }
        return $DateTime->format($format_string);
    }


    /**
     * This prepares the EE_DateTime value to be saved to the db as mysql timestamp (UTC +0
     * timezone).
     *
     * @param mixed $datetime_value u
     * @return string mysql timestamp in UTC
     * @throws EE_Error
     * @throws Exception
     */
    public function prepare_for_use_in_db($datetime_value): ?string
    {
        if ($this->hasDatabaseInputNormalizer()) {
            return $this->normalizeDatabaseInput($datetime_value);
        }
        // we allow an empty value or DateTime object, but nothing else.
        if (! empty($datetime_value) && ! $datetime_value instanceof DateTime) {
            $datetime_value = $this->_get_date_object($datetime_value);
            if (! $datetime_value instanceof DateTime) {
                throw new EE_Error(
                    sprintf(
                        esc_html__(
                            'The incoming value being prepared for setting in the database for the %1$s field must either be empty or a php DateTime object, instead of: %2$s %3$s',
                            'event_espresso'
                        ),
                        $this->get_name(),
                        '<br />',
                        print_r($datetime_value, true)
                    )
                );
            }
        }

        if ($datetime_value instanceof DateTime) {
            if (! $datetime_value instanceof DbSafeDateTime) {
                $datetime_value = DbSafeDateTime::createFromDateTime($datetime_value);
            }
            EEH_DTT_Helper::setTimezone($datetime_value, $this->get_UTC_DateTimeZone());
            return $datetime_value->format(
                EE_Datetime_Field::mysql_timestamp_format
            );
        }

        // if $datetime_value is empty, and ! $this->_nullable, use current_time() but set the GMT flag to true
        return ! $this->_nullable
            ? current_time('mysql', true)
            : null;
    }


    /**
     * This prepares the datetime for internal usage as a PHP DateTime object OR null (if nullable is
     * allowed)
     *
     * @param string $datetime_string mysql timestamp in UTC that was just retrieved from the DB for the model object field
     * @return  bool|DbSafeDateTime|null
     * @throws EE_Error
     * @throws Exception
     */
    public function prepare_for_set_from_db($datetime_string)
    {
        if ($this->hasDatabaseOutputNormalizer()) {
            return $this->normalizeDatabaseOutput($datetime_string);
        }
        // if $datetime_value is empty, and ! $this->_nullable, just use time()
        if (empty($datetime_string) && $this->_nullable) {
            return null;
        }
        // datetime strings from the db should ALWAYS be in UTC+0, so use UTC_DateTimeZone when creating
        $DateTime = empty($datetime_string)
            ? new DbSafeDateTime(EE_Datetime_Field::now, $this->get_UTC_DateTimeZone())
            : DbSafeDateTime::createFromFormat(
                EE_Datetime_Field::mysql_timestamp_format,
                $datetime_string,
                $this->get_UTC_DateTimeZone()
            );

        if (! $DateTime instanceof DbSafeDateTime) {
            // if still no datetime object, then let's just use now
            $DateTime = new DbSafeDateTime(EE_Datetime_Field::now, $this->get_UTC_DateTimeZone());
        }
        // THEN apply the field's set DateTimeZone
        EEH_DTT_Helper::setTimezone($DateTime, $this->_DateTimeZone);
        return $DateTime;
    }


    /**
     * All this method does is determine if we're going to display the timezone string or not on any output.
     * To determine this we check if the set timezone offset is different than the blog's set timezone offset.
     * If so, then true.
     *
     * @return bool true for yes false for no
     * @throws Exception
     */
    protected function _display_timezone(): bool
    {
        // first let's do a comparison of timezone strings.
        // If they match then we can get out without any further calculations
        $blog_string = get_option('timezone_string');
        if ($blog_string === $this->_timezone_string) {
            return false;
        }
        // now we need to calc the offset for the timezone string so we can compare with the blog offset.
        $this_offset = $this->get_timezone_offset($this->_DateTimeZone);
        $blog_offset = $this->get_timezone_offset($this->get_blog_DateTimeZone());
        // now compare
        return $blog_offset !== $this_offset;
    }


    /**
     * This method returns a php DateTime object for setting on the EE_Base_Class model.
     * EE passes around DateTime objects because they are MUCH easier to manipulate and deal
     * with.
     *
     * @param int|string|DateTime|null $date_string This should be the incoming date string. It's assumed to be in
     *                                              the format that is set on the date_field (or DateTime object)!
     * @return DateTime|null
     * @throws Exception
     */
    protected function _get_date_object($date_string)
    {
        // first if this is an empty date_string and nullable is allowed, just return null.
        if ($this->_nullable && empty($date_string)) {
            return null;
        }

        // if incoming date
        if ($date_string instanceof DateTime) {
            EEH_DTT_Helper::setTimezone($date_string, $this->_DateTimeZone);
            return $date_string;
        }
        // if empty date_string and made it here.
        // Return a datetime object for now in the given timezone.
        if (empty($date_string)) {
            return new DbSafeDateTime(EE_Datetime_Field::now, $this->_DateTimeZone);
        }
        // if $date_string is matches something that looks like a Unix timestamp let's just use it.
        if (preg_match(EE_Datetime_Field::unix_timestamp_regex, $date_string)) {
            try {
                // This is operating under the assumption that the incoming Unix timestamp
                // is an ACTUAL Unix timestamp and not the calculated one output by current_time('timestamp');
                $DateTime = new DbSafeDateTime(EE_Datetime_Field::now, $this->_DateTimeZone);
                $DateTime->setTimestamp($date_string);

                return $DateTime;
            } catch (Exception $e) {
                // should be rare, but if things got fooled then let's just continue
            }
        }
        // not a unix timestamp.  So we will use the set format on this object and set timezone to
        // create the DateTime object.
        $format = $this->_date_format . ' ' . $this->_time_format;
        try {
            $DateTime = DbSafeDateTime::createFromFormat($format, $date_string, $this->_DateTimeZone);
            if (! $DateTime instanceof DbSafeDateTime) {
                throw new EE_Error(
                    sprintf(
                        esc_html__(
                            '"%1$s" does not represent a valid Date Time in the format "%2$s".',
                            'event_espresso'
                        ),
                        $date_string,
                        $format
                    )
                );
            }
        } catch (Exception $e) {
            // if we made it here then likely then something went really wrong.
            // Instead of throwing an exception, let's just return a DateTime object for now, in the set timezone.
            $DateTime = new DbSafeDateTime(EE_Datetime_Field::now, $this->_DateTimeZone);
        }

        return $DateTime;
    }


    /**
     * get_timezone_transitions
     *
     * @param DateTimeZone $DateTimeZone
     * @param int|null     $time
     * @param bool|null    $first_only
     * @return array
     */
    public function get_timezone_transitions(
        DateTimeZone $DateTimeZone,
        ?int $time = null,
        bool $first_only = true
    ): array {
        return EEH_DTT_Helper::get_timezone_transitions($DateTimeZone, $time, $first_only);
    }


    /**
     * get_timezone_offset
     *
     * @param DateTimeZone    $DateTimeZone
     * @param int|string|null $time
     * @return mixed
     * @throws DomainException
     */
    public function get_timezone_offset(DateTimeZone $DateTimeZone, $time = null)
    {
        return EEH_DTT_Helper::get_timezone_offset($DateTimeZone, $time);
    }


    /**
     * This will take an incoming timezone string and return the abbreviation for that timezone
     *
     * @param string|null $timezone_string
     * @return string           abbreviation
     * @throws Exception
     */
    public function get_timezone_abbrev(?string $timezone_string = ''): string
    {
        $timezone_string = EEH_DTT_Helper::get_valid_timezone_string($timezone_string);
        $dateTime        = new DateTime(EE_Datetime_Field::now, new DateTimeZone($timezone_string));
        return $dateTime->format('T');
    }


    /**
     * Overrides the parent to allow for having a dynamic "now" value
     *
     * @return mixed
     */
    public function get_default_value()
    {
        if ($this->_default_value === EE_Datetime_Field::now) {
            return time();
        }
        return parent::get_default_value();
    }


    /**
     * Gets the default datetime object from the field's default time
     *
     * @return DbSafeDateTime|DateTime|null
     * @throws InvalidArgumentException
     * @throws InvalidDataTypeException
     * @throws InvalidInterfaceException
     * @throws Exception
     * @since 4.9.66.p
     */
    public function getDefaultDateTimeObj()
    {
        $default_raw = $this->get_default_value();
        if ($default_raw instanceof DateTime) {
            return $default_raw;
        }
        if (is_null($default_raw)) {
            return null;
        }
        $timezone_string = EEH_DTT_Helper::get_valid_timezone_string($this->get_timezone());
        $timezone        = new DateTimeZone($timezone_string);

        // can't pass unix timestamps directly to Datetime constructor
        if (is_numeric($default_raw)) {
            $datetime = new DbSafeDateTime();
            $datetime->setTimestamp($default_raw);
            return $datetime;
        }
        return new DbSafeDateTime($default_raw, $timezone);
    }


    public function getSchemaDescription(): string
    {
        return sprintf(
            esc_html__('%s - the value for this field is in the timezone of the site.', 'event_espresso'),
            $this->get_nicename()
        );
    }
}
