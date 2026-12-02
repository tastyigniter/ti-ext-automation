<?php

declare(strict_types=1);

namespace Igniter\Automation\Classes;

use Illuminate\Support\Str;
use Override;

class BaseModelAttributesCondition extends BaseCondition
{
    public const string INPUT_TEXT = 'text';

    public const string INPUT_NUMBER = 'number';

    public const string INPUT_SELECT = 'select';

    public const string INPUT_SWITCH = 'switch';

    /** Operators that compare against no value. */
    public const array VALUELESS_OPERATORS = ['is_empty', 'is_not_empty'];

    protected array $operators = [
        'is' => 'is',
        'is_not' => 'is not',
        'contains' => 'contains',
        'does_not_contain' => 'does not contain',
        'equals_or_greater' => 'equals or greater than',
        'equals_or_less' => 'equals or less than',
        'greater' => 'greater than',
        'less' => 'less than',
        'in' => 'is any of',
        'not_in' => 'is none of',
        'is_empty' => 'is empty',
        'is_not_empty' => 'is not empty',
    ];

    /** Operators offered for attributes that do not declare their own. */
    protected array $defaultOperators = [
        'is', 'is_not', 'contains', 'does_not_contain',
        'equals_or_greater', 'equals_or_less', 'greater', 'less',
    ];

    protected $modelAttributes;

    #[Override]
    public function initConfigData($model): void
    {
        $model->operator = 'is';
    }

    /**
     * Defines the attributes this condition can evaluate, keyed by attribute name.
     * Each attribute accepts the same keys as report rule filters:
     *  - label: (required) the attribute label
     *  - type: string (default), number or boolean, used when comparing values
     *  - input: text, number, select or switch (defaults from the type)
     *  - values: select options, as an array, a method name on the condition or a callable
     *  - multiple: whether a select accepts several values, used with in / not_in
     *  - operators: the operator keys this attribute allows
     * @return array<string, string|array>
     */
    public function defineModelAttributes()
    {
        return [];
    }

    #[Override]
    public function getConditionDescription(): string
    {
        $subConditions = $this->model->options ?? [];

        $result = collect($subConditions)->sortBy('priority')->map(function($subCondition): string {
            $attribute = (string)array_get($subCondition, 'attribute');
            $operator = array_get($subCondition, 'operator');

            $result = $this->getConditionAttributePrefix($attribute, $this->listModelAttributes());
            $result .= ' <b>'.array_get($this->operators, $operator, $operator).'</b>';

            if (in_array($operator, self::VALUELESS_OPERATORS, true)) {
                return $result;
            }

            return $result.' '.$this->getValueDescription($attribute, array_get($subCondition, 'value'));
        })->toArray();

        return implode(' <b>AND</b> ', $result);
    }

    protected function getConditionAttributePrefix($attribute, array $attributes)
    {
        $result = [];
        if (isset($attributes[$attribute])) {
            $result = $attributes[$attribute];
        }

        return array_get($result, 'label', 'Unknown attribute');
    }

    /**
     * Returns a readable value, using the attribute's option labels for selects and Yes/No for switches.
     */
    protected function getValueDescription(string $attribute, mixed $value): string
    {
        $definition = $this->getAttributeDefinition($attribute);

        if (($definition['input'] ?? null) === self::INPUT_SWITCH) {
            return lang($this->toBoolean($value) ? 'igniter::admin.text_yes' : 'igniter::admin.text_no');
        }

        $values = is_array($value) ? $value : [$value];
        if (($definition['input'] ?? null) === self::INPUT_SELECT) {
            $options = $this->getAttributeValueOptions($attribute);
            $values = array_map(fn($item) => $options[$item] ?? $item, $values);
        }

        return implode(', ', array_map(fn($item): string => (string)$item, $values));
    }

    public function getAttributeOptions(): array
    {
        return array_map(fn($attribute) => array_get($attribute, 'label'), $this->listModelAttributes());
    }

    /**
     * Returns every operator this condition can evaluate.
     */
    public function getOperatorOptions(): array
    {
        return $this->operators;
    }

    /**
     * Returns the normalized definition of an attribute, or null when it is not defined.
     */
    public function getAttributeDefinition(string $attribute): ?array
    {
        return $this->listModelAttributes()[$attribute] ?? null;
    }

    /**
     * Returns the operators the attribute allows, keyed by operator with their labels.
     */
    public function getAttributeOperatorOptions(string $attribute): array
    {
        $operators = (array)array_get($this->getAttributeDefinition($attribute) ?? [], 'operators', $this->defaultOperators);

        return array_intersect_key($this->operators, array_flip($operators));
    }

    /**
     * Returns the select options for the attribute value.
     */
    public function getAttributeValueOptions(string $attribute): array
    {
        $values = array_get($this->getAttributeDefinition($attribute) ?? [], 'values', []);

        if (is_string($values) && method_exists($this, $values)) {
            $values = $this->{$values}();
        } elseif (is_callable($values)) {
            $values = $values();
        }

        return collect($values)->map(fn($label): string => lang((string)$label))->all();
    }

