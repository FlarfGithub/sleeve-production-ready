<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('releases', function (Blueprint $table) {
            $table->foreignId('source_album_id')->nullable()->unique()->constrained('albums')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('releases', function (Blueprint $table) {
            $table->dropUnique(['source_album_id']);
            $table->dropConstrainedForeignId('source_album_id');
        });
    }
};
