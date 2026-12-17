<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table) {
            if (! Schema::hasColumn('ppdb_waves', 'custom_requirements')) {
                $table->json('custom_requirements')->nullable()->after('supporting_documents');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table) {
            if (Schema::hasColumn('ppdb_waves', 'custom_requirements')) {
                $table->dropColumn('custom_requirements');
            }
        });
    }
};
