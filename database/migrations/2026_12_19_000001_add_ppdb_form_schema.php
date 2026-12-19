<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['ppdb_requirement_templates', 'ppdb_waves'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->json('form_sections')->nullable());
        }
        Schema::table('ppdb_applicants', fn (Blueprint $table) => $table->json('form_answers')->nullable());
    }

    public function down(): void
    {
        Schema::table('ppdb_applicants', fn (Blueprint $table) => $table->dropColumn('form_answers'));
        foreach (['ppdb_requirement_templates', 'ppdb_waves'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('form_sections'));
        }
    }
};
