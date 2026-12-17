<?php

declare(strict_types=1);

namespace Igniter\Automation\Console;

use Igniter\Automation\Models\AutomationLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Clean up old records from the automation log.')]
#[Signature('automation:cleanup')]
class Cleanup extends Command
{
    public static $logTTL = 365 / 4;

    public function handle(): void
    {
        $this->comment('Cleaning old automation log...');
        $logTTL = now()->subDays(config('igniter-system.deleteOldRecordsDays', static::$logTTL))->format('Y-m-d H:i:s');

        $amountDeleted = AutomationLog::query()->where('created_at', '<', $logTTL)->delete();

        $this->info(sprintf('Deleted %s record(s) from the automation log.', $amountDeleted));
        $this->comment('All done!');
    }
}
