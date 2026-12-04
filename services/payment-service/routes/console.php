<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping();
