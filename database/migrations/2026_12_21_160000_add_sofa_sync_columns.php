<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Columns for the SOFA sync (App\Services\Sofa\SofaSync):
 *
 * - `source` records where a row's data comes from: `seeder`, `sofa` or `manual`
 *   (created or changed in the admin panel). The sync never overwrites `manual` rows.
 *   Existing rows start as `seeder`, because the seeders have overwritten them on
 *   every deployment so far.
 * - `is_active` on major versions: only active majors are ever targeted. The sync
 *   creates new majors inactive, an admin approves them. Existing majors stay active.
 */
return new class extends Migration
{
    private const TABLES = ['major_operating_systems', 'minor_operating_systems', 'hardware_models'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('source', 16)->default('seeder');
            });
        }

        Schema::table('major_operating_systems', function (Blueprint $table) {
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('major_operating_systems', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('source');
            });
        }
    }
};
