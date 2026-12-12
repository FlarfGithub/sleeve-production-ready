<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(
            file_get_contents(base_path('contracts/demo.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        DB::transaction(function () use ($data) {
            if (DB::table('artists')->where('slug', Str::slug($data['artist']))->exists()) {
                return;
            }
            $artist = DB::table('artists')->insertGetId([
                'name' => $data['artist'],
                'slug' => Str::slug($data['artist']),
            ]);
            $release = DB::table('releases')->insertGetId([
                'artist_id' => $artist,
                'title' => $data['title'],
                'release_type' => 'single',
                'published' => $data['published'],
            ]);
            DB::table('tracks')->insert([
                'release_id' => $release,
                'title' => $data['title'],
            ]);
            foreach ($data['variants'] as $v) {
                DB::table('jackpot_videos')->insert([
                    'release_id' => $release,
                    'preset_type' => 'reel',
                    'creation_mode' => 'auto',
                    'ab_test_group' => $v['label'],
                    'hook_description' => $v['hook'],
                    'retained_3s' => $v['retained'],
                    'chorus_retained' => $v['chorus'],
                    'release_page_clicks' => $v['clicks'],
                ]);
            }
            $e = $data['event'];
            $event = DB::table('events')->insertGetId([
                'artist_id' => $artist,
                'title' => $data['title'].' Live',
                'city' => $e['city'],
                'venue_name' => $e['venue'],
                'event_date' => $e['date'],
                'is_crowdfunded' => true,
                'target_budget_eur' => $e['target'],
                'current_funded_eur' => $e['funded'],
                'status' => $e['status'],
            ]);
            foreach ($data['tiers'] as $t) {
                $tier = DB::table('ticket_tiers')->insertGetId([
                    'event_id' => $event,
                    'name' => $t['name'],
                    'price_eur' => $t['price'],
                    'platform_fee_cents' => $t['price'] * 5,
                    'total_capacity' => $t['capacity'],
                    'sold_count' => $t['sold'],
                ]);
                for ($i = 0; $i < $t['sold']; $i++) {
                    DB::table('tickets')->insert([
                        'ticket_tier_id' => $tier,
                        'qr_hash' => Str::random(64),
                    ]);
                }
            }
            foreach ($data['demands'] as $city => $count) {
                for ($i = 0; $i < $count; $i++) {
                    DB::table('show_demands')->insert([
                        'artist_id' => $artist,
                        'city' => $city,
                        'fan_email' => "fan$i@example.test",
                    ]);
                }
            }
        });
    }
}
