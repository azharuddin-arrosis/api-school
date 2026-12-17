<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_applicants', function (Blueprint $table) {
            if (! Schema::hasColumn('ppdb_applicants', 'gender')) {
                $table->string('gender', 10)->nullable()->after('origin_school');
            }
            if (! Schema::hasColumn('ppdb_applicants', 'birth_place')) {
                $table->string('birth_place', 100)->nullable()->after('gender');
            }
            if (! Schema::hasColumn('ppdb_applicants', 'birth_date')) {
                $table->date('birth_date')->nullable()->after('birth_place');
            }
            if (! Schema::hasColumn('ppdb_applicants', 'address')) {
                $table->text('address')->nullable()->after('birth_date');
            }
            if (! Schema::hasColumn('ppdb_applicants', 'parent_name')) {
                $table->string('parent_name', 150)->nullable()->after('address');
            }
            if (! Schema::hasColumn('ppdb_applicants', 'parent_phone')) {
                $table->string('parent_phone', 30)->nullable()->after('parent_name');
            }
            if (! Schema::hasColumn('ppdb_applicants', 'test_number')) {
                $table->string('test_number', 60)->nullable()->after('test_score');
            }
            if (! Schema::hasColumn('ppdb_applicants', 'test_schedule')) {
                $table->dateTime('test_schedule')->nullable()->after('test_number');
            }
            if (! Schema::hasColumn('ppdb_applicants', 'test_location')) {
                $table->string('test_location', 150)->nullable()->after('test_schedule');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_applicants', function (Blueprint $table) {
            $columns = array_filter([
                'gender',
                'birth_place',
                'birth_date',
                'address',
                'parent_name',
                'parent_phone',
                'test_number',
                'test_schedule',
                'test_location',
            ], fn (string $col) => Schema::hasColumn('ppdb_applicants', $col));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
