<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('two_factor_secrets',function(Blueprint $table){
            $table->unsignedBigInteger('last_step')->default(0);
            $table->unsignedBigInteger('setup_token_id')->nullable();
        });
    }
    public function down(): void {
        Schema::table('two_factor_secrets',function(Blueprint $table){
            $table->dropColumn(['last_step','setup_token_id']);
        });
    }
};
