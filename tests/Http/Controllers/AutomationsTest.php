<?php

declare(strict_types=1);

namespace Igniter\Automation\Tests\Http\Controllers;

use Igniter\Automation\AutomationRules\Actions\AssignToGroup;
use Igniter\Automation\Models\AutomationRule;
use Igniter\Automation\Models\RuleAction;
use Igniter\Automation\Models\RuleCondition;
use Igniter\Cart\AutomationRules\Conditions\OrderAttribute;
use Igniter\Cart\AutomationRules\Events\OrderPlaced;
use Igniter\User\AutomationRules\Events\CustomerRegistered;
use Igniter\User\Models\User;
use Igniter\User\Models\UserGroup;
use Illuminate\Testing\TestResponse;

beforeEach(function(): void {
    // Model::$eventsBooted outlives each test's event dispatcher, so re-boot
    // models to have their model.* events (e.g. model.afterSave) fire again.
    AutomationRule::flushEventListeners();
    AutomationRule::clearBootedModels();
});

it('loads automations page', function(): void {
    $this->actingAs(User::factory()->superUser()->create(), 'igniter-admin')
        ->get(route('igniter.automation.automations'))
        ->assertOk();
});

it('loads edit automation page', function(): void {
    AutomationRule::syncAll();

    $this->actingAs(User::factory()->superUser()->create(), 'igniter-admin')
        ->get(route('igniter.automation.automations', ['slug' => 'edit/'.AutomationRule::first()->getKey()]))
        ->assertOk();
});

it('loads create automation page', function(): void {
    $this->actingAs(User::factory()->superUser()->create(), 'igniter-admin')
        ->get(route('igniter.automation.automations', ['slug' => 'create']))
        ->assertOk();
});

