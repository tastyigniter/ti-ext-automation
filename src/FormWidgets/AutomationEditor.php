<?php

declare(strict_types=1);

namespace Igniter\Automation\FormWidgets;

use Igniter\Admin\Classes\BaseFormWidget;
use Igniter\Admin\Classes\FormField;
use Igniter\Admin\Widgets\Form;
use Igniter\Automation\Classes\BaseAction;
use Igniter\Automation\Classes\BaseCondition;
use Igniter\Automation\Classes\BaseModelAttributesCondition;
use Igniter\Automation\Models\AutomationLog;
use Igniter\Automation\Models\AutomationRule;
use Igniter\Automation\Models\RuleAction;
use Igniter\Automation\Models\RuleCondition;
use Igniter\Flame\Exception\FlashException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Override;

/**
 * Automation Editor
 * Edits a rule's conditions and actions on one page, saving everything with the rule.
 *
 * @property AutomationRule $model
 */
class AutomationEditor extends BaseFormWidget
{
    public const string SUBJECT_SEPARATOR = '::';

    protected string $defaultAlias = 'automationeditor';

    /** Number of recent log entries shown in the sidebar. */
    public int $logsLimit = 5;

    /** @var array<string, Form> Action options form widgets, keyed by action key. */
    protected array $actionFormWidgets = [];

    /** @var array<string, RuleAction>|null */
    protected ?array $actionItems = null;

    /** @var array<string, BaseCondition>|null */
    protected ?array $availableConditions = null;

    /** @var array<string, BaseAction>|null */
    protected ?array $availableActions = null;

    #[Override]
    public function initialize(): void
    {
        $this->fillFromConfig([
            'logsLimit',
        ]);

        if ($this->formField->disabled || $this->formField->readOnly) {
            $this->previewMode = true;
        }

        foreach ($this->getActionItems() as $key => $action) {
            $this->makeActionFormWidget((string)$key, $action);
        }
    }

    #[Override]
    public function render(): string
    {
        $this->prepareVars();

        return $this->makePartial('automationeditor/automationeditor');
    }

    #[Override]
    public function loadAssets(): void
    {
        $this->addJs('automationeditor.js', 'automationeditor-js');
    }

    public function prepareVars(): void
    {
        $eventObj = $this->model->getEventObject();

        $this->vars['field'] = $this->formField;
        $this->vars['fieldName'] = $this->formField->getName();
        $this->vars['eventName'] = $eventObj?->getEventName();
        $this->vars['eventDescription'] = $eventObj?->getEventDescription();
        $this->vars['matchType'] = $this->getMatchType();
        $this->vars['conditions'] = $this->getConditionRows();
        $this->vars['subjectOptions'] = $this->getSubjectOptions();
        $this->vars['actions'] = $this->getActionItems();
        $this->vars['actionFormWidgets'] = $this->actionFormWidgets;
        $this->vars['availableActions'] = $this->getAvailableActions();
        $this->vars['summary'] = $this->makeSummary();
        $this->vars['logs'] = $this->model->exists
            ? AutomationLog::query()->where('automation_rule_id', $this->model->getKey())->latest()->limit($this->logsLimit)->get()
            : collect();
    }

    #[Override]
    public function getSaveValue(mixed $value): mixed
    {
        if ($this->previewMode || !$this->isPostback()) {
            return FormField::NO_SAVE_DATA;
        }

        $data = (array)post($this->formField->getName());
        $conditions = $this->processConditionsSaveData((array)array_get($data, 'conditions', []));
        $actions = $this->processActionsSaveData();

        $this->model->config_data = array_merge((array)$this->model->config_data, [
            'condition_match_type' => array_get($data, 'match_type') === 'any' ? 'any' : 'all',
        ]);

        $this->model->bindEventOnce('model.afterSave', function() use ($conditions, $actions): void {
            $this->syncConditions($conditions);
            $this->syncActions($actions);
        });

        return FormField::NO_SAVE_DATA;
    }

    public function onAddAction(): array
    {
        $actionClass = (string)post('actionClass');
        throw_unless(array_key_exists($actionClass, $this->getAvailableActions()),
            new FlashException(lang('igniter.automation::default.alert_action_not_found')),
        );

        $key = 'new'.Str::random(8);
        $action = $this->makeRuleAction($actionClass);
        $widget = $this->makeActionFormWidget($key, $action);

        $this->prepareVars();

        return [
            '@#'.$this->getId('actions') => $this->makePartial('automationeditor/action', [
                'actionKey' => $key,
                'action' => $action,
                'actionFormWidget' => $widget,
                'expanded' => true,
            ]),
        ];
    }

