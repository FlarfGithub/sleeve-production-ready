<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('album_tracks', function (Blueprint $table) {
            $table->string('master_status', 16)->default('off');
            $table->uuid('master_attempt')->nullable();
            $table->string('master_path')->nullable();
            $table->json('master_metrics')->nullable();
            $table->boolean('use_master')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('album_tracks', function (Blueprint $table) {
            $table->dropColumn(['master_status', 'master_attempt', 'master_path', 'master_metrics', 'use_master']);
        });
    }
};
