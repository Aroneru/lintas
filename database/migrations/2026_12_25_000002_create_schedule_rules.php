<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What schedules have to follow. There is always one row. Where the starting
 * values come from is in docs/research/06-questions.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_rules', function (Blueprint $table) {
            $table->id();
            $table->jsonb('days')->default('[1, 2, 3, 4, 5, 6]');
            $table->string('opens', 5)->default('07:00');
            $table->string('closes', 5)->default('18:00');
            $table->unsignedSmallInteger('lecture_minutes')->default(50);
            $table->unsignedSmallInteger('practical_minutes')->default(100);
            $table->unsignedSmallInteger('recitation_minutes')->default(50);
            $table->jsonb('breaks')->default(json_encode([
                ['name' => 'Istirahat siang', 'days' => [1, 2, 3, 4, 6], 'from' => '12:00', 'until' => '13:00', 'active' => true],
                ['name' => 'Salat Jumat', 'days' => [5], 'from' => '11:30', 'until' => '13:00', 'active' => true],
            ], JSON_THROW_ON_ERROR));
            $table->unsignedSmallInteger('longest_walk')->default(20);
            $table->timestamps();
        });

        DB::table('schedule_rules')->insert(['created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_rules');
    }
};
