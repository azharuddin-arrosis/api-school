<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('recipient');
            $table->string('event_key', 100);
            $table->string('channel', 20)->default('WA'); // WA, EMAIL
            $table->text('message')->nullable();
            $table->string('status', 20)->default('QUEUED'); // QUEUED, SENT, FAILED
            $table->text('error_msg')->nullable();
            $table->unsignedInteger('retry_count')->default(0);
            $table->timestamps();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
