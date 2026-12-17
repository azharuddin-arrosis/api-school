<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_tariffs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('unit_id')->constrained('units')->cascadeOnDelete();
            $table->foreignUuid('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->unsignedTinyInteger('grade_level')->nullable();
            $table->foreignUuid('ppdb_wave_id')->nullable()->constrained('ppdb_waves')->nullOnDelete();
            $table->string('code', 40);
            $table->string('name', 150);
            $table->string('fee_type', 30);
            $table->decimal('amount', 15, 2);
            $table->string('billing_cycle', 20)->default('MONTHLY');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletes();

            $table->index(['unit_id', 'fee_type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_tariffs');
    }
};
