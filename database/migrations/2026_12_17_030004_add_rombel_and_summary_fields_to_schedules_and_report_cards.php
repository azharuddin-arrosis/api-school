<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->foreignUuid('academic_year_id')->nullable()->after('room_id')->constrained('academic_years')->nullOnDelete();
            $table->string('semester', 20)->nullable()->after('academic_year_id');
        });

        Schema::table('student_grades', function (Blueprint $table) {
            $table->text('teacher_summary')->nullable()->after('description');
        });

        Schema::table('report_cards', function (Blueprint $table) {
            if (! Schema::hasColumn('report_cards', 'classroom_id')) {
                $table->foreignUuid('classroom_id')->nullable()->after('student_id')->constrained('classrooms')->nullOnDelete();
            }
            $table->json('extracurricular_summary')->nullable()->after('pdf_url');
            $table->json('attendance_summary')->nullable()->after('extracurricular_summary');
            $table->text('homeroom_summary')->nullable()->after('attendance_summary');
        });
    }

    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->dropForeign(['academic_year_id']);
            $table->dropColumn(['academic_year_id', 'semester']);
        });

        Schema::table('student_grades', function (Blueprint $table) {
            $table->dropColumn(['teacher_summary']);
        });

        Schema::table('report_cards', function (Blueprint $table) {
            $table->dropColumn(['extracurricular_summary', 'attendance_summary', 'homeroom_summary']);
        });
    }
};
