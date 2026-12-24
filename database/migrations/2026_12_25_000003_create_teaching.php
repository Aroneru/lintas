<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('name');
            $table->timestamps();
        });

        // "TPL A" has the practical groups "TPL A P1" and "TPL A P2".
        Schema::create('student_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('semester')->nullable();
            $table->string('name');
            $table->foreignId('parent_id')->nullable()->index()->constrained('student_groups')->nullOnDelete();
            $table->unsignedSmallInteger('size')->nullable();
            $table->timestamps();
        });

        Schema::create('lecturers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        // When a lecturer can't teach. There is no place for a reason, because
        // that is nobody else's business.
        Schema::create('lecturer_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lecturer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->index()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('day');
            $table->string('from', 5);
            $table->string('until', 5);
            $table->timestamps();
            $table->index(['lecturer_id', 'term_id']);
        });

        // "tpl a" and "TPL A" are the same group.
        DB::statement('create unique index courses_code_unique on courses (upper(code))');
        DB::statement('create unique index student_groups_name_unique on student_groups (term_id, semester, upper(name)) nulls not distinct');
        DB::statement('create unique index lecturers_code_unique on lecturers (upper(code))');
        DB::statement('alter table student_groups add constraint student_groups_not_its_own_parent check (parent_id <> id)');
        DB::statement('alter table lecturer_times add constraint lecturer_times_day check (day between 1 and 7)');
        DB::statement('alter table lecturer_times add constraint lecturer_times_end_after_start check ("until" > "from")');
    }

    public function down(): void
    {
        Schema::dropIfExists('lecturer_times');
        Schema::dropIfExists('lecturers');
        Schema::dropIfExists('student_groups');
        Schema::dropIfExists('courses');
    }
};
