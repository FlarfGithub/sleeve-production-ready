<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('release_hubs', function (Blueprint $table) {
            // Null until the public URL first rotates for the same preview.
            $table->string('site_token', 32)->nullable()->unique();
        });
        Schema::table('website_configs', function (Blueprint $table) {
            $table->string('publish_issue', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('website_configs', fn (Blueprint $table) => $table->dropColumn('publish_issue'));
        Schema::table('release_hubs', function (Blueprint $table) {
            $table->dropUnique(['site_token']);
            $table->dropColumn('site_token');
        });
    }
};