    /**
     * Checks whether the condition is TRUE for a specified model
     */
    public function evalIsTrue($modelToEval): bool
    {
        $subConditions = $this->model->options ?? [];
        if (!$subConditions) {
            return false;
        }

        foreach (collect($subConditions)->sortBy('priority') as $subCondition) {
            if (!$this->evalAttribute($modelToEval, $subCondition)) {
                return false;
            }
        }

        return true;
    }

    protected function listModelAttributes()
    {
        if ($this->modelAttributes) {
            return $this->modelAttributes;
        }

        $attributes = array_map(function(array|string $info): array {
            if (is_string($info)) {
                $info = ['label' => $info];
            }

            $info['type'] ??= 'string';
            $info['input'] ??= match ($info['type']) {
                'number' => self::INPUT_NUMBER,
                'boolean' => self::INPUT_SWITCH,
                default => array_key_exists('values', $info) ? self::INPUT_SELECT : self::INPUT_TEXT,
            };
            $info['multiple'] = (bool)($info['multiple'] ?? false);

            return $info;
        }, $this->defineModelAttributes());

        return $this->modelAttributes = $attributes;
    }

    /**
     * Kept for backwards compatibility, evaluates any attribute type.
     */
    protected function evalAttributeStringType($model, $subCondition): bool
    {
        return $this->evalAttribute($model, $subCondition);
    }

    protected function evalAttribute($model, $subCondition): bool
    {
        $attribute = (string)array_get($subCondition, 'attribute');
        $operator = array_get($subCondition, 'operator');
        $type = array_get($this->getAttributeDefinition($attribute) ?? [], 'type', 'string');

        $modelValue = $this->normalizeEvalValue($this->getModelEvalAttribute($model, $attribute, $subCondition), $type);
        $conditionValue = array_get($subCondition, 'value');
        $conditionValue = is_array($conditionValue)
            ? array_map(fn($item): mixed => $this->normalizeEvalValue($item, $type), $conditionValue)
            : $this->normalizeEvalValue($conditionValue, $type);

        if (in_array($operator, self::VALUELESS_OPERATORS, true)) {
            $isEmpty = $modelValue === '' || $modelValue === null;

            return $operator === 'is_empty' ? $isEmpty : !$isEmpty;
        }

        // A non-numeric value never matches a number comparison
        if ($type === 'number' && ($modelValue === null || in_array(null, (array)$conditionValue, true))) {
            return in_array($operator, ['is_not', 'does_not_contain', 'not_in'], true);
        }

        $isAnyOf = fn(): bool => in_array($modelValue, (array)$conditionValue, $type === 'number');

        return match ($operator) {
            'is', 'in' => $isAnyOf(),
            'is_not', 'not_in' => !$isAnyOf(),
            'contains' => is_array($conditionValue)
                ? $isAnyOf()
                : str_contains((string)$modelValue, (string)$conditionValue),
            'does_not_contain' => is_array($conditionValue)
                ? !$isAnyOf()
                : !str_contains((string)$modelValue, (string)$conditionValue),
            'equals_or_greater' => $modelValue >= $conditionValue,
            'equals_or_less' => $modelValue <= $conditionValue,
            'greater' => $modelValue > $conditionValue,
            'less' => $modelValue < $conditionValue,
            default => false,
        };
    }

    /**
     * Normalizes a value for comparison: numbers become floats, booleans '1' or '0'
     * and strings are trimmed and lowercased.
     */
    protected function normalizeEvalValue(mixed $value, string $type): mixed
    {
        if ($type === 'boolean') {
            return $this->toBoolean($value) ? '1' : '0';
        }

        $value = mb_strtolower(trim((string)$value));

        if ($type === 'number') {
            return is_numeric($value) ? (float)$value : null;
        }

        return $value;
    }

    protected function toBoolean(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    protected function getModelEvalAttribute($model, $attribute, $condition = []): string
    {
        $value = $model->{$attribute};

        if (method_exists($this, 'get'.Str::studly($attribute).'Attribute')) {
            $value = $this->{'get'.Str::studly($attribute).'Attribute'}($value, $model, $condition);
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return mb_strtolower(trim((string)$value));
    }

    protected function applyDateRange($query, $attribute, array $options)
    {
        $from = $this->getDateRangeFrom($options);
        $to = $this->getDateRangeTo($options);
        if ($from && $to) {
            $query->whereBetween($attribute, [$from, $to]);
        }

        return $query;
    }

    protected function getDateRangeFrom(array $options)
    {
        if (array_get($options, 'when') === 'is_current') {
            return now()->startOf(array_get($options, 'current', 'day'))->toDateTimeString();
        }

        if (array_get($options, 'when') === 'is_past') {
            return now()
                ->parse('- '.str_replace('_', ' ', array_get($options, 'range', '1_day')))
                ->startOfDay()
                ->toDateTimeString();
        }

        return null;
    }

    protected function getDateRangeTo(array $options)
    {
        if (array_get($options, 'when') === 'is_current') {
            return now()->endOf(array_get($options, 'current', 'day'))->toDateTimeString();
        }

        if (array_get($options, 'when') === 'is_past') {
            return now()->endOfDay()->toDateTimeString();
        }

        return null;
    }
}
