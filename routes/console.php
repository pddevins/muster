<?php

use Illuminate\Support\Facades\Schedule;

// Runs under the muster-scheduler systemd user service (php artisan schedule:work).

Schedule::command('muster:alerts')->everyFiveMinutes()->withoutOverlapping(10);

if ($at = config('muster.ntfy.digest_at')) {
    Schedule::command('muster:digest')->dailyAt($at)->timezone(config('muster.timezone'))->withoutOverlapping(10);
}
