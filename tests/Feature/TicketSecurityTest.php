<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Inertia\Middleware;
use Tests\TestCase;

final class TicketSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_map_only_lists_upcoming_public_tickets_and_keeps_unknown_cities_searchable(): void
    {
        $this->actingAs(User::factory()->create());
        $this->putJson('/api/v1/artist', ['name' => 'Sleeve Artist', 'bio' => null])->assertOk();
        $payload = ['title' => 'Live', 'venue' => 'The Stage', 'date' => today()->toDateString(), 'capacity' => 2];
        foreach (['București', 'Unlisted Place', 'Paris', 'Madrid', 'Berlin'] as $city) {
            $id = $this->postJson('/api/v1/events', $payload + ['city' => $city])->assertCreated()->json('id');
            if ($city === 'Paris') continue;
            $urls[$city] = $this->postJson("/api/v1/events/$id/publish", ['publication_consent' => true])->assertOk()->json('url');
            if ($city === 'Madrid') DB::table('events')->where('id', $id)->update(['event_date' => today()->subDay()->toDateString()]);
            if ($city === 'Berlin') $this->deleteJson("/api/v1/events/$id/publish")->assertOk();
        }
        auth()->logout();
        $this->get('/tickets', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(Middleware::class)->version(request())])
            ->assertOk()->assertJsonCount(2, 'props.concerts')->assertJsonPath('props.concerts.0.url', $urls['București'])
            ->assertJsonPath('props.concerts.0.available', 2)->assertJsonPath('props.concerts.0.venue', 'The Stage')
            ->assertJsonPath('props.concerts.0.point', fn ($p) => abs($p[0] - 44.43) < .1 && abs($p[1] - 26.1) < .1)
            ->assertJsonPath('props.concerts.1.point', null)->assertJsonMissingPath('props.concerts.0.id');
    }

    public function test_free_reservations_are_scoped_verified_idempotent_and_capacity_limited(): void
    {
        $owner = User::factory()->create();
        $fan = User::factory()->create();
        $second = User::factory()->create();
        $unverified = User::factory()->unverified()->create();
        $payload = ['title' => 'A live show', 'city' => 'Bucharest', 'venue' => 'The Stage',
            'date' => now()->addWeek()->toDateString(), 'capacity' => 1];
        $this->postJson('/api/v1/events', $payload)->assertUnauthorized();
        $this->actingAs($owner)->postJson('/api/v1/events', $payload)->assertForbidden();
        $this->putJson('/api/v1/artist', ['name' => 'Sleeve Artist', 'bio' => null])->assertOk();
        $id = $this->postJson('/api/v1/events', $payload)->assertCreated()->json('id');
        $this->getJson('/api/v1/events')->assertJsonCount(1, 'events')->assertJsonPath('events.0.status', 'draft');
        // RefreshDatabase may retain the fixture seeded by DemoTest in the suite.
        DB::table('artists')->whereNull('user_id')->where('slug', 'mira-vale')->update(['slug' => 'hidden-demo-fixture']);
        $demoTicketCount = DB::table('tickets')->count();
        $this->getJson('/api/demo')->assertNotFound();
        $this->postJson('/api/demo/publish')->assertNotFound();
        $this->postJson('/api/demo/demands', ['city'=>'Bucharest','email'=>'someone@example.test'])->assertNotFound();
        $this->assertDatabaseHas('events', ['id' => $id, 'status' => 'draft']);
        $endpoint = '/api/v1/events/'.$id.'/publish';
        $this->postJson($endpoint)->assertUnprocessable();
        $this->actingAs($fan)->getJson('/api/v1/events')->assertJsonCount(0, 'events');
        $this->postJson($endpoint, ['publication_consent'=>true])->assertNotFound();
        $this->deleteJson($endpoint)->assertNotFound();
        $this->getJson('/api/v1/events/'.$id.'/reservations')->assertNotFound();
        $url = $this->actingAs($owner)->postJson($endpoint, ['publication_consent'=>true])->assertOk()->json('url');
        $this->postJson($endpoint, ['publication_consent'=>true])->assertJsonPath('url', $url);
        $token = basename($url);
        $reserve = '/api/v1/event-reservations/'.$token;
        $this->app['auth']->guard()->logout();
        $headers = ['X-Inertia'=>'true', 'X-Inertia-Version'=>(string) app(Middleware::class)->version(request())];
        $this->get($url, $headers)->assertOk()->assertJsonPath('component','PublicEvent')
            ->assertHeader('X-Frame-Options','DENY')->assertHeader('Referrer-Policy','no-referrer')->assertHeader('X-Content-Type-Options','nosniff')
            ->assertHeader('Cache-Control','no-store, private')->assertJsonPath('props.event.available',1)->assertJsonPath('props.reference',null)->assertJsonMissingPath('props.event.id');
        $this->postJson($reserve)->assertUnauthorized();
        $this->get($url.'/access')->assertRedirect('/login')->assertSessionHas('ticket.return', $url);
        config(['services.hcaptcha.secret'=>'test-secret','services.hcaptcha.site_key'=>'test-site']);
        Http::fake(['https://api.hcaptcha.com/siteverify'=>Http::response(['success'=>true])]);
        $this->postJson('/api/auth/login', ['email'=>$fan->email,'password'=>'password','captcha_token'=>'token'])->assertOk()->assertJsonPath('redirect',$url);
        $this->actingAs($unverified)->postJson($reserve)->assertForbidden();
        $this->get($url.'/access')->assertRedirect('/verify-email')->assertSessionHas('ticket.return',$url);
        $verification = URL::temporarySignedRoute('verification.verify', now()->addMinutes(10), ['id'=>$unverified->id,'hash'=>sha1($unverified->email)]);
        $this->get($verification)->assertRedirect($url);
        $reference = $this->actingAs($fan)->postJson($reserve)->assertOk()->assertJsonPath('available',0)->json('reference');
        $this->postJson($reserve)->assertOk()->assertJsonPath('reference',$reference)->assertJsonPath('available',0);
        $this->assertDatabaseCount('free_ticket_reservations',1);
        $this->actingAs($second)->postJson($reserve)->assertConflict();
        $this->get($url,$headers)->assertOk()->assertJsonPath('props.reference',null);
        $this->getJson('/api/v1/events/'.$id.'/reservations')->assertNotFound();
        $this->deleteJson($reserve)->assertOk()->assertJsonPath('available',0);
        $this->actingAs($owner)->deleteJson($endpoint)->assertConflict();
        $this->getJson('/api/v1/events/'.$id.'/reservations')->assertOk()->assertJsonPath('reservations.data.0.reference',$reference)
            ->assertJsonMissingPath('reservations.data.0.user_id');
        $this->assertDatabaseHas('events',['id'=>$id,'current_funded_eur'=>0]);
        $this->actingAs($fan)->get($url,$headers)->assertOk()->assertJsonPath('props.reference',$reference);
        $this->deleteJson($reserve)->assertOk()->assertJsonPath('available',1);
        $this->deleteJson($reserve)->assertOk()->assertJsonPath('available',1);
        $this->actingAs($second)->postJson($reserve)->assertOk()->assertJsonPath('available',0);
        $this->deleteJson($reserve)->assertOk();
        $this->actingAs($owner)->deleteJson($endpoint)->assertOk();
        $this->get($url)->assertNotFound();
        $this->postJson($reserve)->assertNotFound();
        $newUrl = $this->postJson($endpoint,['publication_consent'=>true])->assertOk()->json('url');
        $this->assertNotSame($url,$newUrl);
        $this->get($url)->assertNotFound();
        $this->assertDatabaseCount('free_ticket_reservations',0);
        $this->assertDatabaseCount('tickets',$demoTicketCount);
    }
}
