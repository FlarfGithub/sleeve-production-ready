<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curator_pitches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('release_id')->constrained()->cascadeOnDelete();
            $t->integer('curator_id')->nullable();
            $t->string('curator_name', 120);
            $t->text('pitch_text');
            $t->string('status', 32)->default('submitted'); // submitted|accepted|rejected|no_response
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('response_at')->nullable();
            $t->text('response_message')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curator_pitches');
    }
};
