<?php

use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\AppDownloadController;
use App\Http\Controllers\DemoController;
use App\Services\Ai\DemoAiVideo;
use App\Services\TicketAtlas;
use App\Http\Controllers\DemoAttributionController;
use App\Http\Controllers\JackpotDemoController;
use App\Http\Middleware\OnlyDemoMedia;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\DistributionController;
use App\Http\Controllers\MasteringController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\JackpotController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\HubController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\ShowController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\RoyaltyController;
use App\Services\SubscriptionPlans;
use App\Http\Controllers\ArtistSiteController;
use App\Http\Controllers\AttributionController;
use App\Http\Middleware\OwnsWorkspaceResource;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

$marketing = fn (string $section, array $extra = []) => Inertia::render('Marketing', [
    ...$extra,
    'section' => $section,
    'workspaceUrl' => auth()->check() ? (auth()->user()->emailVerificationSatisfied() ? '/workspace' : '/verify-email') : null,
])->toResponse(request())->header('Cache-Control', 'private, no-store');

Route::get('/', fn () => $marketing('home', [
    'downloads' => AppDownloadController::packages(),
    'appVersion' => config('downloads.version'),
]));
Route::get('/downloads/{platform}', AppDownloadController::class)
    ->whereIn('platform', array_keys(config('downloads.packages')))->name('app.download');
