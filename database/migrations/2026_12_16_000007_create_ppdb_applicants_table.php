<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppdb_applicants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('wave_id')->constrained('ppdb_waves')->cascadeOnDelete();
            $table->string('reg_no', 50)->unique();
            $table->string('full_name');
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('status', 30)->default('REGISTERED'); // REGISTERED, VERIFIED, ACCEPTED, REJECTED, CONVERTED
            $table->decimal('test_score', 5, 2)->nullable();
            $table->uuid('converted_student_id')->nullable();
            $table->timestamps();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppdb_applicants');
    }
};
