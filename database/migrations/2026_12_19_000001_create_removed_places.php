<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zones and buildings from OpenStreetMap that someone deleted in Lintas, so
 * that loading newer data doesn't bring them back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('removed_places', function (Blueprint $table) {
            $table->string('osm_id')->primary();
            $table->timestamp('removed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('removed_places');
    }
};
