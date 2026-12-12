<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('albums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('artist');
            $table->date('release_date')->nullable();
            $table->string('cover_path')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
        });
        Schema::create('album_tracks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('album_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('title');
            $table->string('audio_path');
            $table->unsignedInteger('duration_ms');
            $table->timestamps();
            $table->unique(['album_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('album_tracks');
        Schema::dropIfExists('albums');
    }
};