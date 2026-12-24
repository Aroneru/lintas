<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The ways between zones, calculated from OpenStreetMap by "php artisan
 * lintas:travel-times" and shared under the ODbL. How many minutes they take
 * follows from the settings, see docs/decisions/0004.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Where the ways from and to a zone start and end.
        Schema::create('travel_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zone_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('building_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->geometry('location', 'point', 4326);
            $table->timestamp('map_date')->nullable();
            $table->timestamp('calculated_at');
        });

        Schema::create('travel_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_zone_id')->constrained('zones')->cascadeOnDelete();
            $table->foreignId('to_zone_id')->index()->constrained('zones')->cascadeOnDelete();
            $table->string('network');
            $table->jsonb('steps');
            $table->jsonb('lines');

            $table->unique(['from_zone_id', 'to_zone_id', 'network']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_routes');
        Schema::dropIfExists('travel_points');
    }
};
