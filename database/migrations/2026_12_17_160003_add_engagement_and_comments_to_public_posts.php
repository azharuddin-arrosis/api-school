<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_posts', function (Blueprint $table) {
            if (! Schema::hasColumn('public_posts', 'likes_count')) {
                $table->unsignedInteger('likes_count')->default(0)->after('published_at');
            }
            if (! Schema::hasColumn('public_posts', 'views_count')) {
                $table->unsignedInteger('views_count')->default(0)->after('likes_count');
            }
        });

        if (! Schema::hasTable('public_post_comments')) {
            Schema::create('public_post_comments', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('public_post_id')->index();
                $table->string('author_name', 120);
                $table->string('author_role', 60)->nullable();
                $table->text('content');
                $table->boolean('is_approved')->default(true);
                $table->timestamps();

                $table->foreign('public_post_id')
                    ->references('id')
                    ->on('public_posts')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('public_post_comments');

        Schema::table('public_posts', function (Blueprint $table) {
            $dropColumns = [];
            if (Schema::hasColumn('public_posts', 'likes_count')) {
                $dropColumns[] = 'likes_count';
            }
            if (Schema::hasColumn('public_posts', 'views_count')) {
                $dropColumns[] = 'views_count';
            }
            if (! empty($dropColumns)) {
                $table->dropColumn($dropColumns);
            }
        });
    }
};
