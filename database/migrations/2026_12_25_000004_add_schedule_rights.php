<?php

use App\Actions\SyncRoles;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(SyncRoles::class)->handle();
    }
};
