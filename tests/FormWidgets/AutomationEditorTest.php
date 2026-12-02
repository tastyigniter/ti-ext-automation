<?php

declare(strict_types=1);

namespace Igniter\Automation\Tests\FormWidgets;

use Igniter\Admin\Classes\FormField;
use Igniter\Admin\Http\Actions\FormController;
use Igniter\Automation\AutomationRules\Actions\AssignToGroup;
use Igniter\Automation\FormWidgets\AutomationEditor;
use Igniter\Automation\Http\Controllers\Automations;
use Igniter\Automation\Models\AutomationLog;
use Igniter\Automation\Models\AutomationRule;
use Igniter\Automation\Models\RuleAction;
use Igniter\Automation\Models\RuleCondition;
use Igniter\Automation\Tests\Fixtures\TestAction;
use Igniter\Automation\Tests\Fixtures\TestAttributeCondition;
use Igniter\Automation\Tests\Fixtures\TestCondition;
use Igniter\Automation\Tests\Fixtures\TestCustomerAction;
use Igniter\Automation\Tests\Fixtures\TestCustomerCondition;
use Igniter\Cart\AutomationRules\Events\OrderPlaced;
use Igniter\Flame\Exception\FlashException;
use Igniter\System\Classes\ExtensionManager;
use Igniter\System\Facades\Assets;
use Mockery;

function makeAutomationEditor(AutomationRule $rule, array $config = []): AutomationEditor
{
    $controller = resolve(Automations::class);
    $controller->asExtension(FormController::class)->initForm($rule, 'edit');

    $formField = (new FormField('automation_editor', 'Automation editor'))->displayAs('automationeditor');
    $formField->arrayName = 'AutomationRule';

    return new AutomationEditor($controller, $formField, array_merge(['model' => $rule], $config));
}

beforeEach(function(): void {
    $extensionManager = resolve(ExtensionManager::class);
    $mock = Mockery::mock($extensionManager);
    $mock->shouldReceive('getRegistrationMethodValues')->andReturnUsing(fn($method) => $method === 'registerAutomationRules'
        ? [[
            'events' => ['admin.order.paymentProcessed' => OrderPlaced::class],
            'actions' => [TestAction::class, TestCustomerAction::class, AssignToGroup::class],
            'conditions' => [TestAttributeCondition::class, TestCustomerCondition::class, TestCondition::class],
        ]]
        : $extensionManager->getRegistrationMethodValues($method));
    app()->instance(ExtensionManager::class, $mock);

    $this->rule = AutomationRule::create([
        'name' => 'Large orders',
        'code' => 'large_orders',
        'event_class' => OrderPlaced::class,
        'is_custom' => 1,
        'status' => 1,
    ]);
});

it('loads its script', function(): void {
    $widget = makeAutomationEditor($this->rule);

    Assets::shouldReceive('addJs')->once()->with('automationeditor.js', 'automationeditor-js');
    $widget->assetPath = [];

    $widget->loadAssets();
});

it('lists only conditions and actions that support the rule event group', function(): void {
    $widget = makeAutomationEditor($this->rule);

    expect(array_keys($widget->getAvailableConditions()))->toBe([TestCondition::class, TestAttributeCondition::class])
        ->and(array_keys($widget->getAvailableActions()))->toContain(TestAction::class, AssignToGroup::class)
        ->not->toContain(TestCustomerAction::class);
});

it('groups condition attributes by condition class', function(): void {
    $widget = makeAutomationEditor($this->rule);
    $options = $widget->getSubjectOptions();
    $subject = TestAttributeCondition::class.'::location_id';

    expect($options[TestAttributeCondition::class])->toMatchArray([
        'label' => 'Test attribute',
        'hasAttributes' => true,
        'options' => [
            TestAttributeCondition::class.'::order_type' => 'Order type',
            TestAttributeCondition::class.'::total_items' => 'Total items',
            $subject => 'Location',
            TestAttributeCondition::class.'::guest_count' => 'Guests',
            TestAttributeCondition::class.'::notify_customer' => 'Notify customer',
        ],
    ])
        ->and($options[TestAttributeCondition::class]['operators'])->toHaveKeys(['is', 'in', 'is_empty'])
        ->and($widget->getSubjectAttribute($subject))->toBe([
            'label' => 'Location',
            'input' => 'select',
            'multiple' => true,
            'operators' => ['in' => 'is any of', 'not_in' => 'is none of', 'is_empty' => 'is empty'],
            'values' => ['1' => 'Downtown', '2' => 'Uptown'],
        ])
        ->and($widget->getSubjectAttribute(TestAttributeCondition::class.'::order_type')['input'])->toBe('text')
        ->and($widget->getSubjectAttribute(TestAttributeCondition::class.'::order_type')['values'])->toBe([])
        ->and($widget->getSubjectAttribute(TestCondition::class.'::'))->toBeNull()
        ->and($options[TestCondition::class])->toBe([
            'label' => 'Test Action',
            'hasAttributes' => false,
            'operators' => [],
            'options' => [TestCondition::class.'::' => 'Test Action'],
            'attributes' => [TestCondition::class.'::' => null],
        ]);
});

