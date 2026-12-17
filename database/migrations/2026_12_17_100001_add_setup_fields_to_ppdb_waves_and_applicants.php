<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_waves', function (Blueprint $table) {
            $table->string('slug', 150)->nullable()->unique()->after('name');
            $table->decimal('registration_fee', 15, 2)->default(0)->after('end_date');
            $table->decimal('enrollment_fee', 15, 2)->default(0)->after('registration_fee');
            $table->boolean('requires_test')->default(true)->after('enrollment_fee');
            $table->json('required_documents')->nullable()->after('requires_test');
            $table->string('default_role', 40)->default('APPLICANT')->after('required_documents');
        });

        Schema::table('ppdb_applicants', function (Blueprint $table) {
            $table->foreignUuid('user_id')->nullable()->after('wave_id')->constrained('users')->nullOnDelete();
            $table->string('source', 20)->default('ONLINE')->after('phone');
            $table->string('origin_school', 255)->nullable()->after('source');
            $table->text('revision_notes')->nullable()->after('test_score');
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_applicants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['source', 'origin_school', 'revision_notes']);
        });

        Schema::table('ppdb_waves', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn([
                'slug',
                'registration_fee',
                'enrollment_fee',
                'requires_test',
                'required_documents',
                'default_role',
            ]);
        });
    }
};
