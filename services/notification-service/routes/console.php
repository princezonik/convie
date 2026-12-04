<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('notifications:retry')->everyFiveMinutes()->withoutOverlapping();
