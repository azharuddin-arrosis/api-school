<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nip', 50)->nullable()->unique();
            $table->string('nuptk', 50)->nullable();
            $table->string('full_name');
            $table->string('category', 30)->default('TEACHER'); // TEACHER, STAFF
            $table->string('employment_status', 30)->default('PERMANENT'); // PERMANENT, CONTRACT, HONORARY
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
