<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('releases', function (Blueprint $t) {
            $t->string('submission_status', 32)->default('draft'); // draft|submitted|live
            $t->timestamp('submitted_at')->nullable();
            $t->integer('current_revision')->default(0);
        });

        Schema::create('distribution_submissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('release_id')->constrained()->cascadeOnDelete();
            $t->integer('revision')->default(1);
            $t->string('platform', 60); // spotify, apple_music, bandcamp, etc
            $t->string('status', 32)->default('queued'); // queued|submitted|scheduled|live|correction_needed|rejected
            $t->string('platform_reference_id', 255)->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('live_at')->nullable();
            $t->json('metadata')->nullable(); // store_url, isrc, catalog_number
            $t->json('correction_message')->nullable(); // { field, reason, suggestion }
            $t->json('approved_package')->nullable(); // frozen snapshot: artist, tracks, cover, metadata
            $t->timestamps();
            $t->unique(['release_id', 'platform', 'revision']);
        });

        Schema::create('distribution_corrections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('submission_id')->constrained('distribution_submissions')->cascadeOnDelete();
            $t->string('field', 120);
            $t->text('original_value');
            $t->text('corrected_value');
            $t->text('reason')->nullable();
            $t->timestamp('corrected_at');
            $t->timestamps();
        });

        Schema::table('releases', function (Blueprint $t) {
            $t->json('submission_history')->nullable(); // [{ revision, platform, status_at }]
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('distribution_corrections');
        Schema::dropIfExists('distribution_submissions');
        Schema::table('releases', function (Blueprint $t) {
            $t->dropColumn(['submission_status', 'submitted_at', 'current_revision', 'submission_history']);
        });
    }
};
