<?php

namespace App\Services;

use App\Models\Album;
use Illuminate\Support\Facades\Cache;

class ArtistSiteBuilder
{
    private const TEMPLATES = [
        'minimal' => [
            'name' => 'Minimal',
            'description' => 'Clean, focus on music',
            'sections' => ['hero', 'player', 'bio', 'links'],
        ],
        'showcase' => [
            'name' => 'Showcase',
            'description' => 'Visual-first with large artwork',
            'sections' => ['hero', 'player', 'gallery', 'bio', 'merch', 'events'],
        ],
        'presale' => [
            'name' => 'Pre-sale',
            'description' => 'Optimized for ticket sales',
            'sections' => ['hero', 'events', 'player', 'merch', 'bio'],
        ],
    ];

    /**
     * Get site data for an album
     */
    public function getSiteData(Album $album): array
    {
        $config = $album->site_config ?? $this->getDefaultConfig();

        return [
            'template' => $config['template'] ?? 'showcase',
            'primary_action' => $config['primary_action'] ?? 'play',
            'sections' => $this->buildSections($album, $config),
            'colors' => $this->extractColors($album),
            'meta' => [
                'title' => "{$album->title} - {$album->artist->name}",
                'description' => $album->bio ?? "Listen to {$album->title} by {$album->artist->name}",
                'image' => $album->cover_url,
            ],
        ];
    }

    /**
     * Update site configuration
     */
    public function updateSite(Album $album, array $data): array
    {
        $config = array_merge($album->site_config ?? [], [
            'template' => $data['template'],
            'primary_action' => $data['primary_action'],
            'sections' => $data['sections'],
            'colors' => $data['colors'] ?? null,
            'bio' => $data['bio'] ?? null,
            'updated_at' => now()->toIso8601String(),
        ]);

        $album->update(['site_config' => $config]);

        // Clear cache
        Cache::forget("artist_site:{$album->id}");

        return $this->getSiteData($album);
    }

    /**
     * Apply natural language command
     */
    public function applyCommand(Album $album, string $command): array
    {
        $command = strtolower(trim($command));
        $changes = [];
        $config = $album->site_config ?? $this->getDefaultConfig();

        // Parse commands
        if (str_contains($command, 'put') && str_contains($command, 'first')) {
            if (str_contains($command, 'tickets') || str_contains($command, 'events') || str_contains($command, 'show')) {
                $config['primary_action'] = 'tickets';
                $config = $this->moveSectionToTop($config, 'events');
                $changes[] = 'Moved events section to top';
                $changes[] = 'Set primary action to tickets';
            } elseif (str_contains($command, 'merch') || str_contains($command, 'shop')) {
                $config['primary_action'] = 'merch';
                $config = $this->moveSectionToTop($config, 'merch');
                $changes[] = 'Moved merch section to top';
                $changes[] = 'Set primary action to shop';
            } elseif (str_contains($command, 'play') || str_contains($command, 'listen') || str_contains($command, 'music')) {
                $config['primary_action'] = 'play';
                $config = $this->moveSectionToTop($config, 'player');
                $changes[] = 'Moved player to top';
                $changes[] = 'Set primary action to play';
            }
        }

        // Hide section
        if (str_contains($command, 'hide') || str_contains($command, 'remove')) {
            foreach (['bio', 'merch', 'events', 'gallery'] as $section) {
                if (str_contains($command, $section)) {
                    $config = $this->toggleSection($config, $section, false);
                    $changes[] = "Hid {$section} section";
                }
            }
        }

        // Show section
        if (str_contains($command, 'show') || str_contains($command, 'add')) {
            foreach (['bio', 'merch', 'events', 'gallery'] as $section) {
                if (str_contains($command, $section)) {
                    $config = $this->toggleSection($config, $section, true);
                    $changes[] = "Showed {$section} section";
                }
            }
        }

        $album->update(['site_config' => $config]);

        return [
            'changes' => $changes,
            'site' => $this->getSiteData($album),
        ];
    }

