<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('workspace:send-due-reminders')->dailyAt('08:00');
