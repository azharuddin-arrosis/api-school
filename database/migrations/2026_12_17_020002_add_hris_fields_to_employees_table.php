<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignUuid('position_id')->nullable()->after('employment_status')->constrained('positions')->nullOnDelete();
            $table->foreignUuid('unit_id')->nullable()->after('position_id')->constrained('units')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->after('unit_id')->constrained('users')->nullOnDelete();
            $table->string('phone', 30)->nullable()->after('user_id');
            $table->string('email', 150)->nullable()->after('phone');
            $table->date('join_date')->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('position_id');
            $table->dropConstrainedForeignId('unit_id');
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['phone', 'email', 'join_date']);
        });
    }
};
