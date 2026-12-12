<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mastering_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_asset_id')->constrained('media_assets');
            $table->string('status'); // queued, running, completed, failed
            $table->text('error_message')->nullable();
            $table->timestamps();
            $table->index(['release_id', 'source_asset_id']);
        });

        Schema::create('mastering_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('mastering_runs')->cascadeOnDelete();
            $table->foreignId('release_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_asset_id')->constrained('media_assets');
            $table->foreignId('asset_id')->constrained('media_assets');
            $table->string('profile'); // reference, warm, clear
            $table->json('measurements');
            $table->timestamps();
            $table->unique(['run_id', 'profile']);
        });

        Schema::create('mastering_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_asset_id')->constrained('media_assets');
            $table->foreignId('candidate_id')->constrained('mastering_candidates');
            $table->foreignId('asset_id')->constrained('media_assets');
            $table->timestamp('approved_at');
            $table->unique(['release_id', 'source_asset_id']);
        });

        Schema::create('distribution_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->json('package'); // immutable package at submission
            $table->timestamp('created_at');
            $table->unique(['release_id', 'revision']);
        });

        Schema::create('distribution_destinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_id')->constrained()->cascadeOnDelete();
            $table->foreignId('revision_id')->constrained('distribution_revisions');
            $table->string('platform');
            $table->string('status'); // queued, review, scheduled, live, needs_correction
            $table->text('correction_note')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->unique(['release_id', 'platform']);
        });

        Schema::create('distribution_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_id')->constrained()->cascadeOnDelete();
            $table->foreignId('revision_id')->constrained('distribution_revisions');
            $table->string('platform');
            $table->string('previous_status')->nullable();
            $table->string('status');
            $table->text('note')->nullable();
            $table->timestamp('created_at');
            $table->index(['release_id', 'platform']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('distribution_events');
        Schema::dropIfExists('distribution_destinations');
        Schema::dropIfExists('distribution_revisions');
        Schema::dropIfExists('mastering_approvals');
        Schema::dropIfExists('mastering_candidates');
        Schema::dropIfExists('mastering_runs');
    }
};
