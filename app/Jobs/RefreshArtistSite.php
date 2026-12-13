<?php

namespace App\Jobs;

use App\Services\SiteUpdates;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class RefreshArtistSite implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 5;

    public function __construct(public int $artist, public string $hub, public int $version) {}

    public function handle(): void
    {
        SiteUpdates::process($this->artist, $this->hub, $this->version);
    }

    public function failed(?\Throwable $exception): void
    {
        SiteUpdates::failed($this->artist, $this->hub);
    }
}