    /**
     * Get merch products for an album
     */
    public function getMerchProducts(Album $album): array
    {
        return [
            [
                'id' => 1,
                'type' => 'tshirt',
                'name' => "{$album->title} T-Shirt",
                'price' => 25,
                'currency' => 'EUR',
                'image' => $this->generateMerchMockup($album, 'tshirt'),
                'sizes' => ['S', 'M', 'L', 'XL'],
                'colors' => ['black', 'white'],
            ],
            [
                'id' => 2,
                'type' => 'poster',
                'name' => "{$album->title} Poster",
                'price' => 15,
                'currency' => 'EUR',
                'image' => $this->generateMerchMockup($album, 'poster'),
                'sizes' => ['A3', 'A2'],
            ],
        ];
    }

    /**
     * Get available templates
     */
    public function getAvailableTemplates(): array
    {
        return self::TEMPLATES;
    }

    // Private helper methods

    private function getDefaultConfig(): array
    {
        return [
            'template' => 'showcase',
            'primary_action' => 'play',
            'sections' => [
                ['type' => 'hero', 'order' => 0, 'visible' => true],
                ['type' => 'player', 'order' => 1, 'visible' => true],
                ['type' => 'bio', 'order' => 2, 'visible' => true],
                ['type' => 'merch', 'order' => 3, 'visible' => true],
                ['type' => 'events', 'order' => 4, 'visible' => true],
                ['type' => 'links', 'order' => 5, 'visible' => true],
            ],
        ];
    }

    private function buildSections(Album $album, array $config): array
    {
        $sections = $config['sections'] ?? $this->getDefaultConfig()['sections'];

        return collect($sections)
            ->sortBy('order')
            ->map(function ($section) use ($album) {
                return array_merge($section, [
                    'content' => $this->getSectionContent($album, $section['type']),
                ]);
            })
            ->values()
            ->toArray();
    }

    private function getSectionContent(Album $album, string $type): array
    {
        return match ($type) {
            'hero' => [
                'title' => $album->title,
                'artist' => $album->artist->name,
                'cover' => $album->cover_url,
            ],
            'player' => [
                'tracks' => $album->tracks->map(fn($t) => [
                    'id' => $t->id,
                    'title' => $t->title,
                    'duration' => $t->duration_ms,
                    'audio_url' => $t->audio_url,
                ])->toArray(),
            ],
            'bio' => [
                'text' => $album->bio ?? $album->artist->bio,
                'artist_name' => $album->artist->name,
            ],
            'merch' => [
                'products' => $this->getMerchProducts($album),
            ],
            'events' => [
                'events' => $album->events()->where('status', '!=', 'cancelled')->get()->toArray(),
            ],
            'links' => [
                'spotify' => $album->spotify_url,
                'apple_music' => $album->apple_music_url,
                'youtube' => $album->youtube_url,
            ],
            default => [],
        };
    }

    private function extractColors(Album $album): array
    {
        // Extract colors from album cover
        // For now, return default palette
        return [
            'primary' => '#fc5024',
            'secondary' => '#ffd60a',
            'background' => '#0a0a0a',
            'text' => '#ffffff',
        ];
    }

    private function moveSectionToTop(array $config, string $sectionType): array
    {
        $sections = collect($config['sections'] ?? []);

        $section = $sections->firstWhere('type', $sectionType);

        if (!$section) {
            return $config;
        }

        $sections = $sections->map(function ($s) use ($sectionType) {
            if ($s['type'] === $sectionType) {
                $s['order'] = -1;
            }
            return $s;
        })->sortBy('order')->values();

        // Reorder
        $sections = $sections->map(function ($s, $index) {
            $s['order'] = $index;
            return $s;
        });

        $config['sections'] = $sections->toArray();

        return $config;
    }

    private function toggleSection(array $config, string $sectionType, bool $visible): array
    {
        $sections = collect($config['sections'] ?? []);

        $config['sections'] = $sections->map(function ($s) use ($sectionType, $visible) {
            if ($s['type'] === $sectionType) {
                $s['visible'] = $visible;
            }
            return $s;
        })->toArray();

        return $config;
    }

    private function generateMerchMockup(Album $album, string $type): string
    {
        // Generate or return cached mockup URL
        // For now, return placeholder
        return "https://via.placeholder.com/400x400?text={$type}";
    }
}
