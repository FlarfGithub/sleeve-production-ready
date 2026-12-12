<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add email verification tokens
        Schema::create('email_verification_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('token', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'token']);
            $table->index('expires_at');
        });

        // Add two-factor authentication support
        Schema::create('two_factor_secrets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->text('encrypted_secret');
            $table->json('recovery_codes')->nullable();
            $table->boolean('enabled')->default(false);
            $table->timestamp('enabled_at')->nullable();
            $table->timestamps();

            $table->unique('user_id');
        });

        // Login attempts tracking for rate limiting and security
        Schema::create('login_attempts', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('ip_address', 45);
            $table->string('user_agent')->nullable();
            $table->boolean('successful')->default(false);
            $table->string('failure_reason')->nullable();
            $table->timestamp('attempted_at');
            $table->timestamps();

            $table->index(['email', 'attempted_at']);
            $table->index(['ip_address', 'attempted_at']);
        });

        // Active sessions tracking
        Schema::create('active_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('session_token', 64)->unique();
            $table->string('ip_address', 45);
            $table->text('user_agent');
            $table->timestamp('last_activity');
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['user_id', 'last_activity']);
            $table->index('expires_at');
        });

        // OAuth connections (for future social login)
        Schema::create('oauth_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('provider'); // google, spotify, apple
            $table->string('provider_user_id');
            $table->string('access_token')->nullable();
            $table->string('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->json('provider_data')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_user_id']);
            $table->index('user_id');
        });

        // Update users table with security fields
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('email_verified')->default(false)->after('email_verified_at');
            $table->boolean('two_factor_enabled')->default(false)->after('email_verified');
            $table->timestamp('password_changed_at')->nullable()->after('password');
            $table->string('security_question_1')->nullable()->after('two_factor_enabled');
            $table->string('security_answer_1_hash')->nullable()->after('security_question_1');
            $table->boolean('account_locked')->default(false)->after('security_answer_1_hash');
            $table->timestamp('locked_until')->nullable()->after('account_locked');
            $table->string('locale', 10)->default('ro')->after('locked_until');
            $table->string('timezone', 50)->default('Europe/Bucharest')->after('locale');
            $table->timestamp('last_login_at')->nullable()->after('timezone');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'email_verified',
                'two_factor_enabled',
                'password_changed_at',
                'security_question_1',
                'security_answer_1_hash',
                'account_locked',
                'locked_until',
                'locale',
                'timezone',
                'last_login_at',
                'last_login_ip',
            ]);
        });

        Schema::dropIfExists('oauth_connections');
        Schema::dropIfExists('active_sessions');
        Schema::dropIfExists('login_attempts');
        Schema::dropIfExists('two_factor_secrets');
        Schema::dropIfExists('email_verification_tokens');
    }
};
