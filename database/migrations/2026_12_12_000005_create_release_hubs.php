<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('release_hubs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('render_job_id')->constrained()->cascadeOnDelete();
            $table->string('public_token', 32)->unique();
            $table->timestamp('published_at');
            $table->timestamps();
        });
        Schema::table('campaign_links', function (Blueprint $table) {
            $table->string('publication_token', 32)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('campaign_links', function (Blueprint $table) {
            $table->dropIndex(['publication_token']);
            $table->dropColumn('publication_token');
        });
        Schema::dropIfExists('release_hubs');
    }
};
