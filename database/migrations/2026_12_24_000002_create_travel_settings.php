<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How routes become minutes. There is always one row. Where the starting
 * values come from is in docs/research/04-travel-times.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travel_settings', function (Blueprint $table) {
            $table->id();
            $table->decimal('walk_kmh', 3, 1)->default(4);
            $table->unsignedSmallInteger('pickup_minutes')->default(5);
            $table->decimal('peak_minutes_per_km', 3, 1)->default(1.5);
            $table->unsignedSmallInteger('buffer_between')->default(5);
            $table->unsignedSmallInteger('buffer_within')->default(2);
            $table->unsignedSmallInteger('same_zone_minutes')->default(3);
            $table->jsonb('peak_days')->default('[1, 2, 3, 4, 5]');
            $table->jsonb('peak_periods')->default('[{"from": "06:30", "until": "08:30"}, {"from": "15:30", "until": "18:30"}]');
            $table->timestamps();
        });

        DB::table('travel_settings')->insert(['created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_settings');
    }
};
