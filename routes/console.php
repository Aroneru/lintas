<?php

use Illuminate\Support\Facades\Schedule;

// Removes change log entries after the time set in config/activitylog.php.
Schedule::command('activitylog:clean', ['--force' => true])->daily();
