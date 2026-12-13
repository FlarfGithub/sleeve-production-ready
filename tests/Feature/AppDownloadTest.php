<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Middleware;
use Tests\TestCase;

final class AppDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_lists_only_installers_that_can_be_downloaded(): void
    {
        $disk = Storage::fake('installers');
        config(['downloads.directory' => $disk->path('')]);
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(Middleware::class)->version(request())];
        $this->get('/', $headers)->assertOk()->assertJsonCount(0, 'props.downloads');
        $this->get('/downloads/android')->assertNotFound();
        $disk->put('other.zip', 'unlisted');
        $this->get('/downloads/other.zip')->assertNotFound();
        foreach (['linux-deb', 'linux-rpm'] as $format) {
            $this->get("/downloads/$format")->assertNotFound();
        }
        foreach (config('downloads.packages') as $platform => $package) {
            $name = 'Sleeve-Studio-'.config('downloads.version').'-'.$package['suffix'];
            $disk->put($name, '123456789');
            $this->get("/downloads/$platform")->assertDownload($name)->assertHeader('Content-Type', $package['mime']);
            $this->get("/downloads/$platform", ['Range' => 'bytes=2-4'])->assertStatus(206)
                ->assertHeader('Content-Range', 'bytes 2-4/9');
        }
        $this->get('/', $headers)->assertJsonCount(5, 'props.downloads')
            ->assertJsonPath('props.downloads.0.url', '/downloads/android')
            ->assertJsonPath('props.downloads.1.bytes', 9)
            ->assertJsonPath('props.downloads.3.url', '/downloads/linux-deb')
            ->assertJsonPath('props.downloads.4.url', '/downloads/linux-rpm')->assertDontSee($disk->path(''));
    }
}
