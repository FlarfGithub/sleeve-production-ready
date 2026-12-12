<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('releases', function (Blueprint $table) {
            $table->uuid('creation_request_id')->nullable();
            $table->string('creation_fingerprint', 64)->nullable();
            $table->unique(['artist_id', 'creation_request_id']);
        });
    }

    public function down(): void
    {
        Schema::table('releases', function (Blueprint $table) {
            $table->dropUnique(['artist_id', 'creation_request_id']);
            $table->dropColumn(['creation_request_id', 'creation_fingerprint']);
        });
    }
};