Route::get('/highlights', [HubController::class, 'highlights'])->middleware('throttle:45,1,highlights:');
Route::get('/studio', fn () => $marketing('studio'));
Route::get('/jackpot', fn () => $marketing('jackpot'));
Route::get('/tickets', fn (TicketAtlas $atlas) => Inertia::render('TicketPlanet', [
    'concerts' => $atlas->concerts(), 'demo' => app()->environment(['local', 'testing']),
])->toResponse(request())->header('Cache-Control', 'private, no-store'));
Route::get('/distribution', fn () => $marketing('distribution'));
Route::get('/pricing', fn () => $marketing('pricing', ['catalog' => SubscriptionPlans::catalog()]));
foreach (['terms', 'privacy'] as $document) {
    Route::get('/'.$document, fn () => $marketing($document, [
        'operator' => config('app.legal_operator'),
        'contact' => filter_var(config('app.legal_contact'), FILTER_VALIDATE_EMAIL) ?: null,
    ]))->name($document);
}
Route::get('/hub/{token}', [HubController::class, 'page'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:60,1,hub-page:');
Route::get('/hub/{token}/preview', [HubController::class, 'preview'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:120,1,hub-preview:');
Route::get('/r/{token}', [AttributionController::class, 'visit'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:60,1,campaign-visit:');
Route::get('/events/{token}', [TicketController::class, 'page'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:60,1,event-page:');
Route::get('/events/{token}/access', [TicketController::class, 'access'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:20,1,event-access:');
Route::get('/shows/{token}', [ShowController::class, 'page'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:60,1,show-page:');
Route::get('/shows/{token}/access', [ShowController::class, 'access'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:20,1,show-access:');
if (app()->environment(['local', 'testing'])) {
    Route::get('/demo/{tool}', [PromotionController::class, 'demo'])->whereIn('tool', ['pitch', 'marketing']);
    Route::get('/tickets/demo', function (DemoAiVideo $media) {
        $clips = [];
        $catalog = collect($media->catalog())->keyBy('slot');
        foreach (['A', 'B'] as $slot) {
            $ad = $catalog->get($slot)['adUrl'] ?? null;
            if ($ad || is_file(base_path("demo-assets/jackpot-creative-$slot.mp4"))) {
                $clips[$slot] = ['url' => $ad ?: "/tickets/demo/clip/$slot", 'imported' => (bool) $ad];
            }
        }
        return Inertia::render('TicketPlanet', [
            'demo' => true, 'preview' => ['clips' => $clips, 'qr' => \App\Services\Shows::qr('SLEEVE-DEMO-NOT-VALID')],
            'concerts' => [[
                'title' => 'Unde scurte Live', 'artist' => 'Mira Vale', 'city' => 'București', 'venue' => 'Club Atlas',
                'date' => today()->addMonthNoOverflow()->toDateString(), 'point' => [44.432, 26.106],
                'available' => 1, 'currency' => 'RON', 'from_minor' => 15000, 'free' => false,
                'proposed' => true, 'url' => '#vip',
            ]],
        ])->toResponse(request())->header('Cache-Control', 'private, no-store');
    });
    Route::get('/tickets/demo/clip/{slot}', function (string $slot) {
        $path = base_path("demo-assets/jackpot-creative-$slot.mp4");
        abort_unless(is_file($path), 404);
        return response()->file($path, ['Content-Type' => 'video/mp4']);
    })->where('slot', 'A|B');
    Route::view('/album-demo', 'album-demo')->name('albums.demo');
    Route::get('/jackpot-demo', [JackpotDemoController::class, 'index'])->name('jackpot.demo');
    Route::get('/demo/ai-videos/{slot}', fn (string $slot, DemoAiVideo $media) => $media->file($slot))
        ->where('slot', 'A|B|body')->middleware('throttle:90,1');
    Route::get('/demo/ai-ads/{slot}', fn (string $slot, DemoAiVideo $media) => $media->file($slot, true))
        ->where('slot', 'A|B')->middleware('throttle:90,1');
    Route::middleware([OnlyDemoMedia::class, 'throttle:90,1'])->group(function () {
        Route::get('/r/{opaqueId}', [DemoAttributionController::class, 'redirect'])->where('opaqueId', '[A-Za-z0-9]{16}')->name('campaign.redirect');
        Route::get('/fan/{opaqueId}', [DemoAttributionController::class, 'landing'])->where('opaqueId', '[A-Za-z0-9]{16}')->name('campaign.landing');
    });
}
Route::get('/demo', function (DemoController $demo) {
    abort_unless(app()->environment(['local', 'testing']), 404);
    return Inertia::render('Sleeve', ['initial' => $demo->state()]);
});

$authPage = fn (string $mode, array $extra = []) => Inertia::render('Auth', [
    'mode' => $mode,
    'captchaSiteKey' => config('services.hcaptcha.site_key'),
    'captchaLocalBypass' => app()->environment('local') && config('services.hcaptcha.local_bypass') && !config('services.hcaptcha.secret'),
    ...$extra,
]);

Route::middleware('guest')->group(function () use ($authPage) {
    Route::get('/login', fn () => $authPage('login'))->name('login');
    Route::get('/register', fn () => $authPage('register'));
    Route::get('/forgot-password', fn () => $authPage('forgot'))->name('password.request');
    Route::get('/reset-password/{token}', fn (Request $request, string $token) => $authPage('reset', ['resetToken' => $token, 'email' => $request->query('email', '')]))->name('password.reset');
    Route::get('/two-factor', function (Request $request) use ($authPage) {
        return $request->session()->has('mfa.pending') ? $authPage('challenge') : redirect('/login');
    });
    Route::prefix('api/auth')->controller(SessionController::class)->group(function () {
        Route::post('/register', 'register')->middleware('throttle:5,60,register:');
        Route::post('/login', 'login')->middleware('throttle:20,1,login:');
        Route::post('/forgot', 'forgot')->middleware('throttle:5,10,forgot:');
        Route::post('/reset', 'reset')->middleware('throttle:5,10,reset:');
        Route::post('/challenge', 'challenge')->middleware('throttle:10,5,challenge:');
    });
});

Route::middleware('auth')->group(function () use ($authPage) {
    Route::get('/verify-email', fn () => $authPage('verify'))->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', function (EmailVerificationRequest $request) {
        $request->fulfill();
        return redirect(SessionController::verifiedDestination($request));
    })->middleware(['signed', 'throttle:6,1,verify:'])->name('verification.verify');
    Route::post('/api/auth/resend', [SessionController::class, 'resend'])->middleware('throttle:3,10,resend:');
    Route::post('/api/auth/logout', [SessionController::class, 'logout']);
});

Route::middleware(['auth', 'verified'])->group(function () use ($authPage) {
    Route::get('/workspace/{tool}', [PromotionController::class, 'page'])->whereIn('tool', ['pitch', 'marketing']);
    Route::get('/workspace/subscription', [SubscriptionController::class, 'page']);
    Route::get('/workspace/royalties', [RoyaltyController::class, 'page']);
    Route::get('/api/workspace/royalties/export', [RoyaltyController::class, 'export'])->middleware('throttle:10,1,royalty-export:');
    Route::post('/api/workspace/royalties/reports', [RoyaltyController::class, 'report'])->middleware('throttle:30,1,royalty-report:');
    Route::post('/api/workspace/royalties/payouts', [RoyaltyController::class, 'withdraw'])->middleware('throttle:10,1,royalty-payout:');
    Route::post('/api/workspace/subscription/checkout', [SubscriptionController::class, 'checkout'])
        ->middleware('throttle:12,1,mock-checkout:');
    Route::redirect('/workspace/tickets', '/tickets/artist');
    Route::redirect('/workspace/shows', '/tickets/artist');
    Route::get('/tickets/artist', [ShowController::class, 'workspace']);
    Route::get('/tickets/artist/free', function (Request $request) {
        if (!\Illuminate\Support\Facades\DB::table('artists')->where('user_id', $request->user()->id)->exists()) {
            return redirect('/workspace/artist');
        }
        return Inertia::render('TicketsWorkspace');
    });
    Route::get('/workspace/site', fn () => Inertia::render('SiteBuilder'));
    Route::get('/workspace/merch', fn () => Inertia::render('MerchWorkspace'));
    Route::get('/workspace/site/preview', [\App\Http\Controllers\ArtistController::class, 'preview']);
    Route::get('/workspace', [WorkspaceController::class, 'page']);
    Route::get('/workspace/jackpot', [WorkspaceController::class, 'page']);
    Route::get('/workspace/distribution', fn () => Inertia::render('DistributionWorkspace'));
    Route::get('/workspace/albums', fn (Request $request) => $request->has('release')
        ? app(WorkspaceController::class)->page($request)
        : Inertia::render('Albums', [
        'name' => \Illuminate\Support\Facades\DB::table('artists')->where('user_id', $request->user()->id)->value('name') ?: $request->user()->name,
    ]));
    Route::prefix('api/workspace/albums')->name('workspace.')->middleware('throttle:120,1,album:')
        ->group(__DIR__.'/album-actions.php');
    Route::prefix('api/workspace/albums/{releaseId}/ai')->whereNumber('releaseId')
        ->name('workspace.album-ai.')->controller(\App\Http\Controllers\WorkspaceAiController::class)->group(function () {
            Route::get('/', 'options')->name('options')->middleware('throttle:60,1,album-ai-options:');
            Route::post('/{action}', 'submit')->whereIn('action', ['cover-draft', 'cover-design'])->name('submit')
                ->middleware('throttle:6,10,workspace-ai:');
            Route::post('/cover-draft/{requestId}', 'coverResult')->whereUuid('requestId')->name('result')
                ->middleware('throttle:15,1,workspace-ai-result:');
            Route::get('/cover-draft/{requestId}/image', 'albumCoverImage')->whereUuid('requestId')->name('image')
                ->middleware('throttle:15,1,album-ai-image:');
        });
    Route::get('/account', fn (Request $request) => Inertia::render('Account', [
        'email' => $request->user()->email, 'mfaEnabled' => (bool) $request->user()->two_factor_enabled,
    ]));
    Route::prefix('api/auth')->controller(SessionController::class)->middleware('throttle:6,5,account:')->group(function () {
        Route::post('/mfa/begin', 'beginMfa');
        Route::post('/mfa/enable', 'enableMfa');
        Route::post('/mfa/disable', 'disableMfa');
        Route::post('/password', 'changePassword');
    });
    // Media players make multiple range requests for a single playback.
    Route::prefix('api/v1')->middleware(OwnsWorkspaceResource::class)->group(function () {
        Route::get('/releases/{releaseId}/assets', [AssetController::class, 'index'])
            ->whereNumber('releaseId')->middleware('throttle:60,1,workspace-assets:');
        Route::get('/releases/{releaseId}/projects', [WorkspaceController::class, 'projects'])
            ->whereNumber('releaseId')->middleware('throttle:60,1,workspace-projects:');
        Route::get('/releases/{releaseId}/assets/{assetId}/preview', [JackpotController::class, 'preview'])
            ->whereNumber(['releaseId', 'assetId'])->middleware('throttle:120,1,workspace-preview:');
        Route::get('/jobs/{jobId}/export', [WorkspaceController::class, 'export'])
            ->whereNumber('jobId')->middleware('throttle:60,1,workspace-export:');
    });

    Route::prefix('api/v1')->middleware('throttle:60,1,workspace:')->group(function () {
        Route::get('/events', [TicketController::class, 'index']);
        Route::post('/events', [TicketController::class, 'create'])->middleware('throttle:10,10,event-create:');
        Route::get('/events/{eventId}/reservations', [TicketController::class, 'reservations'])->whereNumber('eventId');
        Route::post('/events/{eventId}/publish', [TicketController::class, 'publish'])->whereNumber('eventId')->middleware('throttle:10,10,event-publish:');
        Route::delete('/events/{eventId}/publish', [TicketController::class, 'unpublish'])->whereNumber('eventId');
        Route::post('/event-reservations/{token}', [TicketController::class, 'reserve'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:10,1,event-reserve:');
        Route::delete('/event-reservations/{token}', [TicketController::class, 'cancel'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:10,1,event-cancel:');
        Route::get('/shows', [ShowController::class, 'index']);
        Route::post('/shows', [ShowController::class, 'create'])->middleware('throttle:10,10,show-create:');
        Route::post('/shows/{id}/publish', [ShowController::class, 'publish'])->whereNumber('id')->middleware('throttle:10,10,show-publish:');
        Route::post('/shows/{id}/check', [ShowController::class, 'check'])->whereNumber('id')->middleware('throttle:120,1,show-check:');
        Route::post('/show-reservations/{token}', [ShowController::class, 'reserve'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:10,1,show-reserve:');
        Route::get('/merch', [\App\Http\Controllers\MerchController::class, 'index']);
        Route::post('/merch', [\App\Http\Controllers\MerchController::class, 'create'])->middleware('throttle:10,10,merch-create:');
        Route::get('/merch/{id}/{file}', [\App\Http\Controllers\MerchController::class, 'download'])->whereNumber('id')->where('file', 'mockup|print')->middleware('throttle:60,1,merch-download:');
        Route::get('/artist/site', [ArtistSiteController::class, 'site']);
        Route::post('/artist/site', [ArtistSiteController::class, 'update']);
        Route::post('/artist/site/updates/{update}/retry', [ArtistSiteController::class,'retry'])->whereNumber('update')->middleware('throttle:6,10,site-retry:');
        Route::post('/artist/site/publish', [ArtistSiteController::class, 'publish']);
        Route::post('/artist/site/propose', [ArtistSiteController::class, 'propose'])->middleware('throttle:10,10,site-propose:');
        Route::post('/artist/site/direction', [ArtistSiteController::class, 'direction'])->middleware('throttle:6,10,site-direction:');
        Route::post('/artist/site/assist', [ArtistSiteController::class, 'assist'])->middleware('throttle:6,10,site-assist:');
        Route::get('/releases', [WorkspaceController::class, 'index']);
        Route::post('/releases/from-album/{album}', [WorkspaceController::class, 'fromAlbum'])
            ->whereNumber('album')->middleware('throttle:30,10,album-release:');
        Route::post('/releases', [WorkspaceController::class, 'create'])->middleware('throttle:10,10,release-create:');
        Route::middleware(OwnsWorkspaceResource::class)->group(function () {
            Route::patch('/releases/{releaseId}', [WorkspaceController::class, 'update'])->whereNumber('releaseId');
            Route::get('/releases/{releaseId}/readiness', \App\Http\Controllers\ReleaseReadinessController::class)->whereNumber('releaseId');
            Route::get('/releases/{releaseId}/tracklist', [\App\Http\Controllers\ReleaseTracklistController::class, 'show'])->whereNumber('releaseId');
            Route::put('/releases/{releaseId}/tracklist', [\App\Http\Controllers\ReleaseTracklistController::class, 'save'])->whereNumber('releaseId');
            require __DIR__.'/workspace-ai.php';
            Route::post('/releases/{releaseId}/album-track', \App\Http\Controllers\AlbumTrackImportController::class)
                ->whereNumber('releaseId')->middleware('throttle:60,1,album-import:');
            Route::get('/releases/{releaseId}/distribution', [DistributionController::class, 'show'])->whereNumber('releaseId');
            Route::post('/releases/{releaseId}/distribution', [DistributionController::class, 'submit'])->whereNumber('releaseId')->middleware('throttle:10,10,demo-distribution:');
            Route::post('/releases/{releaseId}/distribution/{platform}/advance', [DistributionController::class, 'advance'])->whereNumber('releaseId')->where('platform', '[a-z0-9_]+');
            Route::post('/releases/{releaseId}/distribution/{platform}/correction', [DistributionController::class, 'correction'])->whereNumber('releaseId')->where('platform', '[a-z0-9_]+');
            Route::post('/releases/{releaseId}/distribution/{platform}/resubmit', [DistributionController::class, 'resubmit'])->whereNumber('releaseId')->where('platform', '[a-z0-9_]+');
            Route::get('/releases/{releaseId}/mastering', [MasteringController::class, 'show'])->whereNumber('releaseId');
            Route::post('/releases/{releaseId}/mastering', [MasteringController::class, 'start'])->whereNumber('releaseId')->middleware('throttle:5,10,mastering-start:');
            Route::post('/releases/{releaseId}/mastering/approve', [MasteringController::class, 'approve'])->whereNumber('releaseId');
            Route::get('/releases/{releaseId}/hub', [HubController::class, 'status'])->whereNumber('releaseId');
            Route::post('/releases/{releaseId}/hub', [HubController::class, 'publish'])->whereNumber('releaseId')->middleware('throttle:10,10,hub-publish:');
            Route::delete('/releases/{releaseId}/hub', [HubController::class, 'unpublish'])->whereNumber('releaseId');
            Route::post('/releases/{releaseId}/campaign-links', [AttributionController::class, 'createLink'])->whereNumber('releaseId')->middleware('throttle:20,10,campaign-create:');
            Route::delete('/releases/{releaseId}/assets/{assetId}', \App\Http\Controllers\RemoveJackpotAssetController::class)
                ->whereNumber(['releaseId', 'assetId']);
            Route::post('/releases/{releaseId}/assets', [AssetController::class, 'upload'])->whereNumber('releaseId')->middleware('throttle:10,10,asset-upload:');
            Route::post('/releases/{releaseId}/jackpot', [JackpotController::class, 'generate'])->whereNumber('releaseId')->middleware('throttle:5,10,render-create:');
            Route::get('/jackpot/{projectId}', [JackpotController::class, 'show'])->whereNumber('projectId');
            Route::get('/jobs/{jobId}', [JobController::class, 'status'])->whereNumber('jobId');
        });
    });
});

require __DIR__.'/artist.php';
