<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rooms don't come from OpenStreetMap, so they have their own tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->index()->constrained()->restrictOnDelete();
            $table->string('code');
            $table->smallInteger('floor');
            $table->unsignedSmallInteger('capacity');
            $table->string('type');
            $table->string('step_free');
            $table->string('status');
            $table->string('managed_by')->nullable();
            $table->text('note')->nullable();
            $table->boolean('synthetic')->default(false);
            $table->timestamps();
        });

        // Other codes of the same room, such as ICCR105 for CCR 1.05.
        Schema::create('room_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->index()->constrained()->cascadeOnDelete();
            $table->string('code');
        });

        Schema::create('facilities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('facility_room', function (Blueprint $table) {
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('facility_id')->index()->constrained()->cascadeOnDelete();
            $table->primary(['room_id', 'facility_id']);
        });

        // Times when a room can't be used.
        Schema::create('room_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('reason');
            $table->timestamps();

            $table->index(['room_id', 'ends_at']);
        });

        // "cb 3" and "CB 3" are the same room.
        DB::statement('create unique index rooms_code_unique on rooms (upper(code))');
        DB::statement('create unique index room_aliases_code_unique on room_aliases (upper(code))');
        DB::statement('create unique index facilities_name_unique on facilities (lower(name))');
        DB::statement('alter table rooms add constraint rooms_capacity_positive check (capacity > 0)');
        DB::statement('alter table room_blocks add constraint room_blocks_end_after_start check (ends_at > starts_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('room_blocks');
        Schema::dropIfExists('facility_room');
        Schema::dropIfExists('facilities');
        Schema::dropIfExists('room_aliases');
        Schema::dropIfExists('rooms');
    }
};
