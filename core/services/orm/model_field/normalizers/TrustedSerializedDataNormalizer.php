<?php

namespace EventEspresso\core\services\orm\model_field\normalizers;

/**
 * For serialized columns where our own code stores PHP objects and reads them back, like gateway responses.
 * A value that client code sets is still never unserialized. Only the stored value can become an object.
 *
 * @since 5.0.64
 */
class TrustedSerializedDataNormalizer extends SerializedDataNormalizer
{
    protected static function allowClasses(): bool
    {
        return true;
    }
}
