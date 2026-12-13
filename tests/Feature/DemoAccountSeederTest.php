<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DemoAccountSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedArtist(string $password): void
    {
        config(['demo-account.jury_email' => 'demo@sleeve.test', 'demo-account.jury_password' => $password]);
        $this->seed(DemoAccountSeeder::class);
    }

    public function test_private_artist_signs_in_and_can_use_the_seeded_workspace(): void
    {
        Storage::fake('local');
        Notification::fake();
        Http::preventStrayRequests();
        config(['services.hcaptcha.secret' => 'test', 'services.hcaptcha.site_key' => 'test']);
        Http::fake(['https://api.hcaptcha.com/siteverify' => Http::response(['success' => true])]);
        $this->assertDatabaseCount('users', 0);
        $password = Str::random(24);
        $this->seedArtist($password);
        $this->seedArtist(Str::random(24));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('artists', 2);
        $this->assertDatabaseHas('artists', ['slug' => 'mira-vale', 'user_id' => null]);
        Notification::assertNothingSent();

        $this->postJson('/api/auth/login', [
            'email' => 'demo@sleeve.test', 'password' => $password, 'captcha_token' => 'fake',
        ])->assertOk()->assertJsonPath('redirect', '/workspace');
        $id = $this->getJson('/api/v1/releases')->assertOk()->assertJsonCount(1, 'releases')
            ->assertJsonPath('releases.0.title', 'Unde scurte')->json('releases.0.id');
        $assets = "/api/v1/releases/$id/assets";
        foreach ($this->getJson($assets)->assertOk()->assertJsonCount(2, 'assets')->json('assets') as $asset) {
            $this->get("$assets/{$asset['id']}/preview")->assertOk()->assertHeader('Content-Type', $asset['mime_type']);
        }
        $albumId = $this->getJson('/api/workspace/albums')->assertJsonCount(1, 'data')->json('data.0.id');
        $album = "/api/workspace/albums/$albumId";
        $tracks = $this->getJson($album)->assertOk()->assertJsonPath('status', 'ready')
            ->assertJsonCount(2, 'tracks')->assertJsonPath('issues', [])->json('tracks');
        $this->assertGreaterThanOrEqual(15000, $tracks[1]['duration_ms']);
        $this->getJson('/api/v1/events')->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.status', 'draft')->assertJsonPath('events.0.url', null);
        $this->assertDatabaseHas('releases', ['id' => $id, 'published' => false]);
        $this->assertDatabaseCount('media_assets', 2);

        $this->actingAs(User::factory()->create());
        $this->getJson($assets)->assertNotFound();
        $this->getJson($album)->assertNotFound();
        $this->getJson('/api/v1/events')->assertJsonCount(0, 'events');
    }

    public function test_deploy_creates_a_private_artist_once_and_never_prints_the_generated_password(): void
    {
        Storage::fake('local');
        Notification::fake();
        Http::preventStrayRequests();
        $this->app['env'] = 'production';
        config(['demo-account.provision' => true, 'demo-account.jury_email' => 'demo@sleeve.test',
            'demo-account.jury_password' => null]);
        $disk = Storage::disk('local');
        $path = 'jury/demo.txt';

        $this->assertSame(0, Artisan::call('sleeve:provision-demo'));
        $password = $disk->get($path);
        $this->assertSame(32, strlen($password));
        $this->assertStringNotContainsString($password, Artisan::output());
        $this->assertSame(0600, fileperms($disk->path($path)) & 0777);
        $user = User::where('email', 'demo@sleeve.test')->sole();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(Hash::check($password, $user->password));
        $disk->delete($path);
        $this->artisan('sleeve:provision-demo')->assertSuccessful();
        $disk->assertMissing($path);
        $this->assertSame($user->password, $user->fresh()->password);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('albums', 1);
        Notification::assertNothingSent();
    }

    public function test_deploy_respects_environment_opt_out_and_operator_password(): void
    {
        Storage::fake('local');
        $password = Str::random(28);
        config(['demo-account.jury_email' => 'panel@sleeve.test', 'demo-account.jury_password' => $password]);
        $this->artisan('sleeve:provision-demo')->assertSuccessful();
        $this->assertDatabaseCount('users', 0);
        $this->app['env'] = 'production';
        config(['demo-account.provision' => false]);
        $this->artisan('sleeve:provision-demo')->assertSuccessful();
        $this->assertDatabaseCount('users', 0);
        config(['demo-account.provision' => true]);
        $this->artisan('sleeve:provision-demo')->assertSuccessful();
        Storage::disk('local')->assertMissing('jury/panel.txt');
        $user = User::where('email', 'panel@sleeve.test')->sole();
        $this->assertTrue(Hash::check($password, $user->password));
    }

    public function test_existing_account_is_never_claimed_or_verified(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'demo@sleeve.test']);
        $this->seedArtist(Str::random(24));
        $this->assertSame($user->password, $user->fresh()->password);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertDatabaseMissing('artists', ['user_id' => $user->id]);
    }
}