it('updates automation', function(): void {
    AutomationRule::syncAll();

    $automation = AutomationRule::first();
    $url = route('igniter.automation.automations', ['slug' => 'edit/'.$automation->getKey()]);
    $this->actingAs(User::factory()->superUser()->create(), 'igniter-admin')
        ->post($url, [
            'AutomationRule' => [
                'name' => 'Some automation rule',
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(AutomationRule::find($automation->getKey()))->name->toBe('Some automation rule');
});

it('deletes automation', function(): void {
    AutomationRule::syncAll();

    $automation = AutomationRule::first();
    $url = route('igniter.automation.automations', ['slug' => 'edit/'.$automation->getKey()]);
    $this->actingAs(User::factory()->superUser()->create(), 'igniter-admin')
        ->post($url, [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onDelete',
        ]);

    expect(AutomationRule::find($automation->getKey()))->toBeNull();
});

it('sets is_custom and status on form before create', function(): void {
    AutomationRule::syncAll();

    $url = route('igniter.automation.automations', ['slug' => 'create']);
    $this->actingAs(User::factory()->superUser()->create(), 'igniter-admin')
        ->post($url, [
            'AutomationRule' => [
                'event_class' => 'SomeClass',
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ])
        ->assertOk();

    $automation = AutomationRule::firstWhere('event_class', 'SomeClass');

    expect((bool)$automation->is_custom)->toBeTrue()
        ->and((bool)$automation->status)->toBeTrue();
});

it('returns a field error when creating a rule without an event', function(array $data): void {
    $this->actingAs(User::factory()->superUser()->create(), 'igniter-admin')
        ->post(route('igniter.automation.automations', ['slug' => 'create']), [
            'AutomationRule' => $data,
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ])
        ->assertStatus(406)
        ->assertJsonPath('X_IGNITER_ERROR_FIELDS.event_class.0', fn($message): bool => filled($message));

    expect(AutomationRule::where('is_custom', true)->exists())->toBeFalse();
})->with([
    'empty event' => [['event_class' => '']],
    'no event' => [['name' => 'No event']],
]);

function automationEditorRequest(AutomationRule $automation, string $handler, array $editorData = [], array $extra = []): TestResponse
{
    $url = route('igniter.automation.automations', ['slug' => 'edit/'.$automation->getKey()]);

    return test()->actingAs(User::factory()->superUser()->create(), 'igniter-admin')
        ->post($url, array_merge([
            'AutomationRule' => [
                'name' => $automation->name,
                'code' => $automation->code,
                'status' => 1,
                'automation_editor' => array_merge(['_loaded' => 1], $editorData),
            ],
        ], $extra), [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => $handler,
        ]);
}

function createOrderPlacedRule(): AutomationRule
{
    return AutomationRule::create([
        'name' => 'Large orders',
        'code' => 'large_orders',
        'event_class' => OrderPlaced::class,
        'is_custom' => 1,
        'status' => 1,
    ]);
}

it('renders the automation editor on the edit page', function(): void {
    $automation = createOrderPlacedRule();
    RuleCondition::create([
        'automation_rule_id' => $automation->getKey(),
        'class_name' => OrderAttribute::class,
        'options' => [['attribute' => 'order_type', 'operator' => 'is', 'value' => 'delivery']],
        'priority' => 0,
    ]);

    $this->actingAs(User::factory()->superUser()->create(), 'igniter-admin')
        ->get(route('igniter.automation.automations', ['slug' => 'edit/'.$automation->getKey()]))
        ->assertOk()
        ->assertSee('data-control="automationeditor"', false)
        ->assertSee(OrderAttribute::class.'::order_type', false)
        ->assertSee('delivery');
});

it('saves conditions and actions from the automation editor with the rule', function(): void {
    $automation = createOrderPlacedRule();
    $staffGroup = UserGroup::factory()->create();

    automationEditorRequest($automation, 'onSave', [
        'match_type' => 'any',
        'conditions' => [
            'newa' => ['id' => '', 'subject' => OrderAttribute::class.'::order_type', 'operator' => 'in', 'value' => ['delivery']],
            'newb' => ['id' => '', 'subject' => OrderAttribute::class.'::total_items', 'operator' => 'greater', 'value' => '2'],
        ],
        'actions' => [
            'newc' => ['class_name' => AssignToGroup::class, 'options' => ['staff_group_id' => $staffGroup->getKey()]],
        ],
    ])->assertOk();

    $automation = AutomationRule::find($automation->getKey());
    $conditions = $automation->conditions->sortBy('priority')->values();
    $actions = $automation->actions;

    expect($automation->config_data['condition_match_type'])->toBe('any')
        ->and($conditions)->toHaveCount(2)
        ->and($conditions[0]->options)->toBe([['attribute' => 'order_type', 'operator' => 'in', 'value' => ['delivery']]])
        ->and($conditions[0]->priority)->toBe(0)
        ->and($conditions[1]->options[0]['attribute'])->toBe('total_items')
        ->and($conditions[1]->priority)->toBe(1)
        ->and($actions)->toHaveCount(1)
        ->and($actions[0]->class_name)->toBe(AssignToGroup::class)
        ->and((int)$actions[0]->options['staff_group_id'])->toBe($staffGroup->getKey());
});

it('updates, reorders and removes existing conditions and actions', function(): void {
    $automation = createOrderPlacedRule();
    $staffGroup = UserGroup::factory()->create();
    $first = RuleCondition::create([
        'automation_rule_id' => $automation->getKey(),
        'class_name' => OrderAttribute::class,
        'options' => [['attribute' => 'order_type', 'operator' => 'is', 'value' => 'delivery']],
        'priority' => 0,
    ]);
    $second = RuleCondition::create([
        'automation_rule_id' => $automation->getKey(),
        'class_name' => OrderAttribute::class,
        'options' => [['attribute' => 'email', 'operator' => 'contains', 'value' => 'example.com']],
        'priority' => 1,
    ]);
    $removedAction = RuleAction::create([
        'automation_rule_id' => $automation->getKey(),
        'class_name' => AssignToGroup::class,
        'options' => ['staff_group_id' => $staffGroup->getKey()],
        'priority' => 0,
    ]);
    $keptAction = RuleAction::create([
        'automation_rule_id' => $automation->getKey(),
        'class_name' => AssignToGroup::class,
        'options' => ['staff_group_id' => $staffGroup->getKey()],
        'priority' => 1,
    ]);

    automationEditorRequest($automation, 'onSave', [
        'match_type' => 'all',
        'conditions' => [
            $second->getKey() => ['id' => $second->getKey(), 'subject' => OrderAttribute::class.'::email', 'operator' => 'is', 'value' => 'a@example.com'],
        ],
        'actions' => [
            $keptAction->getKey() => ['class_name' => AssignToGroup::class, 'options' => ['staff_group_id' => $staffGroup->getKey()]],
        ],
    ])->assertOk();

    $second = RuleCondition::find($second->getKey());

    expect(RuleCondition::find($first->getKey()))->toBeNull()
        ->and($second->priority)->toBe(0)
        ->and($second->options[0])->toBe(['attribute' => 'email', 'operator' => 'is', 'value' => 'a@example.com'])
        ->and(RuleAction::find($removedAction->getKey()))->toBeNull()
        ->and(RuleAction::find($keptAction->getKey())->priority)->toBe(0);
});

it('removes all conditions and actions when none are posted', function(): void {
    $automation = createOrderPlacedRule();
    RuleCondition::create([
        'automation_rule_id' => $automation->getKey(),
        'class_name' => OrderAttribute::class,
        'options' => [['attribute' => 'order_type', 'operator' => 'is', 'value' => 'delivery']],
    ]);

    automationEditorRequest($automation, 'onSave')->assertOk();

    expect(RuleCondition::where('automation_rule_id', $automation->getKey())->count())->toBe(0);
});

it('keeps conditions and actions when the automation editor is not posted', function(): void {
    $automation = createOrderPlacedRule();
    RuleCondition::create([
        'automation_rule_id' => $automation->getKey(),
        'class_name' => OrderAttribute::class,
        'options' => [['attribute' => 'order_type', 'operator' => 'is', 'value' => 'delivery']],
    ]);

    $this->actingAs(User::factory()->superUser()->create(), 'igniter-admin')
        ->post(route('igniter.automation.automations', ['slug' => 'edit/'.$automation->getKey()]), [
            'AutomationRule' => ['name' => 'Renamed rule'],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(RuleCondition::where('automation_rule_id', $automation->getKey())->count())->toBe(1);
});

it('rejects conditions with an attribute or operator that is not available', function(array $condition, string $errorField): void {
    $automation = createOrderPlacedRule();

    $response = automationEditorRequest($automation, 'onSave', [
        'conditions' => ['newa' => $condition],
    ]);

    expect($response->json('X_IGNITER_ERROR_FIELDS'))->toHaveKey('automation_editor.conditions.newa.'.$errorField)
        ->and(RuleCondition::where('automation_rule_id', $automation->getKey())->count())->toBe(0);
})->with([
    'unknown attribute' => [['subject' => OrderAttribute::class.'::unknown', 'operator' => 'is', 'value' => '1'], 'subject'],
    'unknown operator' => [['subject' => OrderAttribute::class.'::email', 'operator' => 'nope', 'value' => '1'], 'operator'],
]);

it('appends a new action card from the action picker', function(): void {
    $automation = createOrderPlacedRule();

    $response = automationEditorRequest($automation, 'formAutomationEditor::onAddAction', extra: [
        'actionClass' => AssignToGroup::class,
    ]);

    $html = collect($response->json())->first(fn($value, $key): bool => str_starts_with((string)$key, '@#'));

    expect($html)->toContain('data-automation-action')
        ->toContain('[class_name]" value="'.e(AssignToGroup::class).'"')
        ->toContain('[options][staff_group_id]');
});

it('refuses to add an action that is not available for the event', function(): void {
    $automation = AutomationRule::create([
        'name' => 'New customers',
        'code' => 'new_customers',
        'event_class' => CustomerRegistered::class,
        'is_custom' => 1,
        'status' => 1,
    ]);

    $response = automationEditorRequest($automation, 'formAutomationEditor::onAddAction', extra: [
        'actionClass' => AssignToGroup::class,
    ]);

    expect($response->getContent())->toContain(lang('igniter.automation::default.alert_action_not_found'));
});

it('copies a rule from the list and the edit page and opens the copy', function(string $slug, string $handler): void {
    $automation = createOrderPlacedRule();
    RuleCondition::create([
        'automation_rule_id' => $automation->getKey(),
        'class_name' => OrderAttribute::class,
        'options' => [['attribute' => 'order_type', 'operator' => 'is', 'value' => 'delivery']],
    ]);

    $response = $this->actingAs(User::factory()->superUser()->create(), 'igniter-admin')
        ->post(route('igniter.automation.automations', ['slug' => str_replace('{id}', (string)$automation->getKey(), $slug)]), [
            'recordId' => $automation->getKey(),
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => $handler,
        ]);

    $copy = AutomationRule::where('code', 'large_orders_copy')->first();

    expect($copy)->not->toBeNull()
        ->and((bool)$copy->status)->toBeFalse()
        ->and(RuleCondition::where('automation_rule_id', $copy->getKey())->count())->toBe(1)
        ->and($response->json('X_IGNITER_REDIRECT'))->toEndWith('/automations/edit/'.$copy->getKey());
})->with([
    'list row' => ['', 'onCopy'],
    'edit page' => ['edit/{id}', 'onCopy'],
]);

it('shows an error when copying a rule that does not exist', function(): void {
    $response = $this->actingAs(User::factory()->superUser()->create(), 'igniter-admin')
        ->post(route('igniter.automation.automations'), ['recordId' => 999999], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onCopy',
        ]);

    expect($response->getContent())->toContain('999999')
        ->and(AutomationRule::where('code', 'like', '%_copy')->count())->toBe(0);
});
