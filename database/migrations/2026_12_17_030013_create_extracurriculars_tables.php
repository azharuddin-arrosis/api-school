<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extracurriculars', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('unit_id')->constrained('units')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name', 150);
            $table->unsignedTinyInteger('schedule_day')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletes();
        });

        Schema::create('employee_extracurriculars', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('extracurricular_id')->constrained('extracurriculars')->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignUuid('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->string('role', 30)->default('PEMBINA');
            $table->string('honor_type', 20)->default('PER_SESSION');
            $table->decimal('honor_amount', 15, 2)->default(0);
            $table->timestamps();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletes();
        });

        Schema::create('extracurricular_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('extracurricular_id')->constrained('extracurriculars')->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('session_date');
            $table->string('topic', 255)->nullable();
            $table->string('status', 20)->default('HELD');
            $table->timestamps();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletes();
        });

        Schema::create('student_extracurriculars', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('extracurricular_id')->constrained('extracurriculars')->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignUuid('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->string('grade', 10)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletes();
        });

        Schema::create('extracurricular_attendances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->constrained('extracurricular_sessions')->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('status', 20)->default('PRESENT');
            $table->timestamps();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extracurricular_attendances');
        Schema::dropIfExists('student_extracurriculars');
        Schema::dropIfExists('extracurricular_sessions');
        Schema::dropIfExists('employee_extracurriculars');
        Schema::dropIfExists('extracurriculars');
    }
};
