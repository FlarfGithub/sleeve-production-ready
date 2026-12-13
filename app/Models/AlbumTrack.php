<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlbumTrack extends Model
{
    protected $fillable = ['position', 'title', 'audio_path', 'duration_ms', 'upload_id'];

    protected $visible = ['id', 'title', 'position', 'duration_ms', 'master_status', 'master_metrics', 'use_master'];

    protected $casts = ['master_metrics' => 'array', 'use_master' => 'boolean', 'catalog' => 'array'];

    public function catalogFor(string $artist): array
    {
        return ($this->catalog ?? []) + [
            'primary_artist' => $artist, 'credits' => $artist, 'featuring' => null,
            'language' => null, 'territories' => null, 'isrc' => null, 'explicit' => false,
        ];
    }

    public function audioPath(?string $version = null): ?string
    {
        return match ($version) {
            'original' => $this->audio_path,
            'master' => $this->master_path,
            default => $this->use_master ? $this->master_path : $this->audio_path,
        };
    }

    public function audioFiles(): array
    {
        return array_filter([$this->audio_path, $this->master_path]);
    }
}