    //
    // Conditions
    //

    /**
     * Returns the conditions as one row each, either from the postback or the model.
     * @return array<string, array<string, mixed>>
     */
    public function getConditionRows(): array
    {
        if ($this->isPostback()) {
            return collect((array)post($this->formField->getName().'[conditions]'))->map(fn($row): array => [
                'id' => array_get($row, 'id'),
                'subject' => (string)array_get($row, 'subject'),
                'operator' => (string)array_get($row, 'operator'),
                'value' => array_get($row, 'value'),
            ])->all();
        }

        return $this->getSavedConditions()
            ->mapWithKeys(function(RuleCondition $condition): array {
                $row = (array)(head((array)$condition->options) ?: []);

                return [$condition->getKey() => [
                    'id' => $condition->getKey(),
                    'subject' => $this->makeSubject($condition->class_name, (string)array_get($row, 'attribute')),
                    'operator' => (string)array_get($row, 'operator'),
                    'value' => array_get($row, 'value'),
                ]];
            })
            ->all();
    }

    /**
     * Returns attribute options for the combined condition select, grouped by condition class.
     * @return array<string, array<string, mixed>>
     */
    public function getSubjectOptions(): array
    {
        return collect($this->getAvailableConditions())->map(function(BaseCondition $conditionObj, string $class): array {
            if (!$conditionObj instanceof BaseModelAttributesCondition) {
                $subject = $this->makeSubject($class);

                return [
                    'label' => $conditionObj->getConditionName(),
                    'hasAttributes' => false,
                    'operators' => [],
                    'options' => [$subject => $conditionObj->getConditionName()],
                    'attributes' => [$subject => null],
                ];
            }

            $attributes = collect($conditionObj->getAttributeOptions())
                ->mapWithKeys(fn($label, $attribute): array => [
                    $this->makeSubject($class, (string)$attribute) => $this->makeAttributeDefinition($conditionObj, (string)$attribute),
                ]);

            return [
                'label' => $conditionObj->getConditionName(),
                'hasAttributes' => true,
                'operators' => $conditionObj->getOperatorOptions(),
                'options' => $attributes->map(fn(array $definition) => $definition['label'])->all(),
                'attributes' => $attributes->all(),
            ];
        })->all();
    }

    /**
     * Returns how the given subject's operator and value are edited, or null for conditions without attributes.
     */
    public function getSubjectAttribute(string $subject): ?array
    {
        $class = strstr($subject, self::SUBJECT_SEPARATOR, true) ?: $subject;

        return $this->getSubjectOptions()[$class]['attributes'][$subject] ?? null;
    }

    protected function makeAttributeDefinition(BaseModelAttributesCondition $conditionObj, string $attribute): array
    {
        $definition = (array)$conditionObj->getAttributeDefinition($attribute);

        return [
            'label' => (string)array_get($definition, 'label'),
            'input' => array_get($definition, 'input', BaseModelAttributesCondition::INPUT_TEXT),
            'multiple' => (bool)array_get($definition, 'multiple', false),
            'operators' => $conditionObj->getAttributeOperatorOptions($attribute),
            'values' => array_get($definition, 'input') === BaseModelAttributesCondition::INPUT_SELECT
                ? $conditionObj->getAttributeValueOptions($attribute)
                : [],
        ];
    }

    /**
     * Re-renders a condition row after its attribute changes, so its operators and value input match.
     */
    public function onLoadConditionRow(): array
    {
        $conditionKey = (string)post('conditionKey');
        $row = $this->getConditionRows()[$conditionKey] ?? null;
        throw_unless($row, new FlashException(lang('igniter.automation::default.alert_condition_not_found')));

        $operators = array_get((array)$this->getSubjectAttribute($row['subject']), 'operators', []);
        if (!array_key_exists($row['operator'], $operators)) {
            $row['operator'] = (string)array_key_first($operators);
        }

        $row['value'] = null;

        $this->prepareVars();

        return [
            '~#'.$this->getId('conditions').'-'.$conditionKey => $this->makePartial('automationeditor/condition', [
                'conditionKey' => $conditionKey,
                'condition' => $row,
            ]),
        ];
    }

    public function makeSubject(string $class, string $attribute = ''): string
    {
        return $class.self::SUBJECT_SEPARATOR.$attribute;
    }

