<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('parent_id')->nullable()->index();
            $table->string('code', 100)->unique();
            $table->string('section', 80);
            $table->string('label', 120);
            $table->string('route', 180)->nullable();
            $table->json('web_routes')->nullable();
            $table->json('api_endpoints')->nullable();
            $table->string('icon', 80)->nullable();
            $table->string('permission_prefix', 100)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletes();
        });

        Schema::create('role_menus', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignUuid('menu_id')->constrained('menus')->cascadeOnDelete();
            $table->timestamps();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletes();
            $table->unique(['role_id', 'menu_id']);
        });

        Schema::table('permissions', function (Blueprint $table) {
            $table->foreignUuid('menu_id')->nullable()->after('id')->constrained('menus')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('permissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('menu_id');
        });
        Schema::dropIfExists('role_menus');
        Schema::dropIfExists('menus');
    }
};
