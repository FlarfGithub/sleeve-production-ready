<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_configs', function (Blueprint $table) {
            $table->json('site_options')->nullable();
            $table->timestamp('publish_at')->nullable()->index();
            $table->string('source_hub', 32)->nullable()->unique();
        });
        Schema::table('merch_products', function (Blueprint $table) {
            $table->string('site_sku', 64)->nullable()->unique();
            $table->json('site_recipe')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('merch_products', function (Blueprint $table) {
            $table->dropUnique(['site_sku']);
            $table->dropColumn(['site_sku', 'site_recipe']);
        });
        Schema::table('website_configs', function (Blueprint $table) {
            $table->dropUnique(['source_hub']);
            $table->dropIndex(['publish_at']);
            $table->dropColumn(['site_options', 'publish_at', 'source_hub']);
        });
    }
};