it('re-renders a condition row with the operators and value input of its new attribute', function(): void {
    request()->request->add(['conditionKey' => 'newa', 'AutomationRule' => ['automation_editor' => [
        '_loaded' => '1',
        'conditions' => ['newa' => ['subject' => TestAttributeCondition::class.'::location_id', 'operator' => 'is', 'value' => 'old']],
    ]]]);

    $result = makeAutomationEditor($this->rule)->onLoadConditionRow();
    $html = array_first($result);

    expect(array_key_first($result))->toStartWith('~#')->toEndWith('conditions-automation-editor-newa')
        ->and($html)->toContain('data-control="selectlist"')
        ->toContain('name="AutomationRule[automation_editor][conditions][newa][value][]"')
        ->toMatch('/value="in"\s+selected/')
        ->toContain('value="is_empty"')
        ->toContain('data-valueless')
        ->toContain('Downtown')
        ->not->toContain('value="old"');
});

it('renders number and switch value inputs and keeps a saved operator the attribute no longer lists', function(): void {
    request()->request->add(['conditionKey' => 'newa', 'AutomationRule' => ['automation_editor' => [
        '_loaded' => '1',
        'conditions' => [
            'newa' => ['subject' => TestAttributeCondition::class.'::guest_count', 'operator' => 'greater', 'value' => '4'],
            'newb' => ['subject' => TestAttributeCondition::class.'::notify_customer', 'operator' => 'contains', 'value' => '1'],
        ],
    ]]]);

    $html = makeAutomationEditor($this->rule)->render();

    expect($html)->toContain('type="number"')
        ->toContain('role="switch"')
        ->toContain('value="contains"');
});

it('fails to re-render a condition row that was not posted', function(): void {
    request()->request->add(['conditionKey' => 'missing', 'AutomationRule' => ['automation_editor' => ['_loaded' => '1']]]);

    makeAutomationEditor($this->rule)->onLoadConditionRow();
})->throws(FlashException::class);

it('loads one row per saved condition ordered by priority', function(): void {
    $second = RuleCondition::create([
        'automation_rule_id' => $this->rule->getKey(),
        'class_name' => TestAttributeCondition::class,
        'options' => [['attribute' => 'total_items', 'operator' => 'greater', 'value' => '2']],
        'priority' => 1,
    ]);
    $first = RuleCondition::create([
        'automation_rule_id' => $this->rule->getKey(),
        'class_name' => TestAttributeCondition::class,
        'options' => [['attribute' => 'order_type', 'operator' => 'is', 'value' => 'delivery']],
        'priority' => 0,
    ]);

    $rows = makeAutomationEditor($this->rule->fresh())->getConditionRows();

    expect(array_keys($rows))->toBe([$first->getKey(), $second->getKey()])
        ->and($rows[$first->getKey()])->toBe([
            'id' => $first->getKey(),
            'subject' => TestAttributeCondition::class.'::order_type',
            'operator' => 'is',
            'value' => 'delivery',
        ]);
});

it('loads condition rows and actions from the postback', function(): void {
    request()->request->add(['AutomationRule' => ['automation_editor' => [
        '_loaded' => '1',
        'conditions' => ['newa' => ['subject' => TestAttributeCondition::class.'::order_type', 'operator' => 'is', 'value' => 'collection']],
        'actions' => ['newb' => ['class_name' => TestAction::class], 'newc' => ['class_name' => TestCustomerAction::class]],
    ]]]);

    $widget = makeAutomationEditor($this->rule);

    expect($widget->getConditionRows())->toBe(['newa' => [
        'id' => null,
        'subject' => TestAttributeCondition::class.'::order_type',
        'operator' => 'is',
        'value' => 'collection',
    ]])
        ->and(array_keys($widget->getActionItems()))->toBe(['newb'])
        ->and($widget->getActionFormWidget('newb')->arrayName)
        ->toBe('AutomationRule[automation_editor][actions][newb][options]');
});

