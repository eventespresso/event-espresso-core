<?php

namespace EventEspresso\core\services\orm\model_field\sanitizers;

use UnexpectedValueException;

/**
 * A rule that a model field applies to a value before the model system accepts it.
 *
 * @since 5.0.64
 */
interface FieldSanitizer
{
    /**
     * Gives the same result when it runs again on its own result. The model system runs it more than once.
     * The message of the exception goes to the error log, so it must not contain the value.
     *
     * @since 5.0.64
     * @param mixed $value
     * @return mixed the sanitized value
     * @throws UnexpectedValueException When the value is refused.
     */
    public static function sanitize($value);
}
