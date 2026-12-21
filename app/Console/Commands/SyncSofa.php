<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\SofaSyncFailed;
use App\Services\Sofa\SofaSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

class SyncSofa extends Command
{
    protected $signature = 'nudge:sync-sofa
        {--dry-run : Show what would change without writing anything}
        {--force : Sync even if the feed has not changed since the last run}';

    protected $description = 'Sync macOS versions and hardware models with the SOFA feed';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        try {
            $result = (new SofaSync)->run(dryRun: $dryRun, force: (bool) $this->option('force'));
        } catch (Throwable $e) {
            $this->error("SOFA sync failed: {$e->getMessage()}");
            Log::error('SOFA sync failed', ['exception' => $e]);

            if (! $dryRun && Cache::add('sofa-sync:failure-mail-sent', true, now()->addDay())) {
                Notification::send(User::all(), new SofaSyncFailed($e->getMessage()));
            }

            return self::FAILURE;
        }

        Cache::forget('sofa-sync:failure-mail-sent');

        foreach ($result->changes as $change) {
            $this->line(($dryRun ? 'Would: ' : '').$change);
        }

        foreach ($result->differences as $difference) {
            $this->warn($difference);
        }

        foreach ($result->warnings as $warning) {
            $this->warn($warning);
        }

        $this->info($result->summary());

        return self::SUCCESS;
    }
}
