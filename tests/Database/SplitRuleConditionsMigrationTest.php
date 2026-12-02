<?php

declare(strict_types=1);

namespace Igniter\Automation\Tests\Database;

use Illuminate\Support\Facades\DB;

it('splits multi-row conditions into one record per row and sets priorities', function(): void {
    $ruleId = DB::table('igniter_automation_rules')->insertGetId([
        'name' => 'Legacy rule',
        'code' => 'legacy_rule',
        'description' => '',
        'event_class' => 'SomeEvent',
        'config_data' => json_encode(['condition_match_type' => 'any']),
        'is_custom' => 1,
        'status' => 1,
    ]);

    $multiRowId = DB::table('igniter_automation_rule_conditions')->insertGetId([
        'automation_rule_id' => $ruleId,
        'class_name' => 'OrderAttribute',
        'options' => json_encode([
            ['priority' => 1, 'attribute' => 'total_items', 'operator' => 'greater', 'value' => '2'],
            ['priority' => 0, 'attribute' => 'order_type', 'operator' => 'is', 'value' => 'delivery'],
        ]),
    ]);
    $plainId = DB::table('igniter_automation_rule_conditions')->insertGetId([
        'automation_rule_id' => $ruleId,
        'class_name' => 'PlainCondition',
        'options' => json_encode([]),
    ]);
    $actionIds = [
        DB::table('igniter_automation_rule_actions')->insertGetId(['automation_rule_id' => $ruleId, 'class_name' => 'A', 'options' => '[]']),
        DB::table('igniter_automation_rule_actions')->insertGetId(['automation_rule_id' => $ruleId, 'class_name' => 'B', 'options' => '[]']),
    ];

    (require __DIR__.'/../../database/migrations/2026_12_02_000200_split_rule_conditions_into_single_rows.php')->up();

    $conditions = DB::table('igniter_automation_rule_conditions')
        ->where('automation_rule_id', $ruleId)
        ->orderBy('priority')
        ->get();

    expect($conditions)->toHaveCount(3)
        ->and($conditions[0]->id)->toBe($multiRowId)
        ->and(json_decode($conditions[0]->options, true))->toBe([['attribute' => 'order_type', 'operator' => 'is', 'value' => 'delivery']])
        ->and($conditions[1]->class_name)->toBe('OrderAttribute')
        ->and(json_decode($conditions[1]->options, true))->toBe([['attribute' => 'total_items', 'operator' => 'greater', 'value' => '2']])
        ->and($conditions[2]->id)->toBe($plainId)
        ->and($conditions->pluck('priority')->all())->toBe([0, 1, 2])
        ->and(DB::table('igniter_automation_rule_actions')->whereIn('id', $actionIds)->orderBy('id')->pluck('priority')->all())->toBe([0, 1]);
});