    /**
     * @return array<string, BaseCondition>
     */
    public function getAvailableConditions(): array
    {
        if (!is_null($this->availableConditions)) {
            return $this->availableConditions;
        }

        $eventGroup = $this->model->getEventObject()?->getEventGroup();

        return $this->availableConditions = collect(BaseCondition::findConditions())
            ->filter(fn(BaseCondition $conditionObj): bool => $conditionObj->supportsEventGroup($eventGroup))
            ->sortBy(fn(BaseCondition $conditionObj) => $conditionObj->getConditionName())
            ->all();
    }

    /**
     * @return Collection<int, RuleCondition>
     */
    protected function getSavedConditions(): Collection
    {
        return RuleCondition::query()
            ->where('automation_rule_id', $this->model->getKey())
            ->orderBy('priority')
            ->orderBy('id')
            ->get();
    }

    protected function processConditionsSaveData(array $rows): array
    {
        $result = [];
        $errors = [];
        $subjectOptions = $this->getSubjectOptions();
        $fieldKey = $this->formField->getName(false);

        $priority = 0;
        foreach ($rows as $key => $row) {
            $subject = (string)array_get($row, 'subject');
            [$class, $attribute] = array_pad(explode(self::SUBJECT_SEPARATOR, $subject, 2), 2, '');
            $errorKey = $fieldKey.'.conditions.'.$key;

            $group = $subjectOptions[$class] ?? null;
            if (!$group || !array_key_exists($subject, $group['options'])) {
                $errors[$errorKey.'.subject'] = lang('igniter.automation::default.alert_condition_attribute_required');

                continue;
            }

            $operator = (string)array_get($row, 'operator');
            if ($group['hasAttributes'] && !array_key_exists($operator, $group['operators'])) {
                $errors[$errorKey.'.operator'] = lang('igniter.automation::default.alert_condition_operator_required');

                continue;
            }

            $result[] = [
                'id' => array_get($row, 'id') ?: null,
                'class_name' => $class,
                'priority' => $priority++,
                'options' => $group['hasAttributes'] ? [[
                    'attribute' => $attribute,
                    'operator' => $operator,
                    'value' => $this->processConditionValue($group['attributes'][$subject], $operator, array_get($row, 'value')),
                ]] : [],
            ];
        }

        throw_if($errors, ValidationException::withMessages($errors));

        return $result;
    }

    /**
     * Stores multi-selects as a list, switches as '1' or '0' and no value for valueless operators.
     */
    protected function processConditionValue(array $attribute, string $operator, mixed $value): mixed
    {
        if (in_array($operator, BaseModelAttributesCondition::VALUELESS_OPERATORS, true)) {
            return null;
        }

        if ($attribute['input'] === BaseModelAttributesCondition::INPUT_SWITCH) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        }

        if ($attribute['multiple']) {
            return array_values(array_filter(array_map(strval(...), (array)$value), fn(string $item): bool => $item !== ''));
        }

