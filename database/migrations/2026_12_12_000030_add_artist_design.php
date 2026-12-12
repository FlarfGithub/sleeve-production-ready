<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('artists', fn (Blueprint $t) => $t->json('website_design')->nullable());
        Schema::table('release_hubs', fn (Blueprint $t) => $t->json('visual_identity')->nullable());
    }

    public function down(): void
    {
        Schema::table('release_hubs', fn (Blueprint $t) => $t->dropColumn('visual_identity'));
        Schema::table('artists', fn (Blueprint $t) => $t->dropColumn('website_design'));
    }
};
