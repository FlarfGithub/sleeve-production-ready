<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Media assets - immutable source files with metadata
        Schema::create('media_assets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('artist_id')->constrained();
            $t->foreignId('release_id')->nullable()->constrained();
            $t->string('role'); // master, cover, voice_note, early_demo, music_video, bts, phone_clip, original
            $t->string('sha256', 64)->unique();
            $t->string('object_key'); // MinIO/S3 path
            $t->string('mime_type');
            $t->integer('duration_ms')->nullable(); // for audio/video
            $t->integer('width')->nullable(); // for images/video
            $t->integer('height')->nullable();
            $t->string('orientation')->nullable(); // portrait, landscape, square
            $t->decimal('fps', 8, 3)->nullable(); // for video
            $t->string('codec')->nullable();
            $t->string('language')->nullable();
            $t->boolean('rights_consent')->default(false);
            $t->integer('revision')->default(1);
            $t->timestamps();

            $t->index(['release_id', 'role']);
            $t->index('sha256');
        });

        // Analysis results cached by asset hash and version
        Schema::create('asset_analyses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('asset_id')->constrained('media_assets')->onDelete('cascade');
            $t->string('analysis_version'); // e.g. 'scene_v1', 'speech_v1'
            $t->jsonb('shot_boundaries')->nullable(); // [{timeMs, score, keyframe_url}]
            $t->jsonb('audio_features')->nullable(); // {loudness, beats, segments}
            $t->jsonb('speech_data')->nullable(); // {words: [{text, start, end, confidence}]}
            $t->timestamps();

            $t->unique(['asset_id', 'analysis_version']);
        });

        // Jackpot projects - one per release revision
        Schema::create('jackpot_projects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('release_id')->constrained();
            $t->string('revision_id')->unique(); // e.g. 'rel_1_v3'
            $t->string('status'); // pending, analyzing, ready, failed
            $t->text('error_message')->nullable();
            $t->timestamps();
        });

        // Provider API requests tracking for cost and debugging
        Schema::create('provider_requests', function (Blueprint $t) {
            $t->id();
            $t->string('provider'); // gemini, groq, fal
            $t->string('model')->nullable();
            $t->string('operation'); // editorial_planning, transcription, scene_detection
            $t->foreignId('project_id')->nullable()->constrained('jackpot_projects');
            $t->string('provider_job_id')->nullable();
            $t->decimal('cost_estimate', 10, 6)->nullable();
            $t->string('status'); // pending, completed, failed
            $t->jsonb('request_data')->nullable();
            $t->jsonb('response_data')->nullable();
            $t->timestamps();

            $t->index(['provider', 'operation']);
        });

        // Timeline definitions - versioned, editable JSON structure
        Schema::create('jackpot_timelines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained('jackpot_projects')->onDelete('cascade');
            $t->integer('revision')->default(1);
            $t->integer('schema_version')->default(1);
            $t->string('recipe_type'); // moving_sleeve, behind_the_line, demo_to_final, etc.
            $t->jsonb('timeline_data'); // Full timeline JSON structure
            $t->string('timeline_hash', 64); // SHA-256 of canonical timeline for caching
            $t->timestamps();

            $t->index(['project_id', 'revision']);
            $t->index('timeline_hash');
        });

        // Render jobs - queued FFmpeg operations
        Schema::create('render_jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('timeline_id')->constrained('jackpot_timelines');
            $t->string('variant_id'); // 'A', 'B', 'C'
            $t->string('status'); // queued, running, completed, failed
            $t->integer('progress_percent')->default(0);
            $t->text('error_message')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();

            $t->unique(['timeline_id', 'variant_id']);
            $t->index('status');
        });

        // Media exports - final rendered outputs
        Schema::create('media_exports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('render_job_id')->constrained()->onDelete('cascade');
            $t->foreignId('timeline_id')->constrained('jackpot_timelines');
            $t->string('variant_id');
            $t->string('export_url'); // MinIO/S3 path to MP4
            $t->string('poster_url')->nullable(); // Thumbnail image
            $t->string('subtitle_url')->nullable(); // SRT/ASS file
            $t->text('caption_text')->nullable(); // Suggested social media caption
            $t->integer('duration_ms');
            $t->integer('file_size_bytes')->nullable();
            $t->timestamps();

            $t->index('timeline_id');
        });

        // Campaign links - unique trackable URLs
        Schema::create('campaign_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained('jackpot_projects');
            $t->string('variant_id'); // 'A', 'B', 'C'
            $t->string('opaque_id', 32)->unique(); // Short random ID for /r/{id}
            $t->string('destination_type'); // release_hub, ticket_page, artist_site
            $t->unsignedBigInteger('destination_id')->nullable(); // release_id, event_id, etc.
            $t->timestamps();

            $t->index(['project_id', 'variant_id']);
        });

        // Campaign events - append-only analytics
        Schema::create('campaign_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('campaign_link_id')->constrained()->onDelete('cascade');
            $t->string('event_type'); // visit, play_start, play_3s, play_chorus, click_cta, reservation
            $t->string('event_id', 64)->unique(); // Deduplication ID
            $t->jsonb('event_data')->nullable(); // {user_agent, referrer, timestamp, etc}
            $t->timestamp('event_time');
            $t->timestamps();

            $t->index(['campaign_link_id', 'event_type']);
            $t->index('event_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_events');
        Schema::dropIfExists('campaign_links');
        Schema::dropIfExists('media_exports');
        Schema::dropIfExists('render_jobs');
        Schema::dropIfExists('jackpot_timelines');
        Schema::dropIfExists('provider_requests');
        Schema::dropIfExists('jackpot_projects');
        Schema::dropIfExists('asset_analyses');
        Schema::dropIfExists('media_assets');
    }
};
