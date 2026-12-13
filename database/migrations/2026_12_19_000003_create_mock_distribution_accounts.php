<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mock_distribution_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Keep the original identifiers even when a project is deleted.
            $table->unsignedBigInteger('album_id')->nullable();
            $table->unsignedBigInteger('release_id')->nullable();
            $table->date('month');
            $table->unique(['user_id', 'album_id']);
            $table->unique(['user_id', 'release_id']);
            $table->index(['user_id', 'month']);
        });
        Schema::create('mock_royalty_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->timestamp('created_at');
        });
        Schema::create('mock_royalty_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('slot_id')->constrained('mock_distribution_slots')->cascadeOnDelete();
            $table->date('month');
            $table->string('title');
            $table->string('platform', 80);
            $table->string('plan', 24);
            $table->unsignedInteger('commission_bps');
            $table->unsignedBigInteger('gross_cents');
            $table->unsignedBigInteger('fee_cents');
            $table->foreignId('payout_id')->nullable()->constrained('mock_royalty_payouts');
            $table->timestamp('created_at');
            $table->unique(['slot_id', 'month', 'platform']);
            $table->index(['user_id', 'payout_id']);
        });

        // Restore earlier simulations once, using the first submission, never a correction date.
        $albums = DB::table('albums')->whereNotNull('demo_distributed_at')->orderBy('id');
        foreach ($albums->lazyById() as $album) {
            DB::table('mock_distribution_slots')->insert([
                'user_id' => $album->user_id, 'album_id' => $album->id,
                'month' => Carbon::parse($album->demo_distributed_at)->utc()->startOfMonth()->toDateString(),
            ]);
        }
        $releases = DB::table('releases as r')->join('artists as a', 'a.id', '=', 'r.artist_id')
            ->leftJoin('distribution_revisions as d', fn ($join) => $join->on('r.id', '=', 'd.release_id')->where('d.revision', 1))
            ->whereNotNull('a.user_id')->where(fn ($q) => $q->whereNotNull('d.id')->orWhereNotNull('r.demo_distributed_at'))
            ->select(['r.id', 'a.user_id', 'r.source_album_id', 'd.created_at', 'r.demo_distributed_at']);
        foreach ($releases->lazyById(200, 'r.id', 'id') as $release) {
            $month = Carbon::parse($release->created_at ?? $release->demo_distributed_at)->utc()->startOfMonth()->toDateString();
            $slot = $release->source_album_id ? DB::table('mock_distribution_slots')
                ->where('user_id', $release->user_id)->where('album_id', $release->source_album_id)->first() : null;
            if ($slot) {
                DB::table('mock_distribution_slots')->where('id', $slot->id)
                    ->update(['release_id' => $release->id, 'month' => min($month, $slot->month)]);
            } else {
                DB::table('mock_distribution_slots')->insert([
                    'user_id' => $release->user_id, 'album_id' => $release->source_album_id,
                    'release_id' => $release->id, 'month' => $month,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mock_royalty_lines');
        Schema::dropIfExists('mock_royalty_payouts');
        Schema::dropIfExists('mock_distribution_slots');
    }
};
