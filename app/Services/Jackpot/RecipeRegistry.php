<?php

namespace App\Services\Jackpot;

class RecipeRegistry
{
    /**
     * Get all available recipe types with their requirements
     */
    public static function all(): array
    {
        return [
            'moving_sleeve' => [
                'name' => 'Moving Sleeve',
                'description' => 'Hook: lyric/title or visual detail; preserve intact square artwork with moving background; timed lyric/reveal; CTA',
                'required_roles' => ['master', 'cover'],
                'optional_roles' => ['lyrics'],
                'duration_ms' => 15000,
                'ab_dimension' => 'opening_visual', // What varies between A/B
            ],
            'behind_the_line' => [
                'name' => 'Behind the Line',
                'description' => 'Open on actual short recorded quote; duck track; chorus payoff at artist-marked lyric; CTA',
                'required_roles' => ['master', 'voice_note'],
                'optional_roles' => ['cover'],
                'duration_ms' => 15000,
                'ab_dimension' => 'opening_quote',
            ],
            'demo_to_final' => [
                'name' => 'Demo to Final',
                'description' => 'Play a brief early phrase, cut on the confirmed matching beat to final, show short source labels',
                'required_roles' => ['early_demo', 'master'],
                'optional_roles' => [],
                'duration_ms' => 15000,
                'ab_dimension' => 'demo_start_point',
            ],
            'music_video_ab' => [
                'name' => 'Music Video A/B',
                'description' => 'A opens on setup, B on reveal; same body, music, destination and CTA',
                'required_roles' => ['music_video', 'master'],
                'optional_roles' => [],
                'duration_ms' => 15000,
                'ab_dimension' => 'opening_scene',
            ],
            'personal_commentary' => [
                'name' => 'Personal Commentary',
                'description' => 'Actual commentary, caption, return to chosen scene at synchronized musical moment',
                'required_roles' => ['music_video', 'voice_note', 'master'],
                'optional_roles' => [],
                'duration_ms' => 15000,
                'ab_dimension' => 'commentary_timing',
            ],
            'phone_montage' => [
                'name' => 'Phone/BTS Montage',
                'description' => 'Select 2–3 artist clips, match cuts to marked beat, choose chronological story or visual payoff',
                'required_roles' => ['phone_clip', 'master'],
                'optional_roles' => [],
                'duration_ms' => 15000,
                'ab_dimension' => 'clip_selection',
            ],
            'fan_invitation' => [
                'name' => 'Fan/City Invitation',
                'description' => 'Explicit user-supplied event facts and CTA; no invented attendance, sold-out claim or testimonial',
                'required_roles' => ['cover', 'master'],
                'optional_roles' => ['phone_clip'],
                'duration_ms' => 15000,
                'ab_dimension' => 'invitation_style',
            ],
        ];
    }

    /**
     * Check if recipe can be generated with available assets
     */
    public static function canGenerate(string $recipeType, array $availableRoles): bool
    {
        $recipes = self::all();
        
        if (!isset($recipes[$recipeType])) {
            return false;
        }

        $recipe = $recipes[$recipeType];
        
        foreach ($recipe['required_roles'] as $role) {
            if (!in_array($role, $availableRoles)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get available recipes for a release based on its assets
     */
    public static function getAvailableRecipes(int $releaseId): array
    {
        $roles = \DB::table('media_assets')
            ->where('release_id', $releaseId)
            ->where('rights_consent', true)
            ->pluck('role')
            ->unique()
            ->toArray();

        $available = [];
        
        foreach (self::all() as $type => $recipe) {
            if (self::canGenerate($type, $roles)) {
                $available[] = [
                    'type' => $type,
                    'name' => $recipe['name'],
                    'description' => $recipe['description'],
                ];
            }
        }

        return $available;
    }

    /**
     * Get recipe definition
     */
    public static function get(string $recipeType): ?array
    {
        $recipes = self::all();
        return $recipes[$recipeType] ?? null;
    }
}
