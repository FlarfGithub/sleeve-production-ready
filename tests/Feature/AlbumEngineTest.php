<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AlbumEngineTest extends TestCase
{
    use RefreshDatabase;

    private const ROOT = '/api/v1/albums';

    public function test_approved_album_opens_one_private_release_without_copying_files(): void
    {
        $this->actingAs($owner = User::factory()->create());
        $details = ['title'=>'Orbits', 'release_type'=>'single', 'release_date'=>'2029-06-01'];
        $base = '/api/workspace/albums';
        $id = $this->postJson($base, $details + ['artist'=>'Iris'])->assertCreated()->json('id');
        $open = "/api/v1/releases/from-album/$id";
        $this->postJson($open)->assertUnprocessable();
        $this->postJson("$base/$id/cover", ['cover'=>UploadedFile::fake()->image('art.png', 400, 400)])->assertOk();
        $this->postJson("$base/$id/tracks", $this->audio('Song'))->assertCreated();
        $this->postJson("$base/$id/ready", ['rights_consent'=>true])->assertOk();
        $this->actingAs(User::factory()->create())->postJson($open)->assertNotFound();
        $release = $this->actingAs($owner)->postJson($open)->assertCreated()->json('id');
        $this->postJson($open)->assertOk()->assertJsonPath('id', $release);
        $this->getJson('/api/v1/releases')->assertJsonCount(1, 'releases')->assertJsonPath('releases.0.source_album_id', $id);
        $this->assertDatabaseHas('releases', $details + ['id'=>$release, 'published'=>false]);
        $this->getJson("/api/v1/releases/$release/assets")->assertJsonCount(0, 'assets');
        $this->deleteJson("$base/$id")->assertNoContent();
        $this->assertDatabaseHas('releases', ['id'=>$release, 'source_album_id'=>null]);
    }

    public function test_jackpot_source_removal_respects_owner_release_and_revision_history(): void
    {
        $this->actingAs($owner = User::factory()->create());
        $new = fn () => $this->postJson('/api/v1/releases', ['title'=>'Echo','release_type'=>'ep'])->assertCreated()->json('id');
        $release = $new();
        $other = $new();
        $base = "/api/v1/releases/$release/assets";
        $upload = fn ($role, $size = 400) => $this->postJson($base, ['role'=>$role,'rights_consent'=>true,
            'file'=>UploadedFile::fake()->image('image.png', $size, $size)])->assertCreated()->json('asset_id');
        $cover = $upload('cover');
        $this->deleteJson("$base/$cover")->assertConflict();
        $this->deleteJson("$base/$cover", ['draft_version' => 2])->assertConflict();
        $this->deleteJson("$base/$cover", ['draft_version' => 1])->assertNoContent();
        $this->assertDatabaseHas('releases', ['id' => $release, 'draft_version' => 2]);
        $this->getJson("$base/$cover/preview")->assertNotFound();
        $cover = $upload('cover');
        $id = $upload('mockup');
        $this->deleteJson("/api/v1/releases/$other/assets/$id")->assertNotFound();
        $this->actingAs(User::factory()->create())->deleteJson("$base/$id")->assertNotFound();
        $this->actingAs($owner);
        DB::table('jackpot_drafts')->insert(['release_id'=>$release,'settings'=>json_encode(['history'=>[
            ['draft'=>['asset_selections'=>['cover'=>['id'=>$cover]]]], ['draft'=>['sequence'=>['shots'=>[['assetId'=>$id]]]]],
        ]])]);
        $this->deleteJson("$base/$cover", ['draft_version' => 2])->assertConflict();
        $this->deleteJson("$base/$id")->assertConflict();
        $unused = $upload('mockup', 500);
        $this->deleteJson("$base/$unused")->assertNoContent();
        $this->assertDatabaseMissing('media_assets', ['id'=>$unused]);
        $this->getJson("$base/$id/preview")->assertOk();
    }

    public function test_failed_preview_does_not_leave_a_duplicate_draft_on_retry(): void
    {
        $this->actingAs($owner = User::factory()->create());
        $details = ['title' => 'Echo', 'artist' => 'Mira', 'release_type' => 'single'];
        $disk = Storage::disk('local');
        Storage::shouldReceive('disk')->with('local')->once()->andThrow(new \RuntimeException('Storage unavailable'));
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        $this->postJson('/api/workspace/albums', $details)->assertServerError();
        $this->assertDatabaseMissing('albums', ['user_id' => $owner->id]);
        $this->postJson('/api/workspace/albums', $details)->assertCreated();
        $this->getJson('/api/workspace/albums')->assertJsonCount(1, 'data');
    }

    public function test_album_upgrade_preserves_old_records_and_allows_creation_of_each_format(): void
    {
        $this->actingAs($owner = User::factory()->create());
        $base = '/api/workspace/albums';
        $migration = require database_path('migrations/2026_12_13_000000_add_release_type_to_albums.php');
        $migration->down();
        $id = DB::table('albums')->insertGetId([
            'user_id' => $owner->id, 'title' => 'Original', 'artist' => 'Mira',
        ]);
        $this->artisan('sleeve:check-albums')->assertFailed();

        $migration->up();
        $this->artisan('sleeve:check-albums')->assertSuccessful();
        $this->getJson("$base/$id")->assertOk()
            ->assertJsonPath('title', 'Original')->assertJsonPath('release_type', 'album');

        foreach (['single', 'ep', 'album'] as $type) {
            $draft = $this->postJson($base, [
                'title' => 'Echo', 'artist' => 'Mira', 'release_type' => $type, 'release_date' => null,
            ])->assertCreated()->assertJsonPath('release_type', $type)->assertJsonPath('status', 'draft');
            $this->getJson($base.'/'.$draft->json('id'))->assertOk()->assertJsonPath('release_type', $type);
        }
    }

    public function test_release_type_controls_approval_capacity_and_changes_without_losing_tracks(): void
    {
        $this->actingAs(User::factory()->create());
        $base = '/api/workspace/albums';
        $details = ['title' => 'Echo', 'artist' => 'Mira', 'release_date' => '2028-05-04'];
        $this->postJson($base, $details + ['release_type' => 'other'])->assertJsonValidationErrors('release_type');
        $id = $this->postJson($base, $details + ['release_type' => 'single'])->assertCreated()
            ->assertJsonPath('release_type', 'single')->assertJsonPath('issues.single_track', 'Add one track.')->json('id');
        $url = "$base/$id";
        $this->postJson("$url/cover", ['cover' => UploadedFile::fake()->image('cover.png', 640, 640)])->assertOk();
        $this->postJson("$url/tracks", $this->audio('One'))->assertCreated();
        $this->postJson("$url/ready", ['rights_consent' => true])->assertOk()->assertJsonPath('status', 'ready');
        $this->postJson("$url/tracks", $this->audio('Extra'))->assertJsonValidationErrors('tracks');
        $this->getJson($url)->assertJsonPath('status', 'ready');
        $this->patchJson($url, ['release_type' => 'ep'])->assertOk()->assertJsonPath('status', 'draft')
            ->assertJsonPath('issues.tracks', 'Add at least two tracks.');
        foreach (range(2, 6) as $i) {
            $this->postJson("$url/tracks", $this->audio("Track $i"))->assertCreated();
        }
        $this->postJson("$url/tracks", $this->audio('Extra'))->assertJsonValidationErrors('tracks');
        $this->patchJson($url, ['release_type' => 'single'])->assertJsonValidationErrors('release_type');
        $this->getJson($url)->assertJsonPath('release_type', 'ep')->assertJsonCount(6, 'tracks');
        $this->getJson($base)->assertJsonPath('data.0.release_type', 'ep');
        $this->patchJson($url, ['release_type' => 'album'])->assertOk();
        $this->postJson("$url/tracks", $this->audio('Seven'))->assertCreated()->assertJsonCount(7, 'tracks');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

    }

    public function test_assisted_cover_reopens_with_private_original_layers_and_direct_upload_clears_them(): void
    {
        $this->actingAs($owner = User::factory()->create());
        $base = '/api/workspace/albums';
        $id = $this->postJson($base, ['title'=>'Ferry', 'artist'=>'Mira'])->assertCreated()->json('id');
        $url = "$base/$id";
        $photo = UploadedFile::fake()->image('portrait.jpg', 800, 600);
        $this->postJson("$url/cover", ['cover'=>UploadedFile::fake()->image('final.png',640,640),'photo'=>$photo])
            ->assertUnprocessable()->assertJsonValidationErrors('design');
        $source = hash_file('sha256', $photo->getRealPath());
        $logo = UploadedFile::fake()->image('logo.png', 160, 120);
        $mark = hash_file('sha256', $logo->getRealPath());
        $design = ['version'=>1,'grid'=>'flyer','typography'=>'type','background'=>'#112233','ink'=>'#ffffff',
            'showType'=>true,'grain'=>24,'focalX'=>0.7,'focalY'=>0.5,'titleOffset'=>0];
        $this->post("$url/cover", ['cover'=>UploadedFile::fake()->image('sleeve.png',1600,1600),
            'design'=>json_encode($design), 'photo'=>$photo, 'logo'=>$logo])->assertOk()->assertJsonPath('cover_design.layout.grid','flyer');
        $this->getJson($url)->assertJsonPath('cover_design.layout.focalX',0.7)
            ->assertJsonPath('cover_design.has_photo',true)->assertJsonPath('cover_design.has_logo',true)
            ->assertJsonMissingPath('cover_design.photo_path');
        $layer = $this->get("$url/cover/layers/photo")->assertOk();
        $this->assertSame($source, hash_file('sha256', $layer->baseResponse->getFile()->getPathname()));
        $logoLayer = $this->get("$url/cover/layers/logo")->assertOk();
        $this->assertSame($mark, hash_file('sha256', $logoLayer->baseResponse->getFile()->getPathname()));
        $this->actingAs(User::factory()->create())->get("$url/cover/layers/photo")->assertNotFound();
        $this->actingAs($owner)->post("$url/cover", ['cover'=>UploadedFile::fake()->image('final.png',640,640)])->assertOk()
            ->assertJsonPath('cover_design',null);
        $this->get("$url/cover/layers/photo")->assertNotFound();
        $this->assertCount(1, Storage::disk('local')->allFiles("albums/$id"));
    }

    public function test_cover_filters_and_experimental_layout_round_trip_and_reject_invalid_values(): void
    {
        $this->actingAs(User::factory()->create());
        $base = '/api/workspace/albums';
        $id = $this->postJson($base, ['title' => 'Echo', 'artist' => 'Mira'])->json('id');
        $layout = ['version'=>1,'grid'=>'10-0','typography'=>'8-2','background'=>'#112233','ink'=>'#ffffff',
            'showType'=>true,'grain'=>24,'focalX'=>0.7,'focalY'=>0.5,'titleOffset'=>0,'illustration'=>true,
            'titleEffect'=>'outline','titleEffectColor'=>'#123abc','titleTracking'=>12,'titleUpper'=>true,
            'artistEffect'=>'glow','artistTracking'=>-2,'artistUpper'=>false,
            'fontId'=>'unifrakturmaguntia','artistFont'=>'playfair-display','artistScale'=>1.5,'zoom'=>2,'shade'=>23,
            'brightness'=>113,'saturation'=>0,'contrast'=>124,'hideArtist'=>true,'titleText'=>'Echoes'];
        $send = fn ($values) => $this->postJson("$base/$id/cover", [
            'cover'=>UploadedFile::fake()->image('cover.png',1600,1600), 'design'=>json_encode($values),
        ]);
        $send($layout)->assertOk()->assertJsonPath('cover_design.layout.contrast',124);
        $send(['grid'=>'11-1','zoom'=>0,'shade'=>101,'artistFont'=>'unknown','artistEffect'=>'fade','titleTracking'=>25] + $layout)
            ->assertUnprocessable()->assertJsonValidationErrors(['layout.grid','layout.zoom','layout.shade','layout.artistFont','layout.artistEffect','layout.titleTracking']);
        $this->getJson("$base/$id")->assertJsonPath('cover_design.layout.grid','10-0')->assertJsonPath('cover_design.layout.artistFont','playfair-display')
            ->assertJsonPath('cover_design.layout.titleEffect','outline')->assertJsonPath('cover_design.layout.artistTracking',-2)
            ->assertJsonPath('cover_design.layout.titleUpper',true)->assertJsonPath('cover_design.layout.titleEffectColor','#123abc');
    }

    public function test_album_cover_ai_is_private_and_mock_never_calls_a_provider(): void
    {
        \Illuminate\Support\Facades\Http::fake();
        config(['sleeve-ai.mode' => 'mock']);
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $id = $this->postJson('/api/workspace/albums', ['title' => 'Coast', 'artist' => 'Mira'])->assertCreated()->json('id');
        $ai = "/api/workspace/albums/$id/ai";
        $this->getJson($ai)->assertOk()->assertJsonPath('mode', 'mock')->assertJsonPath('actions.cover-draft', true);
        $this->postJson("$ai/cover-draft", [])->assertUnprocessable();
        $this->postJson("$ai/cover-draft", ['prompt' => 'Night ferry'])->assertExactJson(['provider' => 'mock', 'status' => 'COMPLETED']);
        $this->postJson("$ai/brief", ['prompt' => 'Night ferry'])->assertNotFound();
        $this->actingAs(User::factory()->create())->postJson("$ai/cover-draft", ['prompt' => 'Night ferry'])->assertNotFound();
        $this->actingAs(User::factory()->unverified()->create())->getJson($ai)->assertForbidden();
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_verified_web_album_can_be_ordered_approved_and_simulated_without_external_delivery(): void
    {
        \Illuminate\Support\Facades\Http::fake();
        $base = '/api/workspace/albums';
        $this->getJson($base)->assertUnauthorized();
        $this->actingAs(User::factory()->unverified()->create())->getJson($base)->assertForbidden();
        $this->actingAs($owner = User::factory()->create());
        $id = $this->postJson($base, ['title' => 'Coast', 'artist' => 'Mira', 'release_date' => '2028-04-01'])->assertCreated()->json('id');
        $url = "$base/$id";
        $this->postJson("$url/distribution")->assertUnprocessable();
        $this->postJson("$url/cover", ['cover' => UploadedFile::fake()->image('cover.jpg', 400, 400)])->assertOk();
        $a = $this->postJson("$url/tracks", $this->audio('One'))->assertCreated()->json('tracks.0.id');
        $b = $this->postJson("$url/tracks", $this->audio('Two'))->assertCreated()->json('tracks.1.id');
        $this->putJson("$url/tracks/order", ['track_ids' => [$b, $a]])->assertOk();
        $this->postJson("$url/ready", ['rights_consent' => true])->assertJsonPath('status', 'ready');
        $receipt = $this->postJson("$url/distribution")->assertOk()->assertJsonPath('distribution.mode','simulated')
            ->assertJsonCount(40, 'distribution.platforms')->assertJsonPath('tracks.0.title', 'Two')->json('distribution');
        $this->assertNotNull($receipt['distributed_at']);
        $this->travel(1)->minute();
        $this->postJson("$url/distribution")->assertJsonPath('distribution', $receipt);
        $this->getJson($url)->assertJsonPath('distribution', $receipt);
        $this->actingAs(User::factory()->create())->postJson("$url/distribution")->assertNotFound();
        $this->actingAs($owner)->patchJson("$url/tracks/$a", ['title'=>'After'])->assertJsonPath('status','draft');
        $this->getJson($url)->assertJsonPath('distribution.distributed_at', null);
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_import_copies_only_an_approved_track_and_cover_to_a_private_owned_release(): void
    {
        \Illuminate\Support\Facades\Http::fake();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $base = '/api/workspace/albums';
        $id = $this->postJson($base, ['title'=>'Tides', 'artist'=>'Iris', 'release_date'=>'2029-06-01'])->assertCreated()->json('id');
        $url = "$base/$id";
        $this->postJson("$url/cover", ['cover'=>UploadedFile::fake()->image('cover.jpg', 600, 600)])->assertOk();
        $short = $this->postJson("$url/tracks", $this->audio('Intro'))->assertCreated()->json('tracks.0.id');
        $bytes = 16 * 16000;
        $wav = pack('a4Va4a4VvvVVvva4V', 'RIFF', $bytes+36, 'WAVE', 'fmt ', 16, 1, 1, 8000, 16000, 2, 16, 'data', $bytes);
        $song = UploadedFile::fake()->createWithContent('song.wav', $wav.str_repeat("\0", $bytes));
        $track = $this->postJson("$url/tracks", ['title'=>'Tide', 'audio'=>$song])->assertCreated()->json('tracks.1.id');
        $this->getJson($url)->assertJsonPath('tracks.1.catalog.primary_artist', 'Iris')
            ->assertJsonPath('tracks.1.catalog.credits', 'Iris');
        $catalog = [
            'primary_artist' => 'Iris & Eli', 'credits' => 'Iris, Eli', 'featuring' => 'Sam',
            'explicit' => true, 'language' => 'en-US', 'territories' => 'Worldwide', 'isrc' => 'ZZSLV2600001',
        ];
        $this->patchJson("$url/tracks/$track", ['title'=>'Demo', 'catalog'=>[
            'primary_artist'=>'Iris', 'language'=>'1234', 'isrc'=>'bad',
        ]])->assertJsonValidationErrors(['catalog.language', 'catalog.isrc']);
        $this->patchJson("$url/tracks/$track", ['title'=>'Demo', 'catalog'=>$catalog])->assertOk();
        $this->patchJson("$url/tracks/$short", ['title'=>'Intro', 'catalog'=>$catalog])
            ->assertJsonValidationErrors('catalog.isrc');
        $this->patchJson("$url/tracks/$track", ['title'=>'Tide'])->assertOk()
            ->assertJsonPath('tracks.1.catalog.credits', 'Iris, Eli');
        $release = $this->postJson('/api/v1/releases', ['title'=>'Tide', 'release_type'=>'single'])->assertCreated()->json('id');
        $target = "/api/v1/releases/$release";
        $import = "$target/album-track";
        $data = ['album_id'=>$id, 'track_id'=>$track, 'rights_consent'=>true];
        $this->postJson($import, $data)->assertUnprocessable();
        $this->postJson("$url/ready", ['rights_consent'=>true])->assertOk();
        $this->postJson($import, ['rights_consent'=>false]+$data)->assertUnprocessable();
        $this->postJson($import, ['track_id'=>$short]+$data)->assertUnprocessable();
        $other = User::factory()->create();
        $this->actingAs($other)->postJson($import, $data)->assertNotFound();
        $foreign = $this->postJson('/api/v1/releases', ['title'=>'Elsewhere', 'release_type'=>'single'])->assertCreated()->json('id');
        $this->postJson("/api/v1/releases/$foreign/album-track", $data)->assertNotFound();
        $this->assertDatabaseCount('media_assets', 0);
        $assets = $this->actingAs($owner)->postJson($import, $data)->assertOk()->assertJsonMissingPath('object_key')->json();
        $this->getJson("$target/tracklist")->assertOk()
            ->assertJsonCount(1, 'tracks')->assertJsonPath('tracks.0.title', 'Tide')
            ->assertJsonPath('tracks.0.primary_artist', 'Iris & Eli')
            ->assertJsonPath('tracks.0.credits', 'Iris, Eli')
            ->assertJsonPath('tracks.0.featuring', 'Sam')
            ->assertJsonPath('tracks.0.language', 'en-US')
            ->assertJsonPath('tracks.0.territories', 'Worldwide')
            ->assertJsonPath('tracks.0.isrc', 'ZZSLV2600001')
            ->assertJsonPath('tracks.0.explicit', 1)
            ->assertJsonPath('tracks.0.position', 2)
            ->assertJsonPath('tracks.0.source_asset_id', $assets['master_id']);
        $this->getJson('/api/v1/releases')->assertJsonPath('releases.0.draft_version', 2);
        $this->postJson($import, $data)->assertExactJson($assets);
        $this->getJson('/api/v1/releases')->assertJsonPath('releases.0.draft_version', 2);
        $this->assertDatabaseCount('release_tracklist', 1);
        $this->assertDatabaseCount('media_assets', 2);
        $this->getJson($url)->assertJsonPath('status','ready')->assertJsonPath('distribution.status','draft');
        $this->assertDatabaseHas('releases', ['id'=>$release, 'published'=>false, 'demo_distributed_at'=>null]);
        $this->deleteJson($url)->assertSuccessful();
        foreach (['master_id','cover_id'] as $key) {
            $this->get("$target/assets/{$assets[$key]}/preview")->assertOk();
        }
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_replaying_an_interrupted_upload_preserves_order_and_private_approval(): void
    {
        $this->actingAs(User::factory()->create());
        $base = '/api/workspace/albums';
        $id = $this->postJson($base, ['title'=>'Ocean','artist'=>'Mira','release_date'=>'2030-01-01'])->assertCreated()->json('id');
        $url = "$base/$id";
        $key = ['upload_id'=>(string) \Illuminate\Support\Str::uuid()];
        $this->postJson("$url/tracks", $key + $this->audio('First'))->assertCreated();
        $this->postJson("$url/tracks", $this->audio('Second'))->assertCreated();
        $this->postJson("$url/cover", ['cover'=>UploadedFile::fake()->image('cover.jpg', 600, 600)])->assertOk();
        $this->postJson("$url/ready", ['rights_consent'=>true])->assertOk();
        $this->postJson("$url/tracks", $key + $this->audio('First'))->assertOk()
            ->assertJsonCount(2, 'tracks')->assertJsonPath('tracks.1.title', 'Second')
            ->assertJsonMissingPath('tracks.0.upload_id')->assertJsonPath('status','ready');
        $this->assertCount(3, Storage::disk('local')->allFiles("albums/$id"));
        $this->postJson("$url/tracks", ['upload_id'=>'bad'] + $this->audio('Third'))->assertUnprocessable();
    }

    public function test_binary_track_above_default_php_post_limit_round_trips_and_retries_once(): void
    {
        $this->actingAs(User::factory()->create());
        $base = '/api/workspace/albums';
        $id = $this->postJson($base, ['title' => 'Coast', 'artist' => 'Mira'])->assertCreated()->json('id');
        $url = "$base/$id/tracks";
        $bytes = 9 * 1024 * 1024;
        $audio = pack('a4Va4a4VvvVVvva4V', 'RIFF', $bytes + 36, 'WAVE', 'fmt ', 16, 1, 1, 8000, 16000, 2, 16, 'data', $bytes)
            .str_repeat("\0", $bytes);
        $headers = [
            'CONTENT_TYPE' => 'application/octet-stream',
            'CONTENT_LENGTH' => strlen($audio),
            'HTTP_X_TRACK_TITLE' => rawurlencode('În zbor + 100%'),
            'HTTP_X_UPLOAD_ID' => (string) Str::uuid(),
        ];
        $send = fn () => $this->call('PUT', $url, [], [], [], $headers, $audio);
        $track = $send()->assertCreated()->assertJsonPath('tracks.0.title', 'În zbor + 100%')->json('tracks.0.id');
        $send()->assertOk()->assertJsonCount(1, 'tracks')->assertJsonPath('tracks.0.id', $track);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $download = $this->get("$url/$track/audio")->assertOk()->baseResponse->getFile();
        $this->assertSame(hash('sha256', $audio), hash_file('sha256', $download->getPathname()));
    }

    public function test_binary_album_upload_checks_owner_size_and_actual_audio_before_saving(): void
    {
        Sanctum::actingAs($owner = User::factory()->create());
        $url = $this->draft().'/tracks';
        $audio = $this->audio('Demo')['audio']->get();
        $send = fn ($content, $size = null) => $this->call('PUT', $url, [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream',
            'CONTENT_LENGTH' => $size ?? strlen($content),
            'HTTP_X_TRACK_TITLE' => 'Demo',
            'HTTP_X_UPLOAD_ID' => (string) Str::uuid(),
        ], $content);

        Sanctum::actingAs(User::factory()->create());
        $send($audio)->assertNotFound();
        Sanctum::actingAs($owner);
        $send($audio, 200 * 1024 * 1024 + 1)->assertStatus(413);
        $send($audio, strlen($audio) + 1)->assertUnprocessable()->assertJsonValidationErrors('audio');
        $send('invalid')->assertUnprocessable()->assertJsonValidationErrors('audio');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $send($audio)->assertCreated()->assertJsonPath('tracks.0.duration_ms', 1000);
    }

    public function test_waveform_is_private_and_measures_the_track_in_time_order(): void
    {
        $base = '/api/workspace/albums';
        $this->getJson("$base/1/tracks/1/waveform")->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $album = ['title' => 'Sea', 'artist' => 'Mira'];
        $id = $this->postJson($base, $album)->assertCreated()->json('id');
        $other = $this->postJson($base, $album)->assertCreated()->json('id');
        $header = pack('a4Va4a4VvvVVvva4V', 'RIFF', 16036, 'WAVE', 'fmt ', 16, 1, 1, 8000, 16000, 2, 16, 'data', 16000);
        $pcm = str_repeat("\0", 8000).str_repeat(pack('v4', 0, 16384, 0, -16384), 1000);
        $track = $this->postJson("$base/$id/tracks", [
            'title' => 'Half', 'audio' => UploadedFile::fake()->createWithContent('half.wav', $header.$pcm),
        ])->assertCreated()->json('tracks.0.id');

        $url = "$base/$id/tracks/$track/waveform";
        $response = $this->getJson($url)->assertOk()->assertJsonMissingPath('audio_path');
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $peaks = $response->json('peaks');
        $this->assertCount(240, $peaks);
        $this->assertSame(0, max(array_slice($peaks, 0, 110)));
        $this->assertEqualsWithDelta(0.5, $peaks[180], 0.02);
        $this->assertLessThanOrEqual(1, max($peaks));
        $this->getJson("$base/$other/tracks/$track/waveform")->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
    }

    private function audio(string $title): array
    {
        $wav = pack('a4Va4a4VvvVVvva4V', 'RIFF', 16036, 'WAVE', 'fmt ', 16, 1, 1, 8000, 16000, 2, 16, 'data', 16000);

        return ['title' => $title, 'audio' => UploadedFile::fake()->createWithContent('tone.wav', $wav.str_repeat("\0", 16000))];
    }

    public function test_track_order_must_be_an_exact_permutation_and_removal_compacts_positions(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $url = $this->draft().'/tracks';
        $a = $this->postJson($url, $this->audio('Intro'))->assertCreated()->assertJsonPath('tracks.0.duration_ms', 1000)
            ->assertJsonMissingPath('tracks.0.audio_path')->json('tracks.0.id');
        $b = $this->postJson($url, $this->audio('Outro'))->assertCreated()->json('tracks.1.id');
        $other = $this->draft().'/tracks';
        $this->patchJson("$other/$a", ['title' => 'Wrong'])->assertNotFound();
        $this->deleteJson("$other/$a")->assertNotFound();
        $this->getJson("$other/$a/audio")->assertNotFound();
        foreach ([[$a], [$a, $a], [$b, 999], ['fake' => $a, 'keys' => $b]] as $order) {
            $this->putJson("$url/order", ['track_ids' => $order])->assertUnprocessable();
        }
        $this->patchJson("$url/$a", ['title' => 'New'])->assertJsonPath('tracks.0.title', 'New');
        $this->putJson("$url/order", ['track_ids' => [$b, $a]])->assertOk()->assertJsonPath('tracks.0.id', $b);
        $this->deleteJson("$url/$b")->assertOk()->assertJsonPath('tracks.0.position', 1)->assertJsonCount(1, 'tracks');
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_preview_checks_files_and_consent_and_edits_reset_readiness(): void
    {
        Sanctum::actingAs($owner = User::factory()->create());
        $url = $this->draft();
        $this->postJson("$url/ready", ['rights_consent' => true])->assertUnprocessable()
            ->assertJsonValidationErrors(['cover', 'tracks', 'release_date']);
        $this->patchJson($url, ['release_date' => '2028-06-01'])->assertOk();
        $this->postJson("$url/cover", ['cover' => UploadedFile::fake()->image('art.png', 500, 400)])->assertUnprocessable();
        $this->postJson("$url/tracks", ['title' => 'Noise', 'audio' => UploadedFile::fake()->createWithContent('bad.mp3', 'invalid')])->assertUnprocessable();
        $this->assertEmpty(Storage::disk('local')->allFiles());
        foreach (['art.jpg', 'art.png'] as $name) {
            $this->postJson("$url/cover", ['cover' => UploadedFile::fake()->image($name, 500, 500)])
                ->assertOk()->assertJsonMissingPath('cover_path')->assertJsonPath('has_cover', true);
        }
        $id = $this->postJson("$url/tracks", $this->audio('First'))->assertCreated()->json('tracks.0.id');
        $this->postJson("$url/ready", ['rights_consent' => true])->assertUnprocessable()->assertJsonValidationErrors('tracks');
        $this->postJson("$url/tracks", $this->audio('Second'))->assertCreated();
        $this->getJson("$url/preview")->assertJsonPath('issues', [])->assertJsonPath('duration_ms', 2000);
        $this->postJson("$url/ready", ['rights_consent' => false])->assertUnprocessable()->assertJsonValidationErrors('rights_consent');
        $this->postJson("$url/ready", ['rights_consent' => true])->assertJsonPath('status', 'ready');
        $this->getJson($url)->assertJsonPath('status', 'ready');
        $this->getJson("$url/cover")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->getJson("$url/tracks/$id/audio", ['Range' => 'bytes=0-7'])->assertStatus(206);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("$url/cover")->assertNotFound();
        $this->getJson("$url/tracks/$id/audio")->assertNotFound();
        $this->postJson("$url/tracks", $this->audio('Intrusion'))->assertNotFound();
        $this->postJson("$url/ready", ['rights_consent' => true])->assertNotFound();
        $this->getJson("$url/preview")->assertNotFound();
        Sanctum::actingAs($owner);
        $this->patchJson("$url/tracks/$id", ['title' => 'Changed'])->assertJsonPath('status', 'draft');
        $disk = Storage::disk('local');
        $this->assertCount(3, $disk->allFiles());
        $disk->delete($disk->allFiles()[0]);
        $this->postJson("$url/ready", ['rights_consent' => true])->assertUnprocessable();
        $this->deleteJson($url)->assertNoContent();
        $this->assertEmpty($disk->allFiles());
        $this->assertDatabaseCount('album_tracks', 0);
    }

    public function test_demo_view_is_standalone(): void
    {
        $this->get('/album-demo')->assertOk()->assertSee('Album Engine')->assertSee('indexedDB')->assertSee('Bearer');
    }

    public function test_a_sanctum_bearer_can_create_an_album(): void
    {
        $owner = User::factory()->create();
        $this->withToken($owner->createToken('album-test')->plainTextToken);
        $this->draft();
        $this->assertDatabaseHas('albums', ['user_id' => $owner->id, 'title' => 'Nocturne']);
    }

    private function draft(): string
    {
        $id = $this->postJson(self::ROOT, ['title' => 'Nocturne', 'artist' => 'Mira', 'user_id' => 999, 'status' => 'ready'])
            ->assertCreated()->assertJsonPath('status', 'draft')->assertJsonPath('release_type', 'album')->assertJsonPath('tracks', [])
            ->assertJsonMissingPath('user_id')->json('id');

        return self::ROOT.'/'.$id;
    }

    public function test_albums_are_private_and_only_the_owner_can_manage_them(): void
    {
        $this->getJson(self::ROOT)->assertUnauthorized();
        Sanctum::actingAs($owner = User::factory()->create());
        $this->postJson(self::ROOT, ['title' => ' ', 'release_date' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors(['artist', 'title', 'release_date']);
        $url = $this->draft();
        $this->patchJson($url, ['title' => 'Blue', 'release_date' => '2028-05-04'])->assertOk();
        $this->getJson($url)->assertJsonPath('title', 'Blue')->assertJsonPath('release_date', '2028-05-04');
        $this->getJson(self::ROOT)->assertJsonCount(1, 'data');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson(self::ROOT)->assertJsonCount(0, 'data');
        $this->getJson($url)->assertNotFound();
        $this->patchJson($url, ['title' => 'Other'])->assertNotFound();
        $this->deleteJson($url)->assertNotFound();

        Sanctum::actingAs($owner);
        $this->deleteJson($url)->assertNoContent();
        $this->getJson($url)->assertNotFound();
    }
}
