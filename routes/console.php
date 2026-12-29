<?php

use App\Support\Table\PendingFile;
use Illuminate\Support\Facades\Schedule;

// Removes change log entries after the time set in config/activitylog.php.
Schedule::command('activitylog:clean', ['--force' => true])->daily();

// Removes files that someone uploaded but never saved or cancelled.
Schedule::call(PendingFile::forgetOld(...))->name('forget-old-files')->hourly();
