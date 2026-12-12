<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tiered shows (early bird / GA / VIP) next to the existing free events.
// Additive only: free events keep kind=free and their own reservation table.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $t) {
            $t->string('kind', 16)->default('free'); // free | confirmed | proposed
            $t->string('funding_status', 16)->nullable(); // proposed | confirmed | expired
            $t->integer('fixed_costs_cents')->default(0);
            $t->integer('contribution_cents')->default(0);
            $t->date('reservation_deadline')->nullable();
        });

        Schema::create('show_perks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->unsignedInteger('capacity');
            $t->unsignedInteger('used')->default(0);
            $t->timestamps();
        });

        Schema::table('ticket_tiers', function (Blueprint $t) {
            $t->string('section', 60)->nullable();
            $t->integer('perk_cost_cents')->default(0);
            $t->unsignedSmallInteger('max_per_order')->default(4);
            $t->timestamp('sale_ends_at')->nullable();
            $t->foreignId('shared_perk_id')->nullable()->constrained('show_perks')->nullOnDelete();
            $t->unsignedSmallInteger('position')->default(0);
        });

        Schema::table('reservations', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->integer('contribution_cents')->default(0);
            $t->integer('fee_cents')->default(0);
            $t->string('pass_hash', 64)->nullable()->unique();
            $t->foreignId('campaign_link_id')->nullable();
            // One reservation per fan and tier: a retried checkout returns the original.
            $t->unique(['ticket_tier_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $t) {
            $t->dropUnique(['ticket_tier_id', 'user_id']);
            $t->dropConstrainedForeignId('user_id');
            $t->dropColumn(['contribution_cents', 'fee_cents', 'pass_hash', 'campaign_link_id']);
        });
        Schema::table('ticket_tiers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('shared_perk_id');
            $t->dropColumn(['section', 'perk_cost_cents', 'max_per_order', 'sale_ends_at', 'position']);
        });
        Schema::dropIfExists('show_perks');
        Schema::table('events', function (Blueprint $t) {
            $t->dropColumn(['kind', 'funding_status', 'fixed_costs_cents', 'contribution_cents', 'reservation_deadline']);
        });
    }
};
