<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class CuratorOutreach
{
    private const CURATORS = [
        ['id' => 1, 'name' => 'Indie Vibes Daily', 'genre' => 'indie', 'mood' => 'chill', 'language' => 'en'],
        ['id' => 2, 'name' => 'Fresh Electronic', 'genre' => 'electronic', 'mood' => 'energetic', 'language' => 'en'],
        ['id' => 3, 'name' => 'Lo-Fi Beats', 'genre' => 'lo-fi', 'mood' => 'relaxed', 'language' => 'en'],
        ['id' => 4, 'name' => 'Underground FM', 'genre' => 'indie', 'mood' => 'dreamy', 'language' => 'ro'],
        ['id' => 5, 'name' => 'Stereo Club', 'genre' => 'pop', 'mood' => 'dreamy', 'language' => 'ro'],
        ['id' => 6, 'name' => 'Echo Selects', 'genre' => 'electronic', 'mood' => 'chill', 'language' => 'ro'],
        ['id' => 7, 'name' => 'Casa Nova', 'genre' => 'pop', 'mood' => 'energetic', 'language' => 'es'],
        ['id' => 8, 'name' => 'Bleu Records', 'genre' => 'hip-hop', 'mood' => 'chill', 'language' => 'fr'],
    ];

    public static function directory(): array
    {
        $playlists = [
            // Playlist, editor, additional genres, moods, languages, channel, submission window.
            1 => ['Slow Motion', 'Lea', ['pop'], ['dreamy'], ['ro', 'fr'], 'form', 'open'],
            2 => ['Night Shift', 'Max', ['pop'], ['dreamy'], ['ro', 'es'], 'form', 'open'],
            3 => ['Tape Loops', 'Kai', ['hip-hop'], ['chill'], ['zxx'], 'email', 'open'],
            4 => ['După miezul nopții', 'Ana', ['electronic'], ['chill'], [], 'email', 'open'],
            5 => ['Camera obscură', 'Vlad', ['indie'], ['relaxed'], [], 'form', 'open'],
            6 => ['Blue Hour', 'Iris', ['indie'], ['dreamy'], ['en', 'zxx'], 'email', 'recent'],
            7 => ['Costa Sur', 'Leo', ['indie'], ['dreamy'], ['en'], 'form', 'paused'],
            8 => ['La Boucle', 'Noé', ['lo-fi'], ['relaxed'], ['en', 'es'], 'email', 'open'],
        ];

        return array_map(function ($curator) use ($playlists) {
            ['id' => $id, 'name' => $name] = $curator;
            [$playlist, $editor, $genres, $moods, $languages, $channel, $window] = $playlists[$id];

            return [
                ...compact('id', 'name', 'playlist', 'editor', 'channel', 'window'),
                'genres' => [$curator['genre'], ...$genres],
                'moods' => [$curator['mood'], ...$moods],
                'languages' => [$curator['language'], ...$languages],
                'checked' => '2026-12-12', 'fee' => 0,
            ];
        }, self::CURATORS);
    }

    public static function findMatches(object $release, array $filters = []): array
    {
        $criteria = [];
        foreach (['genre', 'mood', 'language'] as $field) {
            $value = $filters[$field] ?? $release->$field ?? null;
            if (is_string($value) && trim($value) !== '') $criteria[$field] = strtolower(trim($value));
        }
        $matches = collect(self::CURATORS)->filter(function ($curator) use ($criteria) {
            foreach ($criteria as $field => $value) {
                if (strtolower($curator[$field]) !== $value) return false;
            }
            return true;
        })->map(fn ($curator) => array_merge($curator, [
            'demo' => true, 'followers' => null, 'submission_url' => null,
            'match_score' => $criteria === [] ? null : 100,
            'match_basis' => array_keys($criteria),
        ]))->values();

        return $matches->toArray();
    }

    public static function draftPitch(int $releaseId, int $curatorId, object|array $curator): string
    {
        $curator = (array) $curator;
        $release = DB::table('releases')->where('id', $releaseId)->firstOrFail();
        $artist = DB::table('artists')->where('id', $release->artist_id)->firstOrFail();
        $name = $curator['name'] ?? 'curator';

        return "Hi {$name},\n\n"
            . "I'd like to share my release '{$release->title}' for your consideration.\n\n"
            . "[Add a listening link and verified release details before sending.]\n\n"
            . "Let me know if you're interested.\n\n"
            . "Best,\n{$artist->name}";
    }

    public static function submitPitch(int $releaseId, int $curatorId, string $pitch): int
    {
        $curator = collect(self::CURATORS)->firstWhere('id', $curatorId);
        abort_unless($curator, 422, 'Unknown demo curator.');
        DB::table('releases')->where('id', $releaseId)->firstOrFail();
        $id = DB::table('curator_pitches')->insertGetId([
            'release_id' => $releaseId,
            'curator_id' => $curatorId,
            'curator_name' => $curator['name'],
            'pitch_text' => $pitch,
            'status' => 'draft',
            'submitted_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return $id;
    }

    public static function trackStatus(int $pitchId): array
    {
        $pitch = DB::table('curator_pitches')->where('id', $pitchId)->firstOrFail();
        $statuses = ['draft' => 'Draft (not sent)', 'submitted' => 'Submitted', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'no_response' => 'No Response'];
        return [
            'id' => $pitch->id,
            'curator' => $pitch->curator_name,
            'status' => $pitch->status,
            'status_label' => $statuses[$pitch->status] ?? 'Unknown',
            'submitted_at' => $pitch->submitted_at,
        ];
    }
}
