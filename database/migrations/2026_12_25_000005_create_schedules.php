<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every schedule has its own classes, see docs/decisions/0012. A schedule can
 * be wrong in every way that the validator knows, but each class has to make
 * sense by itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->string('name');
            // Invented for development, not a schedule of IPB.
            $table->boolean('synthetic')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('class_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->index()->constrained()->restrictOnDelete();
            $table->string('kind');
            // SKS of this kind of class, not of the whole course.
            $table->unsignedSmallInteger('units')->nullable();
            $table->unsignedSmallInteger('minutes');
            $table->unsignedSmallInteger('size')->nullable();
            // Empty for every type.
            $table->jsonb('room_types')->default('[]');
            $table->string('delivery');
            // A bit for each week, see App\Validation\Weeks.
            $table->unsignedInteger('weeks');
            // Empty until someone plans it.
            $table->unsignedSmallInteger('day')->nullable();
            $table->unsignedSmallInteger('start_minute')->nullable();
            $table->foreignId('room_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->foreignId('zone_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('class_session_group', function (Blueprint $table) {
            $table->foreignId('class_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_group_id')->index()->constrained()->restrictOnDelete();
            $table->primary(['class_session_id', 'student_group_id']);
        });

        Schema::create('class_session_lecturer', function (Blueprint $table) {
            $table->foreignId('class_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lecturer_id')->index()->constrained()->restrictOnDelete();
            // Only for lecturers who divide the weeks.
            $table->unsignedInteger('weeks')->nullable();
            $table->primary(['class_session_id', 'lecturer_id']);
        });

        Schema::create('class_session_facility', function (Blueprint $table) {
            $table->foreignId('class_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('facility_id')->index()->constrained()->restrictOnDelete();
            $table->primary(['class_session_id', 'facility_id']);
        });

        DB::statement('create unique index schedules_name_unique on schedules (term_id, lower(name))');

        foreach ([
            'length' => 'minutes > 0',
            'weeks' => 'weeks > 0',
            // Both or neither.
            'time' => 'num_nulls(day, start_minute) in (0, 2)',
            'day' => 'day between 1 and 7',
            'start' => 'start_minute >= 0 and start_minute + minutes <= 1440',
            // Without a room is fine while nobody has chosen one yet.
            'place' => "(delivery = 'on_site' and zone_id is null) or (delivery = 'field' and zone_id is not null and room_id is null) "
                ."or (delivery = 'online' and room_id is null and zone_id is null)",
        ] as $name => $check) {
            DB::statement("alter table class_sessions add constraint class_sessions_{$name} check ({$check})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('class_session_facility');
        Schema::dropIfExists('class_session_lecturer');
        Schema::dropIfExists('class_session_group');
        Schema::dropIfExists('class_sessions');
        Schema::dropIfExists('schedules');
    }
};
