<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_role_assignments', function (Blueprint $table) {
            $table->string('assignment_type', 20)->default('MAIN')->after('role_id');
            $table->index(['user_id', 'assignment_type']);
        });
    }

    public function down(): void
    {
        Schema::table('user_role_assignments', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'assignment_type']);
            $table->dropColumn('assignment_type');
        });
    }
};
