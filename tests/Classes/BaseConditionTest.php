<?php

declare(strict_types=1);

namespace Igniter\Automation\Tests\Classes;

use Igniter\Automation\Classes\BaseCondition;
use Igniter\Flame\Database\Model;
use Igniter\System\Classes\ExtensionManager;
use Mockery;

it('initialises config data', function(): void {
    $model = Mockery::mock(Model::class);
    $condition = new class($model) extends BaseCondition
    {
        public function getModel(): ?Model
        {
            return $this->model;
        }
    };

    expect($condition->getModel())->toBe($model);
});

it('defines a name and description', function(): void {
    $condition = new class extends BaseCondition {};

    expect($condition->conditionDetails())->toHaveKeys(['name', 'description']);
});

it('checks condition', function(): void {
    $condition = new class extends BaseCondition {};

    $params = [];

    expect($condition->isTrue($params))->toBeFalse();
});

it('skips invalid condition classes and continues processing', function(): void {
    $extensionManager = Mockery::mock(ExtensionManager::class);
    $extensionManager->shouldReceive('getRegistrationMethodValues')->with('registerAutomationRules')->andReturn([
        [
            'conditions' => [
                'NonExistent\Class\Name',
            ],
        ],
    ])->once();
    app()->instance(ExtensionManager::class, $extensionManager);

    BaseCondition::findConditions();
});

it('supports every event group unless it declares its own', function(): void {
    $condition = new class extends BaseCondition {};
    $orderCondition = new class extends BaseCondition
    {
        public function eventGroups(): array
        {
            return ['order'];
        }
    };

    expect($condition->eventGroups())->toBe([])
        ->and($condition->supportsEventGroup('customer'))->toBeTrue()
        ->and($orderCondition->supportsEventGroup('order'))->toBeTrue()
        ->and($orderCondition->supportsEventGroup('customer'))->toBeFalse()
        ->and($orderCondition->supportsEventGroup(null))->toBeTrue();
});

it('returns the condition name and description', function(): void {
    $condition = new class extends BaseCondition {};

    expect($condition->getConditionName())->toBe('Condition')
        ->and($condition->getConditionDescription())->toBe('Condition description');
});
