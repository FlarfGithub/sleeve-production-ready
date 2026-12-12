<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artists', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->text('bio')->nullable();
            $t->string('avatar_url')->nullable();
            $t->jsonb('brand_kit')->nullable();

            $t->timestamps();
        });
        Schema::create('releases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('artist_id')->constrained();
            $t->string('title');
            $t->string('release_type');
            $t->date('release_date')->nullable();
            $t->jsonb('platform_status')->nullable();
            $t->boolean('published');

            $t->timestamps();
        });
        Schema::create('tracks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('release_id')->constrained();
            $t->string('title');
            $t->string('original_audio_url')->nullable();
            $t->string('mastered_audio_url')->nullable();
            $t->jsonb('timed_lyrics')->nullable();

            $t->timestamps();
        });
        Schema::create('cover_designs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('release_id')->constrained();
            $t->string('mode');
            $t->jsonb('locked_masks');
            $t->jsonb('layers');
            $t->string('final_cover_url')->nullable();
            $t->boolean('is_approved');

            $t->timestamps();
        });
        Schema::create('website_configs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('artist_id')->constrained();
            $t->integer('version_number');
            $t->string('update_mode');
            $t->string('primary_cta');
            $t->jsonb('theme_config');
            $t->jsonb('protected_blocks');
            $t->unique(['artist_id', 'version_number']);
            $t->timestamps();
        });
        Schema::create('merch_products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('artist_id')->constrained();
            $t->foreignId('release_id')->constrained();
            $t->string('product_type');
            $t->string('print_artwork_url');
            $t->string('mockup_url');
            $t->boolean('dpi_verified');
            $t->decimal('price_eur');
            $t->boolean('allow_concert_pickup');

            $t->timestamps();
        });
        Schema::create('jackpot_videos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('release_id')->constrained();
            $t->string('preset_type');
            $t->string('creation_mode');
            $t->string('ab_test_group');
            $t->text('hook_description');
            $t->string('video_url')->nullable();
            $t->integer('retained_3s');
            $t->integer('chorus_retained');
            $t->integer('release_page_clicks');

            $t->timestamps();
        });
        Schema::create('playlist_pitches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('release_id')->constrained();
            $t->string('curator_name');
            $t->string('playlist_name');
            $t->text('match_reason');
            $t->text('generated_pitch');
            $t->string('status');

            $t->timestamps();
        });
        Schema::create('show_demands', function (Blueprint $t) {
            $t->id();
            $t->foreignId('artist_id')->constrained();
            $t->string('city');
            $t->string('fan_email');
            $t->unique(['artist_id', 'city', 'fan_email']);
            $t->timestamps();
        });
        Schema::create('events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('artist_id')->constrained();
            $t->string('title');
            $t->string('city');
            $t->string('venue_name');
            $t->date('event_date');
            $t->boolean('is_crowdfunded');
            $t->integer('target_budget_eur');
            $t->integer('current_funded_eur');
            $t->string('status');

            $t->timestamps();
        });
        Schema::create('ticket_tiers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained();
            $t->string('name');
            $t->integer('price_eur');
            $t->integer('platform_fee_cents');
            $t->integer('total_capacity');
            $t->integer('sold_count');
            $t->jsonb('perks')->nullable();

            $t->timestamps();
        });
        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_tier_id')->constrained();
            $t->foreignId('source_video_id')->nullable()->constrained('jackpot_videos');
            $t->string('qr_hash')->unique();

            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['tickets', 'ticket_tiers', 'events', 'show_demands', 'playlist_pitches', 'jackpot_videos', 'merch_products', 'website_configs', 'cover_designs', 'tracks', 'releases', 'artists'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
