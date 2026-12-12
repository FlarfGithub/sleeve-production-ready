<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class ReleaseWeekSequence
{
    public static function generate(int $releaseId): array
    {
        $release = DB::table('releases')->where('id', $releaseId)->firstOrFail();
        $videos = DB::table('jackpot_videos')->where('release_id', $releaseId)
            ->whereNotNull('video_url')->where('video_url', '<>', '')->orderByDesc('id')->get();

        $sequence = [];

        // Day 1: Intro with voice note if available
        $voiceVideo = $videos->where('creation_mode', 'voice_note')->first();
        if ($voiceVideo) {
            $sequence[] = [
                'day' => 1,
                'title' => 'Behind the Song',
                'description' => 'How this track came to life',
                'asset_type' => 'video',
                'asset_id' => $voiceVideo->id,
                'platforms' => ['instagram', 'tiktok'],
                'copy' => 'Swipe to hear the story 🎵',
            ];
        }

        // Day 3: Demo comparison
        $demoVideo = $videos->where('preset_type', 'demo_to_final')->first();
        if ($demoVideo) {
            $sequence[] = [
                'day' => 3,
                'title' => 'Demo vs Final',
                'description' => 'From bedroom to released',
                'asset_type' => 'video',
                'asset_id' => $demoVideo->id,
                'platforms' => ['instagram', 'tiktok'],
                'copy' => 'Which version hits harder? 👇',
            ];
        }

        // Day 5: Release day reminder
        $hubToken = $release->published
            ? DB::table('release_hubs')->where('release_id', $releaseId)->value('public_token') : null;
        $sequence[] = [
            'day' => 5,
            'title' => 'Release Reminder',
            'description' => 'Share your release and confirmed listening links',
            'asset_type' => 'static',
            'platforms' => ['instagram', 'tiktok', 'twitter'],
            'copy' => $hubToken ? url('/hub/'.$hubToken) : '[Add a public listening link before posting.]',
        ];

        return $sequence;
    }

    public static function profileSetup(): array
    {
        return [
            'steps' => [
                ['title' => 'Profile Photo', 'description' => 'Upload a square avatar 512×512px or higher', 'asset' => null],
                ['title' => 'Bio', 'description' => 'Write 2-3 sentences about yourself', 'asset' => null],
                ['title' => 'Links', 'description' => 'Add your Spotify, website, or other profiles', 'asset' => null],
                ['title' => 'Verification', 'description' => 'Add a blue checkmark if you have official accounts', 'asset' => null],
            ],
            'link_in_bio' => url('/artist/links'),
        ];
    }
}
