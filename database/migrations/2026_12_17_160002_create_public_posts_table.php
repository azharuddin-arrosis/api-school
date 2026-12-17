<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('public_posts')) {
            Schema::create('public_posts', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('unit_id')->nullable()->index();
                $table->string('title');
                $table->string('slug')->unique();
                $table->string('category', 50)->default('berita')->index();
                $table->text('excerpt')->nullable();
                $table->longText('content');
                $table->string('cover_image_url')->nullable();
                $table->string('status', 30)->default('draft')->index();
                $table->timestamp('published_at')->nullable()->index();
                $table->uuid('created_by')->nullable();
                $table->timestamps();

                $table->foreign('unit_id')->references('id')->on('units')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('public_posts');
    }
};
