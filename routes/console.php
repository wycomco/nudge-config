<?php

use Illuminate\Support\Facades\Schedule;

// Daily sync of macOS versions and hardware models with the SOFA feed.
Schedule::command('nudge:sync-sofa')
    ->dailyAt(config('nudge.sofa.time'))
    ->when(fn () => (bool) config('nudge.sofa.enabled'))
    ->withoutOverlapping()
    ->onOneServer();
