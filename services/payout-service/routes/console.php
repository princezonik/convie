<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('payouts:release')->hourly()->withoutOverlapping();
Schedule::command('payouts:run')->weeklyOn(1, '09:00')->timezone('Africa/Lagos')->withoutOverlapping();
