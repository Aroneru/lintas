<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Buildings without a name in OpenStreetMap get an invented one from
 * data/seed/building_names.csv, such as "Gedung Fiktif A". People can't
 * recognise a building by it, so it doesn't count as a name for that.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buildings', function (Blueprint $table) {
            $table->boolean('name_invented')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('buildings', function (Blueprint $table) {
            $table->dropColumn('name_invented');
        });
    }
};
