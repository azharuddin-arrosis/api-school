<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ppdb_requirement_templates')) {
            Schema::create('ppdb_requirement_templates', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('unit_id')->nullable()->index();
                $table->string('name', 150);
                $table->text('description')->nullable();
                $table->json('required_documents')->nullable();
                $table->json('supporting_documents')->nullable();
                $table->boolean('is_active')->default(true);
                $table->uuid('created_by')->nullable();
                $table->uuid('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('unit_id')->references('id')->on('units')->nullOnDelete();
            });
        }

        Schema::table('ppdb_waves', function (Blueprint $table) {
            if (! Schema::hasColumn('ppdb_waves', 'requirement_template_id')) {
                $table->uuid('requirement_template_id')->nullable()->after('academic_year_id');
            }
            if (! Schema::hasColumn('ppdb_waves', 'supporting_documents')) {
                $table->json('supporting_documents')->nullable()->after('required_documents');
            }
            if (! Schema::hasColumn('ppdb_waves', 'require_verification_for_exam_card')) {
                $table->boolean('require_verification_for_exam_card')->default(false)->after('requires_test');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table) {
            $columns = array_filter([
                'requirement_template_id',
                'supporting_documents',
                'require_verification_for_exam_card',
            ], fn (string $col) => Schema::hasColumn('ppdb_waves', $col));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });

        Schema::dropIfExists('ppdb_requirement_templates');
    }
};
