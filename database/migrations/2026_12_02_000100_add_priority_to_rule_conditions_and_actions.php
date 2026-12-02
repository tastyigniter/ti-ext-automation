<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('igniter_automation_rule_conditions', function(Blueprint $table): void {
            $table->unsignedInteger('priority')->default(0)->after('options');
        });

        Schema::table('igniter_automation_rule_actions', function(Blueprint $table): void {
            $table->unsignedInteger('priority')->default(0)->after('options');
        });
    }
};
