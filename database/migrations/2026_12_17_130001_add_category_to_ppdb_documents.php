<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('ppdb_documents', 'category')) {
                $table->string('category', 30)->nullable()->default('REQUIRED')->after('doc_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_documents', function (Blueprint $table) {
            if (Schema::hasColumn('ppdb_documents', 'category')) {
                $table->dropColumn('category');
            }
        });
    }
};
