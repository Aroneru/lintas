<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Travel times that people entered: trips that they timed, and times that they
 * set by hand. Both count before what Lintas calculates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travel_runs', function (Blueprint $table) {
            $this->addWay($table);
            $table->timestampTz('started_at');
            $table->unsignedSmallInteger('minutes');
            $table->string('note')->nullable();

            $table->index(['from_zone_id', 'to_zone_id']);
        });

        Schema::create('travel_overrides', function (Blueprint $table) {
            $this->addWay($table);
            $table->unsignedSmallInteger('minutes');
            $table->unsignedSmallInteger('peak_minutes')->nullable();
            $table->string('reason');

            $table->unique(['from_zone_id', 'to_zone_id', 'mode']);
        });

        foreach (['travel_runs', 'travel_overrides'] as $table) {
            DB::statement("alter table {$table} add constraint {$table}_two_zones check (from_zone_id <> to_zone_id)");
            DB::statement("alter table {$table} add constraint {$table}_minutes_positive check (minutes > 0)");
        }
        DB::statement('alter table travel_overrides add constraint travel_overrides_peak_not_faster check (peak_minutes >= minutes)');
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_overrides');
        Schema::dropIfExists('travel_runs');
    }

    /**
     * From where to where, how, and who entered it.
     */
    private function addWay(Blueprint $table): void
    {
        $table->id();
        // Someone put work into these times, so the zones can't just disappear.
        $table->foreignId('from_zone_id')->constrained('zones')->restrictOnDelete();
        $table->foreignId('to_zone_id')->index()->constrained('zones')->restrictOnDelete();
        $table->string('mode');
        // Null when that account is gone.
        $table->foreignId('user_id')->nullable()->index()->constrained()->nullOnDelete();
        $table->timestamps();
    }
};
