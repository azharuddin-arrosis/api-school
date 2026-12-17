<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->string('npsn', 30)->nullable()->after('principal_name');
            $table->string('sk_operasional_number', 100)->nullable()->after('npsn');
            $table->date('sk_operasional_date')->nullable()->after('sk_operasional_number');
            $table->string('accreditation', 10)->nullable()->after('sk_operasional_date');
            $table->string('penyelenggara')->nullable()->after('accreditation');
            $table->text('address')->nullable()->after('penyelenggara');
        });
    }

    public function down(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->dropColumn([
                'npsn',
                'sk_operasional_number',
                'sk_operasional_date',
                'accreditation',
                'penyelenggara',
                'address',
            ]);
        });
    }
};
