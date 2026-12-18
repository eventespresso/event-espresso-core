<?php

namespace EventEspresso\core\services\orm\model_field\normalizers;

/**
 * A rule that a model field uses to change a value into the format that one stage of the model system expects.
 * A normalizer implements one interface for each stage it handles:
 * ModelInputNormalizer, ModelOutputNormalizer, DatabaseInputNormalizer or DatabaseOutputNormalizer.
 * The normalizers of a field REPLACE the default logic of that field for each stage they handle.
 * A normalizer keeps no state and never refuses a value. A FieldSanitizer refuses values.
 *
 * @since 5.0.64
 */
interface FieldNormalizer
{
}
