<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('release_tracklist', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_id')->constrained('releases')->cascadeOnDelete();
            $table->foreignId('source_asset_id')->constrained('media_assets')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('title', 180);
            $table->string('primary_artist', 180);
            $table->string('featuring', 500)->nullable();
            $table->string('credits', 1000)->nullable();
            $table->boolean('explicit')->default(false);
            $table->string('language', 10)->nullable();
            $table->string('territories', 500)->nullable();
            $table->string('isrc', 12)->nullable();
            $table->timestamps();
            $table->unique(['release_id', 'source_asset_id']);
            $table->unique(['release_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('release_tracklist');
    }
};
