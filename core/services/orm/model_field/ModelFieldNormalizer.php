<?php

namespace EventEspresso\core\services\orm\model_field;

use EventEspresso\core\services\orm\model_field\normalizers\DatabaseOutputNormalizer;
use EventEspresso\core\services\orm\model_field\normalizers\FieldNormalizer;
use EventEspresso\core\services\orm\model_field\normalizers\DatabaseInputNormalizer;
use EventEspresso\core\services\orm\model_field\normalizers\ModelInputNormalizer;
use EventEspresso\core\services\orm\model_field\normalizers\ModelOutputNormalizer;
use InvalidArgumentException;

/**
 * Gives a model field its own list of normalizers, so two fields of the same field type can differ.
 * There are four stages, one for each prepare_for_*() method of the field. When the field has a normalizer
 * for a stage, the normalizers REPLACE the default logic of that prepare_for_*() method.
 * A stage without a normalizer keeps the default logic.
 * Every prepare_for_*() method of a field class must start with the check for its stage:
 *
 *      if ($this->hasModelInputNormalizer()) {
 *          return $this->normalizeModelInput($value);
 *      }
 *
 * An add-on that attaches a normalizer must require the core version that ships this trait.
 *
 * @since 5.0.64
 */
trait ModelFieldNormalizer
{
    /**
     * @var FieldNormalizer[]
     */
    private array $field_normalizers = [];

    /**
     * @var ModelInputNormalizer[]
     */
    private array $model_input_normalizers = [];

    /**
     * @var ModelOutputNormalizer[]
     */
    private array $model_output_normalizers = [];

    /**
     * @var DatabaseInputNormalizer[]
     */
    private array $database_input_normalizers = [];

    /**
     * @var DatabaseOutputNormalizer[]
     */
    private array $database_output_normalizers = [];


    /**
     * Adds a normalizer to the end of this field's list. A field holds one normalizer per class:
     * a second one of the same class takes the place of the first.
     *
     * @param FieldNormalizer $field_normalizer handles each stage that it has an interface for
     * @since 5.0.64
     */
    public function addFieldNormalizer(FieldNormalizer $field_normalizer): void
    {
        $class                             = get_class($field_normalizer);
        $this->field_normalizers[ $class ] = $field_normalizer;
        if ($field_normalizer instanceof ModelInputNormalizer) {
            $this->model_input_normalizers[ $class ] = $field_normalizer;
        }
        if ($field_normalizer instanceof ModelOutputNormalizer) {
            $this->model_output_normalizers[ $class ] = $field_normalizer;
        }
        if ($field_normalizer instanceof DatabaseInputNormalizer) {
            $this->database_input_normalizers[ $class ] = $field_normalizer;
        }
        if ($field_normalizer instanceof DatabaseOutputNormalizer) {
            $this->database_output_normalizers[ $class ] = $field_normalizer;
        }
    }


    /**
     * Adds several normalizers to the end of this field's list, in the order given.
     * A field holds one normalizer per class: a second one of the same class takes the place of the first.
     *
     * @param FieldNormalizer[] $field_normalizers
     * @throws InvalidArgumentException When an entry is not a FieldNormalizer. The list does not change then.
     * @since 5.0.64
     */
    public function addFieldNormalizers(array $field_normalizers): void
    {
        foreach ($field_normalizers as $field_normalizer) {
            if (! $field_normalizer instanceof FieldNormalizer) {
                throw new InvalidArgumentException(
                    sprintf(
                        // translators: %s: the name of a PHP interface.
                        esc_html__('Every field normalizer must implement %s.', 'event_espresso'),
                        FieldNormalizer::class
                    )
                );
            }
        }
        foreach ($field_normalizers as $field_normalizer) {
            $this->addFieldNormalizer($field_normalizer);
        }
    }


    /**
     * Removes the normalizer of the given class from this field's list, for every stage that it handles.
     *
     * @param string $normalizer_class fully qualified class name
     * @since 5.0.64
     */
    public function removeFieldNormalizer(string $normalizer_class): void
    {
        unset(
            $this->field_normalizers[ $normalizer_class ],
            $this->model_input_normalizers[ $normalizer_class ],
            $this->model_output_normalizers[ $normalizer_class ],
            $this->database_input_normalizers[ $normalizer_class ],
            $this->database_output_normalizers[ $normalizer_class ]
        );
    }


    /**
     * Gets this field's normalizers, in the order they run.
     *
     * @return array<class-string<FieldNormalizer>, FieldNormalizer>
     * @since 5.0.64
     */
    public function getFieldNormalizers(): array
    {
        return $this->field_normalizers;
    }


    /**
     * Whether a normalizer replaces the default logic of prepare_for_set().
     *
     * @return bool
     * @since 5.0.64
     */
    public function hasModelInputNormalizer(): bool
    {
        return (bool) $this->model_input_normalizers;
    }


    /**
     * Whether a normalizer replaces the default logic of prepare_for_get().
     *
     * @return bool
     * @since 5.0.64
     */
    public function hasModelOutputNormalizer(): bool
    {
        return (bool) $this->model_output_normalizers;
    }


    /**
     * Whether a normalizer replaces the default logic of prepare_for_use_in_db().
     *
     * @return bool
     * @since 5.0.64
     */
    public function hasDatabaseInputNormalizer(): bool
    {
        return (bool) $this->database_input_normalizers;
    }


    /**
     * Whether a normalizer replaces the default logic of prepare_for_set_from_db().
     *
     * @return bool
     * @since 5.0.64
     */
    public function hasDatabaseOutputNormalizer(): bool
    {
        return (bool) $this->database_output_normalizers;
    }


    /**
     * For prepare_for_set(): normalizes a value that client code sets on the field.
     *
     * @param mixed $value
     * @return mixed
     * @since 5.0.64
     */
    public function normalizeModelInput($value)
    {
        foreach ($this->model_input_normalizers as $normalizer) {
            $value = $normalizer::normalizeModelInput($value, $this);
        }
        return $value;
    }


    /**
     * For prepare_for_get(): normalizes the value of the field that client code reads.
     *
     * @param mixed $value
     * @return mixed
     * @since 5.0.64
     */
    public function normalizeModelOutput($value)
    {
        foreach ($this->model_output_normalizers as $normalizer) {
            $value = $normalizer::normalizeModelOutput($value, $this);
        }
        return $value;
    }


    /**
     * For prepare_for_use_in_db(): normalizes the value of the field that the model system saves or uses in a query.
     *
     * @param mixed $value
     * @return mixed
     * @since 5.0.64
     */
    public function normalizeDatabaseInput($value)
    {
        foreach ($this->database_input_normalizers as $normalizer) {
            $value = $normalizer::normalizeDatabaseInput($value, $this);
        }
        return $value;
    }


    /**
     * For prepare_for_set_from_db(): normalizes a value that the model system read from the database.
     *
     * @param mixed $value
     * @return mixed
     * @since 5.0.64
     */
    public function normalizeDatabaseOutput($value)
    {
        foreach ($this->database_output_normalizers as $normalizer) {
            $value = $normalizer::normalizeDatabaseOutput($value, $this);
        }
        return $value;
    }
}
