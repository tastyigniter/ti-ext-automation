<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Each rule condition record now holds exactly one attribute/operator/value row.
 * Records holding several rows are split into one record per row, and every
 * condition and action is given a priority that preserves its current order.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('igniter_automation_rules')->orderBy('id')->pluck('id')->each(function($ruleId): void {
            $this->splitConditions($ruleId);
            $this->prioritiseActions($ruleId);
        });
    }

    protected function splitConditions($ruleId): void
    {
        $priority = 0;
        $conditions = DB::table('igniter_automation_rule_conditions')
            ->where('automation_rule_id', $ruleId)
            ->orderBy('id')
            ->get();

        foreach ($conditions as $condition) {
            $rows = json_decode((string)$condition->options, true);
            $rows = is_array($rows) ? array_values(array_filter($rows, is_array(...))) : [];

            if ($rows === []) {
                DB::table('igniter_automation_rule_conditions')
                    ->where('id', $condition->id)
                    ->update(['priority' => $priority++]);

                continue;
            }

            usort($rows, fn(array $a, array $b): int => (int)($a['priority'] ?? 0) <=> (int)($b['priority'] ?? 0));

            foreach ($rows as $index => $row) {
                unset($row['priority']);
                $values = [
                    'options' => json_encode([$row]),
                    'priority' => $priority++,
                ];

                if ($index === 0) {
                    DB::table('igniter_automation_rule_conditions')->where('id', $condition->id)->update($values);

                    continue;
                }

                DB::table('igniter_automation_rule_conditions')->insert($values + [
                    'automation_rule_id' => $condition->automation_rule_id,
                    'class_name' => $condition->class_name,
                    'created_at' => $condition->created_at,
                    'updated_at' => $condition->updated_at,
                ]);
            }
        }
    }

    protected function prioritiseActions($ruleId): void
    {
        DB::table('igniter_automation_rule_actions')
            ->where('automation_rule_id', $ruleId)
            ->orderBy('id')
            ->pluck('id')
            ->each(function($actionId, $index): void {
                DB::table('igniter_automation_rule_actions')->where('id', $actionId)->update(['priority' => $index]);
            });
    }
};
