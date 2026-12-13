<?php

namespace Tests\Feature;

use App\Jobs\GenerateMasteringCandidates;
use App\Jobs\RenderVariantJob;
use App\Models\User;
use App\Services\Jackpot\SceneDetectionService;
use App\Services\Jackpot\VideoRenderService;
use App\Services\Media\MasteringPipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JackpotEditorTest extends TestCase
{
    use RefreshDatabase;

    private string $base;
    private array $input;

    protected function setUp(): void
    {
        parent::setUp();
        $root = sys_get_temp_dir().'/jackpot-editor-'.bin2hex(random_bytes(8));
        File::makeDirectory($root, 0700);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($root));
        config(['filesystems.disks.local.root' => $root]);
        Storage::forgetDisk('local');
        if (!Process::run(['ffmpeg', '-version'])->successful() || !Process::run(['ffprobe', '-version'])->successful()) {
            $this->markTestSkipped('Requires FFmpeg and FFprobe');
        }
        $this->actingAs(User::factory()->create());
        $release = $this->postJson('/api/v1/releases', ['title' => 'Sleeve', 'release_type' => 'single'])->assertCreated()->json('id');
        $this->base = '/api/v1/releases/'.$release;
        $selections = [];
        foreach (['master.wav' => 'sine=duration=17', 'cover.png' => 'color=red:s=240x240'] as $name => $source) {
            $role = pathinfo($name, PATHINFO_FILENAME);
            $path = Storage::disk('local')->path($name);
            Process::run(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', $source, '-frames:v', '1', '-threads', '1', $path])->throw();
            $id = $this->post($this->base.'/assets', [
                'role' => $role, 'file' => new UploadedFile($path, $name, null, null, true), 'rights_consent' => '1',
            ], ['Accept' => 'application/json'])->assertCreated()->json('asset_id');
            $selections[$role] = ['id' => $id];
        }
        $this->input = ['recipe_type' => 'moving_sleeve', 'asset_selections' => $selections, 'music_cues' => ['chorus_start_ms' => 1250]];
    }

    public function test_catalog_checks_beat_window_and_published_ticket_facts(): void
    {
        $api = $this->base.'/jackpot';
        $master = $this->source('master',"aevalsrc='if(lt(mod(t,0.5),0.04),sin(2*PI*440*t),0)':s=8000:d=17",'wav');
        $this->getJson("$api/beats?master=$master&ms=0")->assertOk()->assertJsonPath('bpm',120);
        $this->getJson("$api/beats?master=$master&ms=2100")->assertUnprocessable();
        $show = ['title'=>'Show','city'=>'Iași','venue'=>'Hala','date'=>today()->addWeek()->toDateString(),'capacity'=>100];
        $id = $this->postJson('/api/v1/events',$show)->assertCreated()->json('id');
        $this->postJson("/api/v1/events/$id/publish",['publication_consent'=>true])->assertOk();
        DB::table('events')->where('id',$id)->update(['kind'=>'confirmed']);
        DB::table('ticket_tiers')->where('event_id',$id)->update(['name'=>'Standard','price_eur'=>20]);
        $vip = (array)DB::table('ticket_tiers')->where('event_id',$id)->first();
        unset($vip['id']);
        DB::table('ticket_tiers')->insert(['name'=>'VIP','price_eur'=>40,'position'=>2]+$vip);
        $this->getJson("$api/sources")->assertOk()->assertJsonPath('event.comparison.1','VIP · 40.00 EUR');
        $draft = $this->sequence()+['version'=>0,'variant'=>'A'];
        $draft['sequence']['recipe']=23;
        $draft['sequence']['eventId']=$id;
        $this->putJson("$api/draft",$draft)->assertUnprocessable();
        $lines = ['Iași · '.$show['date'],'Hala','Standard · 20.00 EUR','VIP · 40.00 EUR'];
        $draft['sequence']['captions'] = array_map(fn ($i)=>['startMs'=>3000*$i,'endMs'=>3000*($i+1),'text'=>$lines[$i]],range(0,3));
        $this->putJson("$api/draft",$draft)->assertOk();
        DB::table('ticket_tiers')->where('event_id',$id)->where('name','VIP')->update(['price_eur'=>45]);
        $this->postJson($api,['mode'=>'approved','draftVersion'=>1,'output'=>'A','recipe_type'=>'moving_sleeve'])
            ->assertUnprocessable();
    }

    public function test_catalog_client_drafts_compile_with_the_real_api_contract(): void
    {
        if (!Process::run(['node','--version'])->successful()) $this->markTestSkipped('Requires Node with TypeScript support');
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        Queue::fake();
        $url = $this->base.'/jackpot';
        $release = (int)basename($this->base);
        $cover = $this->input['asset_selections']['cover']['id'];
        $this->source('voice_note','sine=duration=5','wav');
        $this->source('stem','sine=frequency=660:duration=5','wav');
        $this->source('instrumental','sine=frequency=330:duration=5','wav');
        foreach (['bts','phone_clip','music_video'] as $role) {
            $this->source($role,'testsrc2=s=160x240:d=16:r=30','mp4');
        }
        foreach (['blue','green','yellow'] as $i=>$color) {
            $path = Storage::disk('local')->path("$color.png");
            Process::run(['ffmpeg','-v','error','-f','lavfi','-i',"color=$color:s=240x240",'-frames:v','1','-threads','1',$path])->throw();
            $artist = DB::table('releases')->where('id',$release)->value('artist_id');
            app(\App\Services\Media\AssetIngestService::class)->ingest(
                new UploadedFile($path,"$color.png",null,null,true),$artist,$release,$i===0?'cover':'mockup',true,100
            );
        }
        $show = ['title'=>'Show','city'=>'Iași','venue'=>'Hala','date'=>today()->addWeek()->toDateString(),'capacity'=>100];
        $id = $this->postJson('/api/v1/events',$show)->assertCreated()->json('id');
        $this->postJson("/api/v1/events/$id/publish",['publication_consent'=>true])->assertOk();
        DB::table('events')->where('id',$id)->update(['kind'=>'confirmed']);
        DB::table('ticket_tiers')->where('event_id',$id)->update(['name'=>'Standard','price_eur'=>20]);
        $vip = (array)DB::table('ticket_tiers')->where('event_id',$id)->first();
        unset($vip['id']);
        DB::table('ticket_tiers')->insert(['name'=>'VIP','price_eur'=>40,'position'=>2]+$vip);
        $assets = $this->getJson($this->base.'/assets')->assertOk()->json('assets');
        $event = $this->getJson("$url/sources")->assertOk()->json('event');
        $master = $this->input['asset_selections']['master']['id'];
        $script = <<<'JS'
            import {catalog,composeFormat,eligible} from './resources/js/lib/jackpotCatalog.ts';
            import {asDraft,defaultSequence} from './resources/js/lib/jackpotStudio.ts';
            const {assets,event,master,cover}=JSON.parse(process.argv[1]);
            const base={master,cover,cue:0,layout:'inset',palette:'ink',zoom:100,sequence:defaultSequence()};
            const drafts=catalog.map((spec,i)=>{
                const ids=[];
                for(const role of spec.roles){
                    const files=eligible(role,assets,cover);
                    ids.push((files.find(file=>!ids.includes(file.id))??files[0]).id);
                }
                const lines=Object.fromEntries(spec.fields.map(k=>[k,k==='date'?event.date:'Test']));
                return asDraft(composeFormat(base,i+1,assets,ids,lines,true,event,true),'A');
            });
            console.log(JSON.stringify(drafts));
            JS;
        $json = Process::path(base_path())->run(['node','--input-type=module','-e',$script,
            json_encode(compact('assets','event','master','cover'),JSON_THROW_ON_ERROR)])->throw()->output();
        $drafts = json_decode($json,true,flags:JSON_THROW_ON_ERROR);
        $this->assertCount(28,$drafts);
        $version=0;
        foreach ($drafts as $index=>$draft) {
            $version=$this->putJson("$url/draft?studio=1",compact('version')+$draft)->assertOk()->json('version');
            $response=$this->postJson($url,['recipe_type'=>'moving_sleeve','mode'=>'approved','draftVersion'=>$version,'output'=>'A'])
                ->assertAccepted()->json();
            $data=json_decode(DB::table('jackpot_timelines')->find($response['timeline_id'])->timeline_data,true);
            $this->assertSame($index+1,$data['edit']['sequence']['recipe']);
            $this->assertSame($index===14?6000:15000,$data['durationMs']);
            DB::table('render_jobs')->where('timeline_id',$response['timeline_id'])->update(['status'=>'completed']);
        }
        Queue::assertPushed(RenderVariantJob::class,28);
    }

    public function test_catalog_merch_render_and_hub_respect_permission_changes(): void
    {
        $api = $this->base.'/jackpot';
        $release = (int)basename($this->base);
        $asset = DB::table('media_assets')->find($this->input['asset_selections']['cover']['id']);
        $key = "merch/$release/item.png";
        Storage::disk('local')->copy($asset->object_key,$key);
        $product = DB::table('merch_products')->insertGetId([
            'artist_id'=>$asset->artist_id,'release_id'=>$release,'product_type'=>'shirt','mockup_url'=>$key,
            'print_artwork_url'=>$key,'price_eur'=>20,'dpi_verified'=>true,'allow_concert_pickup'=>false,
        ]);
        $this->postJson("$api/mockup",compact('product'))->assertUnprocessable();
        $mockup = $this->postJson("$api/mockup",['product'=>$product,'consent'=>true])->assertOk()->json('id');
        $draft = $this->sequence()+['version'=>0,'variant'=>'A'];
        $draft['sequence']['recipe']=19;
        $draft['sequence']['cuts']=[175,278];
        $draft['sequence']['proof']=true;
        $this->putJson("$api/draft",$draft)->assertUnprocessable();
        $draft['sequence']['shots']=[['slot'=>'a','assetId'=>$mockup,'sourceInMs'=>0,'fit'=>'contain','focus'=>50]];
        $draft['sequence']['shots'][]=['slot'=>'two','assetId'=>$mockup,'sourceInMs'=>0,'fit'=>'contain','focus'=>50];
        $this->putJson("$api/draft",$draft)->assertOk();
        $job = $this->postJson($api,['mode'=>'approved','draftVersion'=>1,'output'=>'A','recipe_type'=>'moving_sleeve'])
            ->assertAccepted()->json('render_jobs.0.job_id');
        $this->get("/api/v1/jobs/$job/export")->assertOk();
        $timeline=json_decode(DB::table('jackpot_timelines')->value('timeline_data'),true);
        $this->assertSame([3000,5833,9267,12000],array_column($timeline['sharedBody']['segments'],'startMs'));
        $choice = ['job_id'=>$job,'publication_consent'=>true];
        $hub = $this->postJson($this->base.'/hub',$choice)->assertOk()->json('hub.url');
        $this->get("$hub/preview")->assertOk();
        DB::table('media_assets')->where('id',$mockup)->update(['rights_consent'=>false]);
        $this->get("$hub/preview")->assertNotFound();
        $this->get("/api/v1/jobs/$job/export")->assertNotFound();
        $this->postJson($this->base.'/hub',$choice)->assertUnprocessable();
    }

    public function test_private_preview_requires_ownership_and_consent(): void
    {
        $id = $this->input['asset_selections']['cover']['id'];
        $url = $this->base.'/assets/'.$id.'/preview';
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $master = $this->input['asset_selections']['master']['id'];
        $this->get($this->base.'/assets/'.$master.'/preview', ['Range' => 'bytes=0-99'])
            ->assertStatus(206)->assertHeader('Content-Length', '100');
        $owner = request()->user();
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $second = $this->postJson('/api/v1/releases', ['title' => 'Other', 'release_type' => 'single'])->assertCreated()->json('id');
        $this->get("/api/v1/releases/$second/assets/$id/preview")->assertNotFound();
        $this->actingAs($owner);
        DB::table('media_assets')->where('id', $id)->update(['rights_consent' => false]);
        $this->get($url)->assertNotFound();
    }

    public function test_automatic_batch_uses_uploaded_broll_and_reuses_the_same_jobs(): void
    {
        $path = Storage::disk('local')->path('clip.mp4');
        Process::run(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=blue:s=320x180:d=4', '-c:v', 'libx264', '-threads', '1', $path])->throw();
        $clip = $this->post($this->base.'/assets', [
            'role' => 'phone_clip', 'file' => new UploadedFile($path, 'clip.mp4', null, null, true), 'rights_consent' => '1',
        ], ['Accept' => 'application/json'])->assertCreated()->json('asset_id');
        $this->get($this->base.'/assets/'.$clip.'/preview')->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $body = ['recipe_type' => 'moving_sleeve', 'mode' => 'automatic'];
        $first = $this->postJson($this->base.'/jackpot', $body)->assertAccepted()->assertJsonCount(3, 'render_jobs')->json();
        $again = $this->postJson($this->base.'/jackpot', $body)->assertAccepted()->json();
        $this->assertSame($first['project_id'], $again['project_id']);
        $this->assertSame(array_column($first['render_jobs'], 'job_id'), array_column($again['render_jobs'], 'job_id'));
        $timeline = json_decode(DB::table('jackpot_timelines')->find($first['timeline_id'])->timeline_data, true);
        $this->assertSame($clip, $timeline['variants'][2]['opening']['assetId']);
        $this->assertDatabaseCount('media_exports', 3);
        foreach ($first['render_jobs'] as $job) $this->get('/api/v1/jobs/'.$job['job_id'].'/export')->assertOk();
        $manual = $this->input;
        $manual['asset_selections']['phone_clip'] = ['id' => $clip];
        \Illuminate\Support\Facades\Queue::fake();
        $job = $this->postJson($this->base.'/jackpot', $manual)->assertAccepted()->assertJsonCount(2, 'render_jobs');
        $timeline = json_decode(DB::table('jackpot_timelines')->find($job->json('timeline_id'))->timeline_data, true);
        $this->assertSame($clip, $timeline['variants'][1]['opening']['assetId']);
    }

    public function test_automatic_batch_falls_back_to_three_cover_openings_without_footage(): void
    {
        Queue::fake();
        $result = $this->postJson($this->base.'/jackpot', ['recipe_type' => 'moving_sleeve', 'mode' => 'automatic'])
            ->assertAccepted()->assertJsonCount(3, 'render_jobs');
        $timeline = json_decode(DB::table('jackpot_timelines')->find($result->json('timeline_id'))->timeline_data, true);
        $this->assertSame(['push_in', 'pull_back', 'framed'], array_column(array_column($timeline['variants'], 'opening'), 'effect'));
        $this->assertSame([$this->input['asset_selections']['cover']['id']], array_values(array_unique(array_column(array_column($timeline['variants'], 'opening'), 'assetId'))));
    }

    public function test_automatic_batch_uses_the_approved_release_snapshot_and_rejects_revoked_media(): void
    {
        Queue::fake();
        $source = $this->input['asset_selections']['master']['id'];
        $cover = $this->input['asset_selections']['cover']['id'];
        $run = $this->postJson($this->base.'/mastering', ['source_asset_id' => $source])
            ->assertAccepted()->json('run_id');
        (new GenerateMasteringCandidates($run))->handle(app(MasteringPipeline::class));
        $candidates = DB::table('mastering_candidates')->where('run_id', $run)->get()->keyBy('profile');
        $this->postJson($this->base.'/mastering/approve', ['candidate_id' => $candidates['warm']->id])->assertOk();
        $distribution = $this->postJson($this->base.'/distribution', [
            'cover_asset_id' => $cover, 'artwork_approved' => true, 'platforms' => ['spotify', 'apple_music'],
        ])->assertOk()->assertJsonPath('distribution.revision', 1)->json();
        $this->postJson($this->base.'/mastering/approve', ['candidate_id' => $candidates['clear']->id])->assertOk();

        $path = Storage::disk('local')->path('new.png');
        Process::run(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=blue:s=240x240',
            '-frames:v', '1', '-threads', '1', $path])->throw();
        $newCover = $this->post($this->base.'/assets', [
            'role' => 'cover', 'file' => new UploadedFile($path, 'new.png', test: true), 'rights_consent' => '1',
        ], ['Accept' => 'application/json'])->assertCreated()->json('asset_id');

        $body = ['recipe_type' => 'moving_sleeve', 'mode' => 'automatic'];
        $batch = $this->postJson($this->base.'/jackpot', $body)->assertAccepted()->assertJsonCount(3, 'render_jobs')->json();
        $timeline = json_decode(DB::table('jackpot_timelines')->find($batch['timeline_id'])->timeline_data, true);
        $this->assertSame($candidates['warm']->asset_id, $timeline['audio']['assetId']);
        $this->assertSame($cover, $timeline['variants'][0]['opening']['assetId']);
        $this->assertDatabaseHas('distribution_revisions', [
            'id' => $timeline['approvedRelease']['id'], 'revision' => $distribution['revisions'][0]['revision'],
            'release_id' => DB::table('jackpot_projects')->where('id', $batch['project_id'])->value('release_id'),
        ]);
        $this->assertSame(1, $timeline['approvedRelease']['number']);
        $this->postJson($this->base.'/jackpot', $body)->assertAccepted()->assertJsonPath('project_id', $batch['project_id']);
        Queue::assertPushed(RenderVariantJob::class, 3);

        $firstJob = $batch['render_jobs'][0];
        (new RenderVariantJob($firstJob['job_id'], $batch['timeline_id'], 'A'))->handle(app(VideoRenderService::class));
        $this->get('/api/v1/jobs/'.$firstJob['job_id'].'/export')->assertOk()->assertHeader('Content-Type', 'video/mp4');

        DB::table('media_assets')->where('id', $cover)->update(['rights_consent' => false]);
        $this->postJson($this->base.'/jackpot', $body)->assertUnprocessable();
        Queue::assertPushed(RenderVariantJob::class, 3);
        DB::table('render_jobs')->where('timeline_id', $batch['timeline_id'])->where('status', 'queued')->update(['status' => 'failed']);

        $this->postJson($this->base.'/distribution/apple_music/resubmit', [
            'title' => 'Sleeve revised', 'cover_asset_id' => $newCover, 'artwork_approved' => true,
        ])->assertOk()->assertJsonPath('distribution.revision', 2);
        $updated = $this->postJson($this->base.'/jackpot', $body)->assertAccepted()->json();
        $this->assertNotSame($batch['project_id'], $updated['project_id']);
        $newTimeline = json_decode(DB::table('jackpot_timelines')->find($updated['timeline_id'])->timeline_data, true);
        $this->assertSame(2, $newTimeline['approvedRelease']['number']);
        $this->assertSame($candidates['clear']->asset_id, $newTimeline['audio']['assetId']);
        $this->assertSame($newCover, $newTimeline['variants'][0]['opening']['assetId']);
        Queue::assertPushed(RenderVariantJob::class, 6);
    }

    public function test_invalid_design_does_not_queue(): void
    {
        Queue::fake();
        foreach ([['layout' => 'other'], ['zoom' => 141], ['palette' => 'other'], ['filter' => 'crop']] as $bad) {
            $this->postJson($this->base.'/jackpot', $this->input + ['design' => $bad + ['layout' => 'fit', 'palette' => 'ink', 'zoom' => 100]])->assertUnprocessable();
        }
        Queue::assertNothingPushed();
    }

    public function test_scene_analysis_reuses_only_the_same_source_and_settings(): void
    {
        $asset = $this->input['asset_selections']['cover']['id'];
        DB::table('media_assets')->where('id', $asset)->update(['role' => 'phone_clip', 'mime_type' => 'video/mp4']);
        Process::fake(['*' => Process::sequence()
            ->push(Process::result(errorOutput: 'pts_time:1.5'))
            ->push(Process::result(exitCode: 1))
            ->push(Process::result(errorOutput: 'pts_time:2.5'))
            ->push(Process::result(errorOutput: 'pts_time:3.5'))]);
        $detector = app(SceneDetectionService::class);
        $first = $detector->detectScenes($asset);
        $this->assertSame(1500, $first[1]['time_ms']);
        $this->assertSame($first, $detector->detectScenes($asset));
        Process::assertRanTimes(fn () => true, 1);
        try {
            $detector->detectScenes($asset, 0.6);
            $this->fail('A failed FFmpeg run should not produce a scene result.');
        } catch (\Illuminate\Process\Exceptions\ProcessFailedException) {
            $this->assertDatabaseCount('asset_analyses', 1);
        }
        $this->assertSame(2500, $detector->detectScenes($asset, 0.6)[1]['time_ms']);
        DB::table('media_assets')->where('id', $asset)->update(['sha256' => hash('sha256', 'updated')]);
        $this->assertSame(3500, $detector->detectScenes($asset)[1]['time_ms']);
        Process::assertRanTimes(fn () => true, 4);
    }

    public function test_design_reaches_both_rendered_videos(): void
    {
        $design = ['layout' => 'inset', 'zoom' => 110, 'palette' => 'mint'];
        $result = $this->postJson($this->base.'/jackpot', $this->input + ['design' => $design])->assertAccepted();
        $timeline = json_decode(DB::table('jackpot_timelines')->find($result->json('timeline_id'))->timeline_data, true);
        $this->assertSame(1250, $timeline['audio']['sourceInMs']);
        $this->assertEquals($design, $timeline['design'] ?? null);
        $this->assertDatabaseCount('media_exports', 2);
        $frames = [];
        foreach (DB::table('media_exports')->orderBy('variant_id')->get() as $export) {
            $path = Storage::disk('local')->path($export->export_url);
            foreach ([0, 4, 11] as $time) {
                $frames[$time][] = Process::run(['ffmpeg', '-v', 'error', '-ss', (string) $time, '-i', $path,
                    '-vf', 'scale=108:192', '-frames:v', '1', '-pix_fmt', 'rgb24', '-f', 'rawvideo', '-'])->throw()->output();
            }
        }
        $this->assertNotSame(...$frames[0]);
        $this->assertSame(...$frames[4]);
        $this->assertNotSame($frames[4][0], $frames[11][0]);
        // Mint matte, then the red square. With 80% inset and 110% zoom its left edge is at x=6.48.
        $row = substr($frames[0][0], 96 * 108 * 3);
        $this->assertGreaterThan(190, ord($row[4 * 3 + 1]));
        $this->assertLessThan(40, ord($row[9 * 3 + 1]));
    }

    private function source(string $role, string $signal, string $ext): int
    {
        $path = Storage::disk('local')->path("source-$role.$ext");
        Process::run(['ffmpeg','-v','error','-f','lavfi','-i',$signal,'-threads','1',$path])->throw();
        return $this->post($this->base.'/assets', [
            'role'=>$role, 'file'=>new UploadedFile($path,"$role.$ext",null,null,true), 'rights_consent'=>'1',
        ], ['Accept'=>'application/json'])->assertCreated()->json('asset_id');
    }

    private function sequence(): array
    {
        return $this->input + [
            'design'=>['layout'=>'inset','palette'=>'mint','zoom'=>110],
            'sequence'=>['style'=>'pulse','position'=>'bottom','batch'=>false,'cta'=>'Ascultă acum',
                'captions'=>[['text'=>'Șoapte în noapte','startMs'=>300,'endMs'=>4250]]],
        ];
    }

    public function test_studio_sequence_checks_sources_and_revisions_before_rendering(): void
    {
        Queue::fake();
        $url = $this->base.'/jackpot';
        $draft = $this->sequence() + ['version'=>0,'variant'=>'A'];
        $this->putJson("$url/draft?studio=1", $draft)->assertOk()->assertJsonPath('version',1);
        $this->putJson("$url/draft?studio=1", $draft)->assertStatus(409);
        $draft['version'] = 1;
        $draft['sequence']['cta'] = 'Final';
        $this->putJson("$url/draft?studio=1", $draft)->assertOk()->assertJsonPath('version',2);
        $this->getJson("$url/draft?studio=1")->assertJsonPath('history.1.draft.sequence.cta','Ascultă acum');
        foreach ([
            ['intro'=>['assetId'=>$this->input['asset_selections']['master']['id'],'sourceInMs'=>0,'level'=>80]],
            ['captions'=>[['text'=>'{bad}','startMs'=>0,'endMs'=>1200]]],
            ['cta'=>"bad\\Ncode"],
            ['captions'=>[['text'=>'one','startMs'=>0,'endMs'=>2000],['text'=>'two','startMs'=>1500,'endMs'=>2700]]],
            ['shots'=>[['slot'=>'one','assetId'=>999999,'sourceInMs'=>0,'fit'=>'cover','focus'=>0]]],
        ] as $patch) {
            $input = $this->sequence();
            $input['sequence'] = $patch + $input['sequence'];
            $this->postJson($url,$input)->assertUnprocessable();
        }
        Queue::assertNothingPushed();
    }

    public function test_gemini_receipt_is_scoped_to_the_saved_revision_and_validates_all_scene_ids(): void
    {
        $base = $this->base.'/jackpot';
        $this->putJson($base.'/draft',$this->sequence()+['variant'=>'A','version'=>0])->assertOk();
        $video = $this->source('bts','testsrc2=s=160x240:d=5:r=30','mp4');
        config(['sleeve-ai.mode'=>'fal','sleeve-ai.workspace_providers'=>['gemini'],'services.gemini.api_key'=>'test-only']);
        $idea = ['a'=>'S0','b'=>'cover','one'=>'cover','two'=>'cover','three'=>'cover','cue'=>'0','reason'=>'Start on the first shot.',
            'layout'=>'inset','style'=>'clean','position'=>'middle','cta'=>'Ascultă piesa'];
        $ideas = array_map(fn($palette)=>$idea+compact('palette'),['ink','mint','ice']);
        $response = fn($ideas)=>['candidates'=>[['content'=>['parts'=>[['text'=>json_encode(compact('ideas'))]]]]]];
        $otherClip = $this->source('phone_clip','testsrc2=s=320x240:d=5:r=30','mp4');
        $multi = $ideas;
        $multi[1]['one']='S1';
        $invalid = $ideas;
        $invalid[1]['two']='S900';
        \Illuminate\Support\Facades\Http::fake(['generativelanguage.googleapis.com/*'=>\Illuminate\Support\Facades\Http::sequence()
            ->push($response($ideas))->push($response($invalid))->push($response($multi))]);
        $payload = ['operation'=>'ideas','estimate'=>10,'language'=>'ro','consent'=>true,'frames'=>true,'video'=>$video,'version'=>1];
        $this->postJson("$base/requests",['consent'=>false]+$payload)->assertUnprocessable();
        $this->postJson("$base/requests",['version'=>2]+$payload)->assertConflict();
        $this->postJson("$base/requests",['estimate'=>1]+$payload)->assertConflict();
        \Illuminate\Support\Facades\Http::assertNothingSent();
        foreach ([1,2] as $try) $this->postJson("$base/requests",$payload)->assertOk()->assertJsonPath('state','ready')
            ->assertJsonCount(3,'result.ideas')->assertJsonPath('result.ideas.1.shots.0.assetId',$video);
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        $this->postJson("$base/requests",['brief'=>'other']+$payload)->assertOk()->assertJsonPath('state','failed');
        unset($payload['video']);
        $this->postJson("$base/requests",['videos'=>[$video,$video]]+$payload)->assertUnprocessable();
        $this->postJson("$base/requests",['videos'=>[$video,$otherClip]]+$payload)->assertOk()->assertJsonPath('state','ready')
            ->assertJsonPath('result.ideas.1.shots.1.assetId',$otherClip);
        $this->getJson("$base/requests")->assertOk()->assertJsonCount(3,'items')->assertJsonPath('reserved',30);
        $this->assertDatabaseHas('monthly_ai_usage', ['user_id' => auth()->id(), 'used' => 6, 'live_used' => 6]);
        $this->actingAs(User::factory()->create())->getJson("$base/requests")->assertNotFound();
    }

    public function test_signed_fal_callback_recovers_a_timeout_once_without_resubmission(): void
    {
        Queue::fake();
        config(['queue.default'=>'database','sleeve-ai.mode'=>'fal','sleeve-ai.workspace_providers'=>['fal'],
            'sleeve-ai.fal.key'=>'test-only','sleeve-ai.fal.callback_user'=>'studio',
            'sleeve-ai.fal.callback_origin'=>'https://studio.example.test']);
        $keys = sodium_crypto_sign_keypair();
        $x = rtrim(strtr(base64_encode(sodium_crypto_sign_publickey($keys)),'+/','-_'),'=');
        \Illuminate\Support\Facades\Http::fake([
            'queue.fal.run/*'=>\Illuminate\Support\Facades\Http::response([],504),
            'rest.fal.ai/*'=>\Illuminate\Support\Facades\Http::response(['keys'=>[['x'=>$x]]]),
        ]);
        $base=$this->base.'/jackpot';
        $this->putJson($base.'/draft',$this->sequence()+['variant'=>'A','version'=>0])->assertOk();
        $body=['operation'=>'insert','estimate'=>420,'brief'=>'Golden light','version'=>1,'language'=>'ro','consent'=>true];
        $attempt=$this->postJson("$base/requests",$body)->assertOk()->assertJsonPath('state','uncertain')->json('id');
        $url=\App\Services\Jackpot\FalNotification::url($attempt);
        \Illuminate\Support\Facades\Http::assertSent(fn($request)=>str_contains(urldecode($request->url()),'fal_webhook='.$url));
        $path=parse_url($url,PHP_URL_PATH);
        $id=(string)\Illuminate\Support\Str::uuid();
        $data=['request_id'=>$id,'status'=>'OK','payload'=>['video'=>['url'=>'https://example.test/untrusted']]];
        $time=now()->timestamp;
        $signature=sodium_crypto_sign_detached(implode("\n",[$id,'studio',$time,hash('sha256',json_encode($data))]),sodium_crypto_sign_secretkey($keys));
        $headers=['X-Fal-Webhook-Request-Id'=>$id,'X-Fal-Webhook-User-Id'=>'studio',
            'X-Fal-Webhook-Timestamp'=>(string)$time,'X-Fal-Webhook-Signature'=>bin2hex($signature)];
        $this->postJson($path,$data,['X-Fal-Webhook-Timestamp'=>(string)($time-301)]+$headers)->assertForbidden();
        $this->postJson($path,['status'=>'ERROR']+$data,$headers)->assertForbidden();
        Queue::assertNothingPushed();
        foreach ([1,2] as $try) $this->postJson($path,$data,$headers)->assertNoContent();
        Queue::assertPushed(\App\Jobs\ReconcileJackpotInsert::class,1);
        $this->postJson("$base/requests",$body)->assertOk()->assertJsonPath('state','pending');
        $this->assertDatabaseHas('jackpot_requests',['id'=>$attempt,'state'=>'pending','remote_id'=>$id]);
        $this->getJson("$base/requests")->assertJsonPath('credits.liveUsed',30)->assertDontSee($id);
        \Illuminate\Support\Facades\Http::assertSentCount(2);
    }

    public function test_fal_insert_is_polled_once_imported_privately_and_not_automatically_applied(): void
    {
        $base = $this->base.'/jackpot';
        $this->putJson($base.'/draft',$this->sequence()+['variant'=>'A','version'=>0])->assertOk();
        $path = Storage::disk('local')->path('output.mp4');
        Process::run(['ffmpeg','-v','error','-f','lavfi','-i','testsrc2=s=160x240:d=3:r=30','-threads','1',$path])->throw();
        $id = (string)\Illuminate\Support\Str::uuid();
        config(['sleeve-ai.mode'=>'fal','sleeve-ai.workspace_providers'=>['fal'],'sleeve-ai.fal.key'=>'test-only']);
        \Illuminate\Support\Facades\Http::fake([
            'queue.fal.run/*'=>\Illuminate\Support\Facades\Http::sequence()->push(['request_id'=>$id])
                ->push(['status'=>'IN_PROGRESS'])->push(['status'=>'COMPLETED'])->push(['video'=>['url'=>'https://v3.fal.media/result.mp4']]),
            'v3.fal.media/*'=>\Illuminate\Support\Facades\Http::response(file_get_contents($path),200,['Content-Type'=>'video/mp4']),
        ]);
        $body = ['operation'=>'insert','estimate'=>420,'brief'=>'Night lights','version'=>1,'language'=>'ro','consent'=>true];
        foreach ([1,2] as $try) $local = $this->postJson("$base/requests",$body)->assertOk()->assertJsonPath('state','pending')->json('id');
        $check = "$base/requests/$local/check";
        $this->postJson($check)->assertOk()->assertJsonPath('state','pending');
        $asset = $this->postJson($check)->assertOk()->assertJsonPath('state','ready')->json('result.assetId');
        $this->postJson($check)->assertOk()->assertJsonPath('result.assetId',$asset);
        $this->getJson("$base/requests")->assertJsonPath('reserved',420)->assertDontSee($id);
        $this->postJson("$base/requests", ['brief'=>'Another scene'] + $body)->assertStatus(429)->assertJsonValidationErrors('credits');
        $this->assertDatabaseHas('monthly_ai_usage', ['user_id' => auth()->id(), 'used' => 30, 'live_used' => 30]);
        $this->assertDatabaseCount('jackpot_requests', 1);
        $this->assertDatabaseHas('media_assets',['id'=>$asset,'role'=>'ai_insert']);
        $this->get($this->base."/assets/$asset/preview")->assertOk();
        $this->getJson("$base/draft?studio=1")->assertJsonPath('version',1)->assertJsonMissingPath('draft.sequence.shots');
        \Illuminate\Support\Facades\Http::assertSentCount(5);
    }

    public function test_studio_delivery_profiles_export_real_decodable_media(): void
    {
        foreach (['canvas'=>[576,1024], 'feed'=>[1080,1350], 'square'=>[1080,1080], 'wide'=>[1920,1080]] as $index=>$size) {
            $input = $this->sequence() + ['version'=>$version ?? 0, 'variant'=>'A'];
            $input['sequence']['profile'] = $index;
            $input['sequence']['posterMs'] = 13700;
            $url = $this->base.'/jackpot';
            $version = $this->putJson("$url/draft?studio=1", $input)->assertOk()->json('version');
            $job = $this->postJson($url, ['mode'=>'approved','recipe_type'=>'moving_sleeve','draftVersion'=>$version,'output'=>'A'])
                ->assertAccepted()->assertJsonCount(1,'render_jobs')->json('render_jobs.0.job_id');
            $file = $this->get("/api/v1/jobs/$job/export")->assertOk()->baseResponse->getFile()->getPathname();
            $streams = json_decode(Process::run(['ffprobe','-v','error','-of','json','-show_streams',$file])->throw()->output(),true)['streams'];
            $this->assertSame($size, [$streams[0]['width'],$streams[0]['height']]);
            $this->assertSame($index==='canvas'?180:450,(int)$streams[0]['nb_frames']);
            $this->assertCount($index==='canvas'?1:2,$streams);
            $this->get("/api/v1/jobs/$job/export?format=poster")->assertOk();
            if ($index==='canvas') $this->get("/api/v1/jobs/$job/export?format=srt")->assertNotFound();
        }
    }

    public function test_artist_reviews_a_single_version_and_only_failed_jobs_retry(): void
    {
        Queue::fake();
        $url = $this->base.'/jackpot';
        $draft = $this->sequence() + ['version'=>0, 'variant'=>'B'];
        $clip = $this->source('music_video','testsrc2=s=320x180:d=5:r=30','mp4');
        $draft['sequence'] = [
            'pins'=>['a'], 'shots'=>[['slot'=>'a','assetId'=>$clip,'sourceInMs'=>0,'fit'=>'contain','focus'=>50]],
            'style'=>'words', 'placement'=>'Reels', 'copy'=>'Ascultă piesa',
            'turns'=>[['brief'=>'Final', 'provider'=>'local', 'reason'=>'Only the ending', 'scope'=>'ending']],
        ] + $draft['sequence'];
        $this->putJson("$url/draft?studio=1", $draft)->assertOk()->assertJsonPath('version',1);
        $draft['version'] = 1;
        $draft['sequence']['shots'][0]['focus'] = 80;
        $this->putJson("$url/draft?studio=1", $draft)->assertUnprocessable();
        $draft['sequence']['shots'][0]['focus'] = 50;
        $draft['sequence']['cta'] = 'Un alt final';
        $this->putJson("$url/draft?studio=1", $draft)->assertOk()->assertJsonPath('version',2);
        $request = ['recipe_type'=>'moving_sleeve','mode'=>'approved','draftVersion'=>1,'output'=>'A'];
        $this->postJson($url,$request)->assertConflict();
        $request['draftVersion'] = 2;
        $this->postJson($url,['output'=>'C'] + $request)->assertUnprocessable();
        Queue::assertNothingPushed();
        $export = $this->postJson($url,$request)->assertAccepted()->assertJsonCount(1,'render_jobs')->json();
        $this->assertSame('A',$export['render_jobs'][0]['variant_id']);
        $timeline = json_decode(DB::table('jackpot_timelines')->find($export['timeline_id'])->timeline_data,true);
        $this->assertSame(2,$timeline['draftVersion']);
        $this->assertArrayNotHasKey('turns',$timeline['edit']['sequence']);
        $this->assertSame('Un alt final',$timeline['sharedBody']['cta']['text']);
        $this->assertSame('Ascultă piesa',$timeline['edit']['sequence']['copy']);
        $this->assertStringContainsString('Șoapte', \App\Services\Jackpot\StudioCaptions::ass($timeline));
        $timeline['edit']['sequence']['burn'] = false;
        $this->assertNull(\App\Services\Jackpot\StudioCaptions::ass($timeline));
        $this->assertStringContainsString('Șoapte în noapte',\App\Services\Jackpot\StudioCaptions::subtitles($timeline,'vtt'));
        $this->postJson($url,$request)->assertJsonPath('project_id',$export['project_id']);
        Queue::assertPushed(RenderVariantJob::class,1);
        DB::table('render_jobs')->where('timeline_id',$export['timeline_id'])->update(['status'=>'failed']);
        $this->postJson($url,$request)->assertAccepted()->assertJsonPath('render_jobs.0.status','queued');
        Queue::assertPushed(RenderVariantJob::class,2);
    }

    public function test_private_scene_strip_and_proxy_only_use_eligible_ranges(): void
    {
        $clip = $this->source('bts','testsrc2=s=160x240:d=5:r=30','mp4');
        $url = $this->base."/jackpot/frame?asset=$clip";
        $framing = $this->source('phone_clip','color=black:s=480x240:d=4:r=30,drawbox=x=365:y=40:w=80:h=160:c=white:t=fill','mp4');
        $focus = $this->base."/jackpot/focus?asset=$framing&profile=vertical";
        $this->assertGreaterThan(80,$this->getJson("$focus&ms=0")->assertOk()->json('focus'));
        $this->getJson("$focus&ms=1100")->assertUnprocessable();
        $this->get("$url&ms=1")->assertUnprocessable();
        $this->get("$url&ms=0")->assertOk()->assertHeader('Content-Type','image/jpeg');
        $this->get("$url&ms=2001&kind=clip")->assertUnprocessable();
        $this->get("$url&ms=1000&kind=clip")->assertOk()->assertHeader('Content-Type','video/mp4');
        $this->get("$url&ms=1000&kind=clip",['Range'=>'bytes=0-99'])->assertStatus(206);
        DB::table('media_assets')->where('id',$clip)->update(['rights_consent'=>false]);
        $this->getJson("$url&ms=0")->assertUnprocessable();
        $this->actingAs(User::factory()->create())->get("$url&ms=0")->assertNotFound();
    }

    public function test_c_requires_a_three_opening_draft_and_approval_uses_only_saved_settings(): void
    {
        $url = $this->base.'/jackpot';
        $draft = $this->sequence() + ['version'=>0,'variant'=>'C'];
        $this->putJson("$url/draft", $draft)->assertUnprocessable()->assertJsonValidationErrors('variant');
        $draft['sequence']['batch'] = true;
        $this->putJson("$url/draft", $draft)->assertOk();
        $this->getJson("$url/draft?studio=1")->assertJsonPath('draft.variant','C');
        $this->postJson($url, [
            'recipe_type'=>'moving_sleeve','mode'=>'approved','draftVersion'=>1,'output'=>'C',
            'sequence'=>$this->sequence()['sequence'],
        ])->assertUnprocessable()->assertJsonValidationErrors('sequence');
    }

    public function test_studio_real_voice_and_video_cuts_captions_and_downloads(): void
    {
        $input = $this->sequence();
        $voice = $this->source('voice_note','sine=frequency=700:duration=5','wav');
        $video = $this->source('bts','testsrc2=s=160x240:d=5:r=30','mp4');
        $input['sequence']['intro'] = ['assetId'=>$voice,'sourceInMs'=>500,'level'=>78];
        foreach (['b','one'] as $slot) {
            $input['sequence']['shots'][] = ['slot'=>$slot,'assetId'=>$video,'sourceInMs'=>1000,'fit'=>'cover','focus'=>35];
        }
        $result = $this->postJson($this->base.'/jackpot',$input)->assertAccepted()->json();
        $this->postJson($this->base.'/jackpot',$input)->assertJsonPath('project_id',$result['project_id']);
        $this->assertDatabaseCount('media_exports',2);
        foreach ($result['render_jobs'] as $job) {
            $url = '/api/v1/jobs/'.$job['job_id'].'/export';
            $this->get($url.'?format=poster')->assertOk()->assertHeader('Content-Type','image/jpeg');
            $this->get($url.'?format=srt')->assertOk()->assertSee('00:00:00,300')->assertSee('Șoapte în noapte');
            $this->get($url.'?format=vtt')->assertOk()->assertSee('WEBVTT')->assertSee('Ascultă acum');
            $path = $this->get($url)->assertOk()->baseResponse->getFile()->getPathname();
            foreach (['opening'=>['-t','2','-an'],'body'=>['-ss','3','-an'],'audio'=>['-vn']] as $type=>$args) {
                $hashes[$type][] = Process::run(['ffmpeg','-v','error','-i',$path,...$args,'-f','hash','-'])->throw()->output();
            }
        }
        $this->assertNotSame(...$hashes['opening']);
        $this->assertSame(...$hashes['body']);
        $this->assertSame(...$hashes['audio']);
        $previous = $path;
        $input['sequence']['cta'] = 'Vezi clipul';
        $this->putJson($this->base.'/jackpot/draft?studio=1', $input + ['version'=>0,'variant'=>'B'])->assertOk();
        $revision = $this->postJson($this->base.'/jackpot', [
            'recipe_type'=>'moving_sleeve','mode'=>'approved','output'=>'B','draftVersion'=>1,
        ])->assertAccepted()->assertJsonCount(1,'render_jobs');
        $updated = $this->get('/api/v1/jobs/'.$revision->json('render_jobs.0.job_id').'/export')->assertOk()->baseResponse->getFile()->getPathname();
        foreach ([$previous,$updated] as $media) {
            $frames = Process::run(['ffmpeg','-v','error','-i',$media,'-an','-f','framemd5','-'])->throw()->output();
            $decoded[] = preg_grep('/^0,/', explode("\n", $frames));
        }
        $this->assertCount(450, $decoded[1]);
        $this->assertSame(array_slice($decoded[0],0,360),array_slice($decoded[1],0,360));
        $this->assertNotSame(array_slice($decoded[0],360),array_slice($decoded[1],360));
        $this->assertSame($hashes['audio'][0], Process::run(['ffmpeg','-v','error','-i',$updated,'-vn','-f','hash','-'])->throw()->output());
        DB::table('media_assets')->where('id',$voice)->update(['rights_consent'=>false]);
        $this->get($url)->assertNotFound();
        $this->postJson($this->base.'/jackpot',$input)->assertUnprocessable();
    }

    public function test_lyric_timing_binds_the_approved_excerpt_and_charges_once(): void
    {
        $api = $this->base.'/jackpot';
        $draft = $this->sequence()+['variant'=>'A','version'=>0];
        $this->putJson("$api/draft?studio=1",$draft)->assertOk();
        config(['sleeve-ai.mode'=>'fal','sleeve-ai.workspace_providers'=>['groq'],'services.groq.api_key'=>'mock']);
        \Illuminate\Support\Facades\Http::fake(['api.groq.com/*'=>\Illuminate\Support\Facades\Http::response([
            'text'=>'În zori','words'=>[['word'=>'În','start'=>9.7,'end'=>10],['word'=>'zori','start'=>10,'end'=>13]]
        ])]);
        $body = ['version'=>1,'ms'=>1250,'master'=>$draft['asset_selections']['master']['id'],'consent'=>true];
        $this->postJson("$api/lyric-timing",['consent'=>false]+$body)->assertUnprocessable();
        $this->postJson("$api/lyric-timing",['ms'=>1100]+$body)->assertConflict();
        \Illuminate\Support\Facades\Http::assertNothingSent();
        foreach ([1,2] as $i) $this->postJson("$api/lyric-timing",$body)->assertOk()->assertJsonPath('words.1.endMs',12000);
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        $this->getJson("$api/requests")->assertJsonPath('credits.liveUsed',1);
        $this->getJson("$api/draft?studio=1")->assertJsonPath('draft.sequence.captions.0.text','Șoapte în noapte');
    }

    public function test_studio_planner_only_accepts_evidence_and_never_resends_cached_input(): void
    {
        $base = $this->base.'/jackpot';
        $id = $this->input['asset_selections']['master']['id'];
        $payload = ['master'=>$id,'brief'=>'An icy opening','scope'=>'all'];
        $response = ['cue'=>'0','shot'=>'cover','layout'=>'fit','palette'=>'ice','style'=>'pulse',
            'position'=>'bottom','cta'=>'Listen now','reason'=>'Measured energy at the selected point.'];
        $plan = fn ($fields) => ['candidates'=>[['content'=>['parts'=>[['text'=>json_encode($fields)]]]]]];
        \Illuminate\Support\Facades\Http::fake([
            'generativelanguage.googleapis.com/*'=>\Illuminate\Support\Facades\Http::sequence()
                ->push($plan(['cue'=>'50'] + $response))->push($plan($response)),
            'api.groq.com/*'=>\Illuminate\Support\Facades\Http::response(['text'=>'Nou','words'=>[['word'=>'Nou','start'=>0.2,'end'=>1.2]]]),
        ]);
        config(['sleeve-ai.mode'=>'mock']);
        $this->getJson("$base/evidence?master=$id")->assertOk()->assertJsonCount(68,'bins');
        $this->postJson("$base/plan",$payload)->assertStatus(503);
        \Illuminate\Support\Facades\Http::assertNothingSent();
        config(['sleeve-ai.mode'=>'fal','sleeve-ai.workspace_providers'=>['gemini','groq'],
            'services.gemini.api_key'=>'test-only','services.groq.api_key'=>'test-only']);
        $this->getJson("$base/sources")->assertJsonPath('planner',true)->assertJsonPath('speech',true);
        $this->postJson("$base/plan",$payload)->assertStatus(502);
        foreach ([1,2] as $i) $this->postJson("$base/plan",$payload)->assertOk()->assertJsonPath('palette','ice')->assertJsonPath('shot',null);
        $voice = $this->source('voice_note','sine=frequency=700:duration=5','wav');
        foreach ([1,2] as $i) $this->postJson("$base/speech",['assetId'=>$voice,'sourceInMs'=>500])->assertOk()->assertJsonPath('words.0.startMs',200);
        $this->postJson("$base/speech",['assetId'=>$id,'sourceInMs'=>500])->assertUnprocessable();
        $this->assertDatabaseHas('monthly_ai_usage', ['user_id' => auth()->id(), 'used' => 3, 'live_used' => 3]);
        $this->actingAs(User::factory()->create())->postJson("$base/plan",$payload)->assertNotFound();
        \Illuminate\Support\Facades\Http::assertSentCount(3);
    }
}
