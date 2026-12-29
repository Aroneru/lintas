<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->date('starts_on');
            $table->date('midterm_from');
            $table->date('midterm_until');
            $table->date('finals_from');
            $table->date('finals_until');
            $table->timestamps();
        });

        DB::statement(
            'alter table terms add constraint terms_dates_in_order check '
            .'(starts_on < midterm_from and midterm_from <= midterm_until and midterm_until < finals_from and finals_from <= finals_until)',
        );

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('name');
            // The day on which its classes meet instead.
            $table->date('replaced_on')->nullable();
            $table->timestamps();
            $table->unique(['term_id', 'date']);
            $table->unique(['term_id', 'replaced_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('terms');
    }
};
