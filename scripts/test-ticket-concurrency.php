<?php

use App\Models\User;
use App\Services\ShowBooking;
use App\Services\Shows;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Separate processes need a shared SQLite file. Never use the workspace database.
if (! function_exists('pcntl_fork')) {
    throw new RuntimeException('The pcntl extension is required.');
}
chdir(dirname(__DIR__));
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$path = tempnam(sys_get_temp_dir(), 'sleeve-tickets-');
if (! $path) {
    throw new RuntimeException('No temporary SQLite file.');
}
$parent = getmypid();
register_shutdown_function(function () use ($path, $parent) {
    DB::disconnect();
    if (getmypid() === $parent) {
        unlink($path);
    }
});
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $path,
    'database.connections.sqlite.url' => null, 'cache.default' => 'array', 'mail.default' => 'array', 'queue.default' => 'sync']);
DB::purge('sqlite');
if (DB::connection()->getDatabaseName() !== $path) {
    throw new RuntimeException('Expected isolated SQLite file.');
}
if (Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]) !== 0) {
    throw new RuntimeException('Migration failed.');
}
$owner = User::factory()->create();
$a = DB::table('artists')->insertGetId(['name' => 'Test', 'slug' => 'test', 'user_id' => $owner->id]);
$token = Str::random(32);
$event = DB::table('events')->insertGetId(['public_token' => $token, 'artist_id' => $a, 'title' => 'Test', 'city' => 'Bucuresti', 'venue_name' => 'Club', 'event_date' => today()->addWeek(), 'is_crowdfunded' => true, 'target_budget_eur' => 0, 'current_funded_eur' => 0, 'status' => 'published', 'kind' => 'proposed', 'currency' => 'RON', 'funding_status' => 'proposed', 'fixed_costs_cents' => 10000, 'funding_ends_at' => now()->addMinutes(5)]);
$perk = DB::table('show_perks')->insertGetId(['name' => 'Soundcheck', 'event_id' => $event, 'capacity' => 1]);
$tier = DB::table('ticket_tiers')->insertGetId(['name' => 'VIP', 'event_id' => $event, 'price_eur' => 0, 'price_minor' => 15000, 'processing_cents' => 500, 'platform_fee_cents' => 500, 'perk_cost_cents' => 3000, 'shared_perk_id' => $perk, 'total_capacity' => 1, 'sold_count' => 0]);
$users = User::factory()->count(20)->create();
$orders = [];
foreach ($users as $u) {
    $orders[] = ['tier' => $tier, 'quantity' => 1, 'total_minor' => 15000, 'request_key' => (string) Str::uuid()];
}
DB::purge();
$workers = [];
$start = microtime(true) + 1.5;
for ($i = 0; $i < 21; $i++) {
    $pid = pcntl_fork();
    if ($pid === -1) {
        throw new Exception('fork failed');
    }
    if ($pid) {
        $workers[$i] = $pid;

        continue;
    }
    DB::reconnect();
    usleep(max(0, (int) (($start - microtime(true)) * 1000000)));
    if ($i === 20) {
        Shows::expire();
        exit(0);
    }
    try {
        ShowBooking::reserve($token, $users[$i], $orders[$i]);
        exit(0);
    } catch (HttpException $e) {
        exit($e->getStatusCode() === 409 ? 9 : 2);
    }
}
$wins = [];
$rejects = 0;
foreach ($workers as $i => $pid) {
    pcntl_waitpid($pid, $status);
    if ($i === 20) {
        if ($status !== 0) {
            throw new Exception('Expiry worker failed');
        }

        continue;
    }
    if ($status === 0) {
        $wins[] = $i;
    } elseif (pcntl_wifexited($status) && pcntl_wexitstatus($status) === 9) {
        $rejects++;
    } else {
        throw new Exception('Unexpected child status '.$status);
    }
}
if (count($wins) !== 1 || $rejects !== 19) {
    throw new Exception('Unexpected counts');
}
$winner = $wins[0];
$before = ShowBooking::passes($event, $users[$winner]->id);
ShowBooking::reserve($token, $users[$winner], $orders[$winner]);
if ($before !== ShowBooking::passes($event, $users[$winner]->id)
    || DB::table('show_passes')->count() !== 1 || DB::table('reservations')->count() !== 1
    || DB::table('show_perks')->value('used') !== 1 || DB::table('ticket_tiers')->value('sold_count') !== 1
    || DB::table('events')->value('funding_status') !== 'confirmed') {
    throw new Exception('Bad state');
}
echo "SQLite: 1 winner, 19 conflicts, 1 confirmed pass, stable retry and concurrent expiry sweep\n";
