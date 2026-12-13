<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Album extends Model
{
    public const MAX_TRACKS = 50;

    public const TRACK_LIMITS = ['single' => 1, 'ep' => 6, 'album' => self::MAX_TRACKS];

    protected $attributes = ['release_type' => 'album'];

    protected $fillable = ['title', 'artist', 'release_date', 'release_type'];

    public function trackLimit(): int
    {
        return self::TRACK_LIMITS[$this->release_type] ?? self::TRACK_LIMITS['album'];
    }

    protected $casts = ['cover_design' => 'array'];

    public function coverFiles(): array
    {
        return array_values(array_filter([$this->cover_path, $this->cover_design['photo'] ?? null, $this->cover_design['logo'] ?? null]));
    }

    public function tracks(): HasMany
    {
        return $this->hasMany(AlbumTrack::class)->orderBy('position');
    }

    public function summary(): array
    {
        return $this->only(['id', 'title', 'artist', 'release_date', 'release_type']) + [
            'status' => $this->ready_at ? 'ready' : 'draft',
        ];
    }

    public function preview(): array
    {
        $disk = Storage::disk('local');
        $hasCover = $this->cover_path && $disk->exists($this->cover_path);
        $issues = [];
        if (! $this->release_date) {
            $issues['release_date'] = 'Choose a release date.';
        }
        if (! $hasCover) {
            $issues['cover'] = 'Add a square cover.';
        }
        if ($this->release_type === 'single' && $this->tracks->isEmpty()) {
            $issues['single_track'] = 'Add one track.';
        } elseif ($this->release_type !== 'single' && $this->tracks->count() < 2) {
            $issues['tracks'] = 'Add at least two tracks.';
        }
        if ($this->tracks->count() > $this->trackLimit()) {
            $issues['track_limit'] = 'Too many tracks for this release type.';
        }
        foreach ($this->tracks as $track) {
            if (in_array($track->master_status, ['queued', 'running', 'failed'], true)) {
                $issues['master.'.$track->id] = "Finish mastering or choose the original for track {$track->position}.";
            }
            if (! $track->audioPath() || ! $disk->exists($track->audioPath())) {
                $issues['tracks.'.$track->id] = "Audio missing for track {$track->position}.";
            }
        }

        return [
            'status' => $issues || ! $this->ready_at ? 'draft' : 'ready',
            'has_cover' => $hasCover,
            'cover_design' => $this->cover_design ? [
                'layout' => $this->cover_design['layout'],
                'has_photo' => isset($this->cover_design['photo']),
                'has_logo' => isset($this->cover_design['logo']),
            ] : null,
            'distribution' => \App\Services\SimulatedDistribution::receipt($this->demo_distributed_at),
            'terms' => $this->ready_at ? app(\App\Services\DistributionAllowance::class)->terms($this->user_id, $this->id) : null,
            'tracks' => $this->tracks->map(fn (AlbumTrack $track) =>
                $track->toArray() + ['catalog' => $track->catalogFor($this->artist)]
            )->all(),
            'duration_ms' => $this->tracks->sum('duration_ms'),
            'issues' => $issues,
        ] + $this->summary();
    }

    public function reorder(array $ids): void
    {
        $current = $this->tracks->modelKeys();
        $sorted = $ids;
        sort($sorted);
        sort($current);
        if ($sorted !== $current) {
            throw ValidationException::withMessages(['track_ids' => 'Include every track exactly once.']);
        }

        // Move out of the final range first: even a swap would violate the unique index.
        $this->tracks()->increment('position', self::MAX_TRACKS);
        foreach ($ids as $offset => $id) {
            $this->tracks()->whereKey($id)->update(['position' => $offset + 1]);
        }
    }
}
