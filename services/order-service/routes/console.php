<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('orders:expire')->everyMinute()->withoutOverlapping();
Schedule::command('orders:auto-confirm')->dailyAt('03:00')->withoutOverlapping();
