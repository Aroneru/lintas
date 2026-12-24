<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->index()->constrained()->cascadeOnDelete();
            $table->string('status');
            $table->unsignedSmallInteger('progress')->default(0);
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            // Changes together with anything that could change the result.
            $table->string('facts_version')->nullable();
            // The rules at that moment.
            $table->jsonb('rules')->nullable();
            $table->jsonb('summary')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_violations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_id')->constrained()->cascadeOnDelete();
            $table->string('rule');
            $table->string('level');
            $table->foreignId('first_class_id')->nullable()->index()->constrained('class_sessions')->nullOnDelete();
            $table->foreignId('second_class_id')->nullable()->index()->constrained('class_sessions')->nullOnDelete();
            $table->foreignId('from_zone_id')->nullable()->constrained('zones')->nullOnDelete();
            $table->foreignId('to_zone_id')->nullable()->constrained('zones')->nullOnDelete();
            $table->unsignedInteger('weeks');
            // In minutes, for people who go from one class to the next.
            $table->unsignedSmallInteger('gap')->nullable();
            $table->unsignedSmallInteger('trip')->nullable();
            $table->unsignedSmallInteger('buffer')->nullable();
            $table->unsignedSmallInteger('shortfall')->nullable();
            // What the audit looked at, so the explanation stays true when
            // someone changes a class. Lecturers only as numbers.
            $table->jsonb('details');
            $table->text('search');

            $table->index(['audit_id', 'rule']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_violations');
        Schema::dropIfExists('audits');
    }
};
