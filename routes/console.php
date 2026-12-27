<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('reminders:plan')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('ledger:check')->dailyAt('03:30')->onOneServer();
Schedule::command('queue:prune-failed --hours=720')->daily();
