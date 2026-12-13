<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('jackpot_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('draft_version');
            $table->string('operation', 20);
            $table->string('model');
            $table->string('fingerprint', 64)->unique();
            $table->string('state', 20);
            $table->string('remote_id')->nullable()->unique();
            $table->unsignedInteger('estimate_mills');
            $table->json('inputs');
            $table->json('result')->nullable();
            $table->timestamps();
            $table->index(['release_id', 'operation', 'draft_version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jackpot_requests');
    }
};
