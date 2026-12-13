<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $t) {
            $t->string('currency', 3)->default('EUR');
            $t->string('timezone', 64)->default('UTC');
            $t->timestamp('closes_at')->nullable();
            $t->timestamp('funding_ends_at')->nullable()->index();
            $t->integer('crew_cents')->default(0);
            $t->string('artwork', 16)->default('concert');
        });
        Schema::table('ticket_tiers', function (Blueprint $t) {
            $t->integer('price_minor')->nullable();
            $t->integer('processing_cents')->default(0);
            $t->timestamp('sale_starts_at')->nullable();
            $t->string('pickup')->nullable();
        });
        Schema::table('reservations', function (Blueprint $t) {
            $t->uuid('request_key')->nullable();
            $t->unique(['event_id', 'user_id', 'request_key']);
            $t->json('pricing')->nullable();
        });
        Schema::create('show_passes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('seat');
            $t->unique(['reservation_id', 'seat']);
            $t->string('code', 64)->unique();
            $t->timestamp('checked_in_at')->nullable();
        });
        // Keep existing QR codes valid for the first seat in legacy EUR orders.
        DB::table('reservations')->where('status', 'confirmed')->whereNotNull('pass_hash')
            ->eachById(function ($r) {
                for ($i = 1; $i <= $r->quantity; $i++) {
                    DB::table('show_passes')->insert(['reservation_id' => $r->id, 'seat' => $i,
                        'code' => $i === 1 ? $r->pass_hash : bin2hex(random_bytes(32))]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('show_passes');
        Schema::table('reservations', function (Blueprint $t) {
            $t->dropUnique(['event_id', 'user_id', 'request_key']);
            $t->dropColumn(['request_key', 'pricing']);
        });
        Schema::table('ticket_tiers', fn (Blueprint $t) => $t->dropColumn(['price_minor', 'processing_cents', 'sale_starts_at', 'pickup']));
        Schema::table('events', function (Blueprint $t) {
            $t->dropIndex(['funding_ends_at']);
            $t->dropColumn(['currency', 'timezone', 'closes_at', 'funding_ends_at', 'crew_cents', 'artwork']);
        });
    }
};
