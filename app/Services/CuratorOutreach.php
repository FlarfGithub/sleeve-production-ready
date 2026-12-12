<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class CuratorOutreach
{
    private const CURATORS = [
        ['id' => 1, 'name' => 'Indie Vibes Daily', 'genre' => 'indie', 'mood' => 'chill', 'language' => 'en'],
        ['id' => 2, 'name' => 'Fresh Electronic', 'genre' => 'electronic', 'mood' => 'energetic', 'language' => 'en'],
        ['id' => 3, 'name' => 'Lo-Fi Beats', 'genre' => 'lo-fi', 'mood' => 'relaxed', 'language' => 'en'],
    ];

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
