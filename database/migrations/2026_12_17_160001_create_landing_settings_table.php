<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('landing_settings')) {
            Schema::create('landing_settings', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('hero_badge')->nullable();
                $table->string('hero_title')->nullable();
                $table->text('hero_subtitle')->nullable();
                $table->string('hero_cta_text')->nullable();
                $table->string('about_title')->nullable();
                $table->longText('about_content')->nullable();
                $table->text('vision')->nullable();
                $table->json('mission_json')->nullable();
                $table->string('principal_name')->nullable();
                $table->string('principal_title')->nullable();
                $table->longText('principal_message')->nullable();
                $table->string('principal_photo_url')->nullable();
                $table->boolean('show_stats')->default(true);
                $table->boolean('show_ppdb')->default(true);
                $table->boolean('show_posts')->default(true);
                $table->boolean('show_modules')->default(true);
                $table->string('whatsapp_ppdb', 50)->nullable();
                $table->string('instagram_url')->nullable();
                $table->string('youtube_url')->nullable();
                $table->string('facebook_url')->nullable();
                $table->string('service_hours')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_settings');
    }
};
