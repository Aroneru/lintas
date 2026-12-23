<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Places from OpenStreetMap, shared under the ODbL. Rooms and everything else
 * stay in other tables, see docs/decisions/0006-osm-data-license.md.
 *
 * Shapes are stored as latitude and longitude (SRID 4326).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('create extension if not exists postgis');

        Schema::create('campuses', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->unsignedSmallInteger('sort_order');
            $table->string('name');
            $table->string('region');
            $table->string('city');
            $table->string('address');
            $table->string('postal_code')->nullable();
            $table->decimal('official_area_ha', 6, 2)->nullable();
            $table->jsonb('main_units');
            $table->jsonb('current_use');
            $table->string('boundary_confidence');
            $table->string('source_url');
            $table->date('sourced_on');
            $table->geometry('shape', 'multipolygon', 4326)->spatialIndex();
            $table->string('shape_source');
            $table->timestamps();
        });

        Schema::create('zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->constrained()->restrictOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('osm_id')->nullable()->unique();
            $table->geometry('shape', 'multipolygon', 4326)->spatialIndex();
            $table->string('shape_source');
            $table->boolean('details_edited')->default(false);
            $table->timestamps();

            $table->unique(['campus_id', 'code']);
        });

        Schema::create('buildings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->constrained()->restrictOnDelete();
            $table->foreignId('zone_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('osm_id')->nullable()->unique();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->string('other_names')->nullable();
            $table->string('kind')->nullable();
            $table->unsignedSmallInteger('levels')->nullable();
            $table->geometry('shape', 'multipolygon', 4326)->spatialIndex();
            $table->string('shape_source');
            $table->boolean('details_edited')->default(false);
            $table->timestamps();

            $table->unique(['campus_id', 'code']);
        });

        // A gate between two campuses belongs to both.
        Schema::create('gates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->constrained()->cascadeOnDelete();
            $table->string('osm_id');
            $table->string('name')->nullable();
            $table->string('kind');
            $table->string('position');
            $table->geometry('location', 'point', 4326)->spatialIndex();
            $table->timestamps();

            $table->unique(['campus_id', 'osm_id']);
        });

        // Areas and "which zone is this in" give wrong answers for outlines
        // that cross themselves, so the database refuses them.
        foreach (['campuses', 'zones', 'buildings'] as $table) {
            DB::statement("alter table {$table} add constraint {$table}_shape_valid check (ST_IsValid(shape))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gates');
        Schema::dropIfExists('buildings');
        Schema::dropIfExists('zones');
        Schema::dropIfExists('campuses');
    }
};