it('prepares a plain-words summary and recent logs', function(): void {
    RuleCondition::create([
        'automation_rule_id' => $this->rule->getKey(),
        'class_name' => TestAttributeCondition::class,
        'options' => [['attribute' => 'order_type', 'operator' => 'is', 'value' => 'delivery']],
    ]);
    $action = RuleAction::create([
        'automation_rule_id' => $this->rule->getKey(),
        'class_name' => TestAction::class,
        'options' => [],
    ]);
    foreach (range(1, 6) as $index) {
        AutomationLog::createLog($action, 'Failure '.$index, false);
    }

    $widget = makeAutomationEditor($this->rule->fresh()->fill(['config_data' => ['condition_match_type' => 'any']]));
    $widget->prepareVars();

    expect($widget->vars['summary'])
        ->toContain('Order Placed Event')
        ->toContain('<b>any</b>')
        ->toContain('Order type is delivery')
        ->toContain('Test Action')
        ->and($widget->vars['logs'])->toHaveCount(5)
        ->and($widget->vars['matchType'])->toBe('any');
});

it('renders the editor', function(): void {
    $html = makeAutomationEditor($this->rule)->render();

    expect($html)->toContain('data-control="automationeditor"')
        ->toContain('name="AutomationRule[automation_editor][_loaded]"')
        ->toContain('data-automation-condition-template');
});

it('does not save in preview mode', function(): void {
    request()->request->add(['AutomationRule' => ['automation_editor' => ['_loaded' => '1']]]);

    $widget = makeAutomationEditor($this->rule, ['previewMode' => true]);

    expect($widget->getSaveValue(null))->toBe(FormField::NO_SAVE_DATA)
        ->and($widget->render())->not->toContain('data-automation-condition-template');
});

it('switches to preview mode for a read-only field', function(): void {
    $controller = resolve(Automations::class);
    $controller->asExtension(FormController::class)->initForm($this->rule, 'edit');
    $formField = (new FormField('automation_editor', 'Automation editor'))->displayAs('automationeditor');
    $formField->readOnly = true;

    $widget = new AutomationEditor($controller, $formField, ['model' => $this->rule]);

    expect($widget->previewMode)->toBeTrue();
});

it('caches available conditions and actions', function(): void {
    $widget = makeAutomationEditor($this->rule);

    expect($widget->getAvailableConditions())->toBe($widget->getAvailableConditions())
        ->and($widget->getAvailableActions())->toBe($widget->getAvailableActions());
});

it('prepares an empty editor for an unsaved rule', function(): void {
    $rule = new AutomationRule(['event_class' => OrderPlaced::class]);

    $widget = makeAutomationEditor($rule);
    $widget->prepareVars();

    expect($widget->vars['conditions'])->toBe([])
        ->and($widget->vars['actions'])->toBe([])
        ->and($widget->vars['logs'])->toBeEmpty();
});

it('saves multi-select, switch and valueless condition values', function(): void {
    AutomationRule::flushEventListeners();
    AutomationRule::clearBootedModels();

    $rule = AutomationRule::find($this->rule->getKey());
    request()->request->add(['AutomationRule' => ['automation_editor' => [
        '_loaded' => '1',
        'conditions' => [
            'newa' => ['subject' => TestAttributeCondition::class.'::location_id', 'operator' => 'in', 'value' => ['1', '', '2']],
            'newb' => ['subject' => TestAttributeCondition::class.'::location_id', 'operator' => 'is_empty', 'value' => ['1']],
            'newc' => ['subject' => TestAttributeCondition::class.'::notify_customer', 'operator' => 'is', 'value' => 'on'],
            'newd' => ['subject' => TestAttributeCondition::class.'::order_type', 'operator' => 'is', 'value' => ['a', 'b']],
        ],
    ]]]);

    makeAutomationEditor($rule)->getSaveValue(null);
    $rule->save();

    $values = RuleCondition::where('automation_rule_id', $rule->getKey())->orderBy('priority')->get()
        ->map(fn(RuleCondition $condition) => $condition->options[0]['value']);

    expect($values->all())->toBe([['1', '2'], null, '1', 'a,b']);
});
