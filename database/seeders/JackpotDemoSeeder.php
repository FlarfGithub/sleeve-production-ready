<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class JackpotDemoSeeder extends Seeder
{
    /**
     * Seed demo data for Jackpot testing
     */
    public function run(): void
    {
        // Create demo artist
        $artistId = DB::table('artists')->insertGetId([
            'name' => 'Demo Artist',
            'slug' => 'demo-artist',
            'bio' => 'Independent artist testing Sleeve Jackpot Engine',
            'avatar_url' => null,
            'brand_kit' => json_encode([
                'primary_color' => '#FF6B6B',
                'secondary_color' => '#4ECDC4',
                'font_family' => 'Inter',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Create demo release
        $releaseId = DB::table('releases')->insertGetId([
            'artist_id' => $artistId,
            'title' => 'Demo Single - Testing Jackpot',
            'release_type' => 'single',
            'release_date' => now()->addDays(30),
            'published' => false,
            'platform_status' => json_encode([
                'distribution' => 'pending',
                'spotify' => null,
                'apple_music' => null,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        echo "\n";
        echo "✅ Demo data seeded successfully!\n";
        echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
        echo "   Artist ID: {$artistId}\n";
        echo "   Artist Name: Demo Artist\n";
        echo "   Release ID: {$releaseId}\n";
        echo "   Release Title: Demo Single - Testing Jackpot\n";
        echo "\n";
        echo "📋 Next Steps - Upload Assets:\n";
        echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
        echo "\n";
        echo "1️⃣  Upload Master Audio:\n";
        echo "   curl -X POST http://127.0.0.1:8000/api/v1/releases/{$releaseId}/assets \\\n";
        echo "     -F \"file=@/path/to/master.mp3\" \\\n";
        echo "     -F \"role=master\" \\\n";
        echo "     -F \"rights_consent=true\"\n";
        echo "\n";
        echo "2️⃣  Upload Cover Image:\n";
        echo "   curl -X POST http://127.0.0.1:8000/api/v1/releases/{$releaseId}/assets \\\n";
        echo "     -F \"file=@/path/to/cover.jpg\" \\\n";
        echo "     -F \"role=cover\" \\\n";
        echo "     -F \"rights_consent=true\"\n";
        echo "\n";
        echo "3️⃣  Generate Jackpot Project:\n";
        echo "   curl -X POST http://127.0.0.1:8000/api/v1/releases/{$releaseId}/jackpot \\\n";
        echo "     -H \"Content-Type: application/json\" \\\n";
        echo "     -d '{\n";
        echo "       \"recipe_type\": \"moving_sleeve\",\n";
        echo "       \"asset_selections\": {\n";
        echo "         \"master\": {\"id\": 1},\n";
        echo "         \"cover\": {\"id\": 2}\n";
        echo "       },\n";
        echo "       \"music_cues\": {\"chorus_start_ms\": 38000},\n";
        echo "       \"captions\": [{\"text\": \"New Release\", \"startMs\": 4000, \"endMs\": 6000, \"source\": \"artist_approved\"}]\n";
        echo "     }'\n";
        echo "\n";
        echo "4️⃣  Check Status:\n";
        echo "   curl http://127.0.0.1:8000/api/v1/jackpot/1\n";
        echo "\n";
        echo "🎬 Make sure queue worker is running:\n";
        echo "   php artisan queue:work\n";
        echo "\n";
    }
}
