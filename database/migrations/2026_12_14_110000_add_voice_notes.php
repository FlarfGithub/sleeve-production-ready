<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voice_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('release_id')->constrained()->cascadeOnDelete();
            $t->string('type', 32); // demo|rehearsal|commentary
            $t->string('audio_path', 255);
            $t->integer('duration_ms')->default(0);
            $t->text('transcript')->nullable();
            $t->json('cue_points')->nullable(); // [{ time_ms, text, confidence }]
            $t->timestamps();
        });

        Schema::table('jackpot_videos', function (Blueprint $t) {
            $t->foreignId('voice_note_id')->nullable()->constrained('voice_notes')->nullOnDelete();
            $t->foreignId('master_track_id')->nullable()->constrained('tracks')->nullOnDelete();
            $t->string('matched_phrase', 255)->nullable();
            $t->integer('matched_time_ms')->nullable();
        });

        Schema::table('releases', function (Blueprint $t) {
            $t->json('jackpot_story')->nullable(); // { voice_note, demo_track, final_track, timeline }
        });
    }

    public function down(): void
    {
        Schema::table('releases', function (Blueprint $t) {
            $t->dropColumn('jackpot_story');
        });
        Schema::table('jackpot_videos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('voice_note_id');
            $t->dropConstrainedForeignId('master_track_id');
            $t->dropColumn(['matched_phrase', 'matched_time_ms']);
        });
        Schema::dropIfExists('voice_notes');
    }
};
