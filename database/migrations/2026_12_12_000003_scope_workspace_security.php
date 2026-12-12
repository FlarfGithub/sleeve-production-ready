<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('artists', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->unique()->constrained()->restrictOnDelete();
        });
        Schema::table('two_factor_secrets', function (Blueprint $table) {
            $table->unsignedBigInteger('last_used_step')->default(0);
        });
        Schema::table('media_assets', function (Blueprint $table) {
            $table->dropUnique(['sha256']);
            $table->unique(['release_id', 'role', 'sha256']);
        });
    }

    public function down(): void
    {
        Schema::table('media_assets', function (Blueprint $table) {
            $table->dropUnique(['release_id', 'role', 'sha256']);
            $table->unique('sha256');
        });
        Schema::table('two_factor_secrets', fn (Blueprint $table) => $table->dropColumn('last_used_step'));
        Schema::table('artists', fn (Blueprint $table) => $table->dropConstrainedForeignId('user_id'));
    }
};
