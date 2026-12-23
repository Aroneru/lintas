<?php

use App\Academic\Import\PendingRoomFile;
use Illuminate\Support\Facades\Schedule;

// Removes change log entries after the time set in config/activitylog.php.
Schedule::command('activitylog:clean', ['--force' => true])->daily();

// Removes room files that someone uploaded but never saved or cancelled.
Schedule::call(PendingRoomFile::forgetOld(...))->name('forget-old-room-files')->hourly();
