<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The core migration already owns events, ticket_tiers and merch_products.
        // Keep the new reservation model additive so fresh installs and rollbacks
        // cannot overwrite or destroy existing artist data.
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->onDelete('cascade');
            $table->foreignId('ticket_tier_id')->constrained()->onDelete('cascade');
            $table->string('reservation_code', 32)->unique();
            $table->string('customer_name');
            $table->string('customer_email');
            $table->integer('quantity');
            $table->decimal('total_price', 10, 2);
            $table->enum('status', ['reserved', 'confirmed', 'cancelled'])->default('reserved');
            $table->timestamp('expires_at')->nullable();
            $table->json('customer_data')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'status']);
            $table->index('customer_email');
            $table->index('reservation_code');
        });

        // City requests (for proposed events)
        Schema::create('city_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_id')->constrained()->onDelete('cascade');
            $table->string('city');
            $table->string('country')->default('RO');
            $table->string('email');
            $table->string('name')->nullable();
            $table->text('message')->nullable();
            $table->timestamps();

            $table->index(['artist_id', 'city']);
            $table->index('email');
        });

        Schema::table('albums', function (Blueprint $table) {
            $table->json('site_config')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('albums', function (Blueprint $table) {
            $table->dropColumn('site_config');
        });

        Schema::dropIfExists('city_requests');
        Schema::dropIfExists('reservations');
    }
};