        return is_array($value) ? implode(',', $value) : $value;
    }

    protected function syncConditions(array $conditions): void
    {
        $existing = $this->getSavedConditions()->keyBy(fn(RuleCondition $condition): int => $condition->getKey());
        $keptIds = [];

        foreach ($conditions as $data) {
            $condition = $existing->get($data['id']) ?? new RuleCondition;
            $condition->automation_rule_id = $this->model->getKey();
            $condition->class_name = $data['class_name'];
            $condition->options = $data['options'];
            $condition->priority = $data['priority'];
            $condition->save();

            $keptIds[] = $condition->getKey();
        }

        $existing->except($keptIds)->each(fn(RuleCondition $condition) => $condition->delete());
    }

    //
    // Actions
    //

    /**
     * Returns the actions keyed by record id or temporary key, either from the postback or the model.
     * @return array<string, RuleAction>
     */
    public function getActionItems(): array
    {
        if (!is_null($this->actionItems)) {
            return $this->actionItems;
        }

        $existing = $this->model->exists
            ? $this->getSavedActions()->keyBy(fn(RuleAction $action): string => (string)$action->getKey())
            : collect();

        if (!$this->isPostback()) {
            return $this->actionItems = $existing->all();
        }

        $items = [];
        foreach ((array)post($this->formField->getName().'[actions]') as $key => $data) {
            $key = (string)$key;
            if ($action = $existing->get($key)) {
                $items[$key] = $action;
            } elseif (array_key_exists($class = (string)array_get($data, 'class_name'), $this->getAvailableActions())) {
                $items[$key] = $this->makeRuleAction($class);
            }
        }

        return $this->actionItems = $items;
    }

    /**
     * @return array<string, BaseAction>
     */
    public function getAvailableActions(): array
    {
        if (!is_null($this->availableActions)) {
            return $this->availableActions;
        }

        $eventGroup = $this->model->getEventObject()?->getEventGroup();

        return $this->availableActions = collect(BaseAction::findActions())
            ->filter(fn(BaseAction $actionObj): bool => $actionObj->supportsEventGroup($eventGroup))
            ->sortBy(fn(BaseAction $actionObj) => $actionObj->getActionName())
            ->all();
    }

    /**
     * @return Collection<int, RuleAction>
     */
    protected function getSavedActions(): Collection
    {
        return RuleAction::query()
            ->where('automation_rule_id', $this->model->getKey())
            ->orderBy('priority')
            ->orderBy('id')
            ->get();
    }

    public function getActionFormWidget(string $key): ?Form
    {
        return $this->actionFormWidgets[$key] ?? null;
    }

    protected function processActionsSaveData(): array
    {
        $result = [];
        $priority = 0;
        foreach ($this->getActionItems() as $key => $action) {
            $result[] = [
                'action' => $action,
                'options' => $this->getActionFormWidget((string)$key)?->getSaveData() ?? [],
                'priority' => $priority++,
            ];
        }

        return $result;
    }

    protected function syncActions(array $actions): void
    {
        $keptIds = [];

        foreach ($actions as $data) {
            /** @var RuleAction $action */
            $action = $data['action'];
            $action->automation_rule_id = $this->model->getKey();
            $action->priority = $data['priority'];
            $action->fill($data['options']);
            $action->save();

            $keptIds[] = $action->getKey();
        }

        $this->getSavedActions()->except($keptIds)->each(fn(RuleAction $action) => $action->delete());
    }

    protected function makeRuleAction(string $actionClass): RuleAction
    {
        $action = new RuleAction;
        $action->class_name = $actionClass;
        $action->automation_rule_id = $this->model->getKey();
        $action->applyActionClass();

        return $action;
    }

    protected function makeActionFormWidget(string $key, RuleAction $action): Form
    {
        /** @var Form $widget */
        $widget = $this->makeWidget(Form::class, [
            'model' => $action,
            'fields' => array_get((array)$action->getActionObject()?->getFieldConfig(), 'fields', []),
            'alias' => $this->alias.'Action'.Str::studly($key),
            'arrayName' => $this->formField->getName().'[actions]['.$key.'][options]',
            'context' => $action->exists ? 'edit' : 'create',
        ]);

        $widget->bindToController();
        $widget->previewMode = $this->previewMode;

        return $this->actionFormWidgets[$key] = $widget;
    }

    //
    // Summary
    //

    /**
     * Whether the editor's own fields were posted back (the editor always posts a marker,
     * so an empty list of conditions or actions can be told apart from a missing one).
     */
    protected function isPostback(): bool
    {
        return (bool)post($this->formField->getName().'[_loaded]');
    }

    protected function getMatchType(): string
    {
        $posted = post($this->formField->getName().'[match_type]');

        return ($posted ?? array_get((array)$this->model->config_data, 'condition_match_type', 'all')) === 'any' ? 'any' : 'all';
    }

    /**
     * Builds a plain-words description of the saved rule.
     */
    protected function makeSummary(): string
    {
        $conditions = $this->getSavedConditions()
            ->map(fn(RuleCondition $condition): string => strip_tags((string)$condition->description))
            ->filter()
            ->values();

        $actions = collect($this->getActionItems())
            ->filter(fn(RuleAction $action) => $action->exists)
            ->map(fn(RuleAction $action) => $action->name)
            ->values();

        $summary = sprintf(lang('igniter.automation::default.text_summary_when'), e((string)$this->model->event_name));

        if ($conditions->isNotEmpty()) {
            $summary .= ' '.sprintf(
                lang($this->getMatchType() === 'any'
                    ? 'igniter.automation::default.text_summary_if_any'
                    : 'igniter.automation::default.text_summary_if_all'),
                e($conditions->implode('; ')),
            );
        }

        $summary .= ' '.($actions->isNotEmpty()
            ? sprintf(lang('igniter.automation::default.text_summary_then'), e($actions->implode(', ')))
            : lang('igniter.automation::default.text_summary_no_actions'));

        return $summary;
    }
}
