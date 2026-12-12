<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('album_tracks', function (Blueprint $table) {
            $table->uuid('upload_id')->nullable();
            $table->unique(['album_id', 'upload_id']);
        });
    }

    public function down(): void
    {
        Schema::table('album_tracks', function (Blueprint $table) {
            $table->dropUnique(['album_id', 'upload_id']);
            $table->dropColumn('upload_id');
        });
    }
};
