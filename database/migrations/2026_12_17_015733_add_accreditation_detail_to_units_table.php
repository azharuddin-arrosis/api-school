<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->string('accreditation_number', 100)->nullable()->after('accreditation');
            $table->unsignedSmallInteger('accreditation_year')->nullable()->after('accreditation_number');
            $table->unique('npsn');
        });
    }

    public function down(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->dropUnique(['npsn']);
            $table->dropColumn(['accreditation_number', 'accreditation_year']);
        });
    }
};
