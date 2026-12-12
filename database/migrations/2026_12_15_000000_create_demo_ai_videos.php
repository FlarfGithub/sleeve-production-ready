<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('demo_ai_videos', function (Blueprint $table) {
            $table->id();
            $table->string('slot', 12)->unique();
            $table->string('provider', 20);
            $table->string('model');
            $table->uuid('request_id')->unique();
            $table->text('prompt');
            $table->string('source_sha256', 64);
            $table->string('status', 20);
            $table->string('video_path')->nullable();
            $table->string('video_sha256', 64)->nullable();
            $table->string('ad_path')->nullable();
            $table->uuid('ad_body_request_id')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_ai_videos');
    }
};
