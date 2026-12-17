<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table) {
            $table->string('wave_type', 20)->default('REGULAR')->after('name');
            $table->text('description')->nullable()->after('wave_type');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->string('entry_type', 30)->default('PPDB_REGULAR')->after('status');
            $table->string('origin_school', 255)->nullable()->after('entry_type');
            $table->string('mutation_letter_no', 100)->nullable()->after('origin_school');
            $table->date('mutation_date')->nullable()->after('mutation_letter_no');
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table) {
            $table->dropColumn(['wave_type', 'description']);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['entry_type', 'origin_school', 'mutation_letter_no', 'mutation_date']);
        });
    }
};
