<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mock_subscription_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('plan', 24);
            $table->unsignedInteger('price_cents');
            $table->timestamp('created_at');
            $table->index(['user_id', 'id']);
        });

        Schema::create('monthly_ai_usage', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->unsignedInteger('used');
            $table->unsignedInteger('live_used');
            $table->primary(['user_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_ai_usage');
        Schema::dropIfExists('mock_subscription_changes');
    }
};
