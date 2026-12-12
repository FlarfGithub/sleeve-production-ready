<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('release_hubs', function (Blueprint $table) {
            $table->json('streaming_links')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('release_hubs', function (Blueprint $table) {
            $table->dropColumn('streaming_links');
        });
    }
};
