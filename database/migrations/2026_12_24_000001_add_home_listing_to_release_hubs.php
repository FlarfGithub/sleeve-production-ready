<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('release_hubs', function (Blueprint $table) {
            // Existing publications were shared by URL only.
            $table->boolean('listed')->default(false);
            $table->index(['listed', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::table('release_hubs', function (Blueprint $table) {
            $table->dropIndex(['listed', 'published_at']);
            $table->dropColumn('listed');
        });
    }
};
