<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Scheduler\Tasks\CleanupStalePayLater as CleanupStalePayLaterTask;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Manual run of the scheduler's stale pay-later cleanup. Use --dry-run to preview without cancelling.
 */
class CleanupStalePayLater extends Command
{
    protected $signature = 'payments:cleanup-pay-later
        {--days= : Only cancel registrations older than this many days}
        {--dry-run : Report what would be cancelled without changing any order}';

    protected $description = 'Cancel stale saved pay-later registrations that are still awaiting payment';

    public function handle(CleanupStalePayLaterTask $task): int
    {
        $rawDays = $this->option('days');
        $days = is_numeric($rawDays) ? max(1, (int) $rawDays) : null;
        $execute = !$this->option('dry-run');
        $deadline = CarbonImmutable::now()->addSeconds(max(
            1,
            (int) config('scheduler.cleanup_pay_later.time_budget_seconds'),
        ));
        $report = $task->cleanup($deadline, $execute, $days);

        if ($report['locked']) {
            $this->warn('Another stale pay-later cleanup run is in progress; skipping this one.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            '%s %d stale pay-later registration(s).',
            $report['dry_run'] ? 'Dry run: would cancel' : 'Cancelled',
            $report['cancelled'],
        ));

        if ($report['waiting'] > 0) {
            $this->warn("Time budget reached; {$report['waiting']} registration(s) wait for the next run.");
        }

        return self::SUCCESS;
    }
}
