<?php

namespace App\Services\Jackpot;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Illuminate\Validation\ValidationException;

class TimelineCompilerService
{
    /**
     * Compile timeline JSON structure for a recipe and assets
     */
    public function compile(
        int $projectId,
        string $recipeType,
        array $assetSelections,
        array $musicCues = [],
        array $captions = [],
        array $design = [],
        bool $automatic = false,
    ): array {
        $project = DB::table('jackpot_projects')->where('id', $projectId)->first();
        if (!$project) {
            throw new RuntimeException('Project not found');
        }

        return $this->forRelease($project->release_id, $project->revision_id, $recipeType, $assetSelections,
            $musicCues, $design, $automatic, $captions);
    }

    public function forRelease(int $releaseId, string $revisionId, string $recipeType, array $assetSelections,
        array $musicCues, array $design, bool $automatic = false, array $captions = []): array
    {
        $recipe = RecipeRegistry::get($recipeType);
        
        if (!$recipe) {
            throw new RuntimeException("Unknown recipe type: {$recipeType}");
        }

        if (!RecipeRegistry::canGenerate($recipeType, array_keys($assetSelections))) {
            throw ValidationException::withMessages(['asset_selections' => 'Missing required assets for this recipe.']);
        }
        $assets = DB::table('media_assets')->where('release_id', $releaseId)
            ->where('rights_consent', true)->whereIn('id', array_column($assetSelections, 'id'))->get()->keyBy('id');
        $selected = [];
        foreach ($assetSelections as $role => $selection) {
            $asset = $assets->get($selection['id']);
            $acceptedRoles = $recipeType === 'moving_sleeve' && $role === 'master' ? ['master', 'mastered'] : [$role];
            if (!$asset || !in_array($asset->role, $acceptedRoles, true)) {
                throw ValidationException::withMessages(["asset_selections.$role" => 'Select an approved asset of this role for this release.']);
            }
            $selected[$role] = $asset;
        }

        $video = match ($recipeType) {
            'music_video_ab', 'personal_commentary' => $selected['music_video'],
            'phone_montage' => $selected['phone_clip'],
            default => null,
        };
        $visual = $video ?? $selected['cover'] ?? null;
        if (!$visual) {
            throw ValidationException::withMessages(['asset_selections' => 'Select a cover for this recipe.']);
        }
        $end = $selected['cover'] ?? $visual;
        $latest = $selected['master']->duration_ms - $recipe['duration_ms'];
        if ($video) {
            $latest = min($latest, $video->duration_ms - ($end === $video ? 15000 : 12000));
        }
        $cue = (int) ($musicCues['chorus_start_ms'] ?? ($latest >= 38000 ? 38000 : 0));
        if ($cue < 0 || $cue > $latest) {
            throw ValidationException::withMessages(['music_cues.chorus_start_ms' => 'Insufficient audio or footage for a 15-second edit at this cue.']);
        }

        if ($recipeType === 'moving_sleeve' && ! $design) {
            $design = ['layout' => 'inset', 'zoom' => 100, 'palette' => 'ink'];
        }
        $shot = [
            'assetId' => $visual->id,
            'fit' => $video ? 'cover' : 'contain',
            'sourceInMs' => $video ? $cue : 0,
        ];
        if ($design) {
            $shot['fit'] = $design['layout'] === 'fill' ? 'cover' : 'contain';
        }
        $opening = $shot + ['startMs' => 0, 'durationMs' => 3000];
        $alternate = $opening;
        $alternate['effect'] = 'zoom_slow';
        if ($design) {
            $opening['effect'] = 'panels';
            $alternate['effect'] = 'vinyl';
        }
        if ($video) {
            $alternate['sourceInMs'] += 7000;
        }

        $variants = [['id' => 'A', 'opening' => $opening], ['id' => 'B', 'opening' => $alternate]];
        if ($automatic || isset($selected['phone_clip'])) {
            $third = $opening;
            if (isset($selected['phone_clip'])) {
                $third = ['assetId' => $selected['phone_clip']->id, 'fit' => 'contain', 'sourceInMs' => 0, 'startMs' => 0, 'durationMs' => 3000];
            } else {
                $third['effect'] = 'framed';
            }
            if ($automatic) $variants[] = ['id' => 'C', 'opening' => $third];
            else $variants[1]['opening'] = $third;
        }

        return [
            'schemaVersion' => 1,
            ...($design ? ['design' => $design, 'animation' => CoverAnimation::VERSION] : []),
            'releaseRevisionId' => $revisionId,
            'recipeType' => $recipeType,
            'durationMs' => $recipe['duration_ms'],
            'canvas' => ['width' => 1080, 'height' => 1920, 'fps' => 30],
            'audio' => ['assetId' => $selected['master']->id, 'sourceInMs' => $cue, 'durationMs' => 15000],
            'sharedBody' => [
                'startMs' => 3000,
                'endMs' => 15000,
                'segments' => [
                    ['startMs' => 3000, 'durationMs' => 9000, 'sourceInMs' => $video ? $cue + 3000 : 0] + $shot,
                    [
                        'assetId' => $end->id,
                        'fit' => $design ? $shot['fit'] : ($end === $video ? 'cover' : 'contain'),
                        'sourceInMs' => $end === $video ? $cue + 12000 : 0,
                        'startMs' => 12000,
                        'durationMs' => 3000,
                    ],
                ],
                'cta' => ['text' => 'Listen now', 'startMs' => 12000, 'destinationId' => 'hub_release_'.$releaseId],
            ],
            'variants' => $variants,
            'captions' => $captions,
        ];
    }

    /**
     * Save timeline to database
     */
    public function saveTimeline(int $projectId, array $timelineData, string $recipeType): int
    {
        // Calculate hash for caching
        $canonicalJson = json_encode($timelineData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $hash = hash('sha256', $canonicalJson);

        // Check if identical timeline exists
        $existing = DB::table('jackpot_timelines')
            ->where('project_id', $projectId)
            ->where('timeline_hash', $hash)
            ->first();

        if ($existing) {
            return $existing->id;
        }

        // Get next revision number
        $maxRevision = DB::table('jackpot_timelines')
            ->where('project_id', $projectId)
            ->max('revision') ?? 0;

        return DB::table('jackpot_timelines')->insertGetId([
            'project_id' => $projectId,
            'revision' => $maxRevision + 1,
            'schema_version' => $timelineData['schemaVersion'] ?? 1,
            'recipe_type' => $recipeType,
            'timeline_data' => json_encode($timelineData),
            'timeline_hash' => $hash,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
