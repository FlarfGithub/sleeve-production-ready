<?php

namespace Tests\Feature;

use App\Mail\EmailVerificationMail;
use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const LOGIN = ['email'=>'Artist@Example.org','password'=>'A-Bright#Song43','captcha_token'=>'test'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.hcaptcha.secret'=>'fixture','services.hcaptcha.site_key'=>'site','app.frontend_url'=>'https://studio.example']);
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(['https://api.hcaptcha.com/siteverify'=>Http::response(['success'=>true]),'https://api.pwnedpasswords.com/*'=>Http::response('')]);
    }

    public function test_registration_verification_and_bearer_lifecycle(): void
    {
        $this->postJson('/api/token/auth/register', self::LOGIN + ['name'=>'Ana','terms_accepted'=>true,'password_confirmation'=>self::LOGIN['password']])->assertCreated()->assertJsonMissingPath('token');
        $user = User::sole();
        $this->assertSame('artist@example.org',$user->email);
        $this->assertNotNull($user->password_changed_at);
        $this->assertTrue(Hash::check(self::LOGIN['password'],$user->password));
        $this->postJson('/api/token/auth/login',self::LOGIN)->assertUnprocessable();
        $mail = Mail::sent(EmailVerificationMail::class)->sole();
        $mail->assertSeeInHtml('https://studio.example/#verify-email?token='.$mail->token);
        $this->assertDatabaseMissing('email_verification_tokens',['token'=>$mail->token]);
        $this->postJson('/api/token/auth/verify-email',['token'=>$mail->token])->assertOk();
        $this->postJson('/api/token/auth/verify-email',['token'=>$mail->token])->assertUnprocessable();
        $this->assertNotNull($user->refresh()->email_verified_at);
        $token=$this->postJson('/api/token/auth/login',self::LOGIN)->assertOk()->assertJsonPath('user.email_verified',true)->assertJsonMissingPath('user.password')->json('token');
        $this->assertNotNull($user->tokens()->sole()->expires_at);
        $this->assertNotNull($user->refresh()->last_login_at);
        $this->getJson('/api/token/auth/me')->assertUnauthorized();
        $this->withToken($token)->getJson('/api/token/auth/me')->assertOk()->assertJsonPath('user.id',$user->id);
        Auth::forgetGuards();
        $this->postJson('/api/token/auth/logout')->assertOk();
        Auth::forgetGuards();
        $this->getJson('/api/token/auth/me')->assertUnauthorized();
    }

    public function test_token_registration_resend_sends_a_fresh_verification_mail(): void
    {
        $this->postJson('/api/token/auth/register', self::LOGIN + [
            'name' => 'Ana',
            'terms_accepted' => true,
            'password_confirmation' => self::LOGIN['password'],
        ])->assertCreated();

        $firstMail = Mail::sent(EmailVerificationMail::class)->sole();
        $this->postJson('/api/token/auth/resend-verification', [
            'email' => 'artist@example.org',
            'captcha_token' => 'test',
        ])->assertOk();

        $mails = Mail::sent(EmailVerificationMail::class);
        $this->assertCount(2, $mails);
        $secondMail = $mails->last();

        $this->postJson('/api/token/auth/verify-email', ['token' => $firstMail->token])->assertUnprocessable();
        $this->postJson('/api/token/auth/verify-email', ['token' => $secondMail->token])->assertOk();
    }

    public function test_web_registration_sends_a_working_signed_verification_link(): void
    {
        Notification::fake();

        $this->postJson('/api/auth/register', self::LOGIN + [
            'name' => 'Ana',
            'password_confirmation' => self::LOGIN['password'],
            'terms_accepted' => true,
        ])->assertOk()->assertJsonPath('redirect', '/verify-email');

        $user = User::sole();
        $verificationUrl = null;
        Notification::assertSentTo($user, VerifyEmail::class, function ($notification) use ($user, &$verificationUrl) {
            $verificationUrl = $notification->toMail($user)->actionUrl;

            return true;
        });

        $this->assertIsString($verificationUrl);
        $this->get($verificationUrl)->assertRedirect('/workspace');
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
    }

    public function test_email_verification_can_be_disabled_without_removing_verification_flow(): void
    {
        config(['auth.email_verification_required' => false]);
        Notification::fake();

        $this->postJson('/api/auth/register', self::LOGIN + [
            'name' => 'Ana',
            'password_confirmation' => self::LOGIN['password'],
            'terms_accepted' => true,
        ])->assertOk()->assertJsonPath('redirect', '/workspace');

        $webUser = User::where('email', 'artist@example.org')->firstOrFail();
        $this->assertNull($webUser->email_verified_at);
        Notification::assertNothingSent();
        $this->get('/workspace')->assertOk();

        $verificationUrl = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $webUser->id,
            'hash' => sha1($webUser->email),
        ]);
        $this->get($verificationUrl)->assertRedirect('/workspace');
        $this->assertNotNull($webUser->fresh()->email_verified_at);
        $this->postJson('/api/auth/logout')->assertOk();
        Auth::forgetGuards();

        $credentials = self::LOGIN;
        $credentials['email'] = 'token@example.org';
        $this->postJson('/api/token/auth/register', $credentials + [
            'name' => 'Token Artist',
            'terms_accepted' => true,
            'password_confirmation' => self::LOGIN['password'],
        ])->assertCreated();

        $tokenUser = User::where('email', 'token@example.org')->firstOrFail();
        $this->assertDatabaseMissing('email_verification_tokens', ['user_id' => $tokenUser->id]);
        $this->assertNull($tokenUser->email_verified_at);
        $this->assertFalse($tokenUser->email_verified);
        Mail::assertNothingOutgoing();

        $token = $this->postJson('/api/token/auth/login', $credentials)->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/token/auth/me')
            ->assertOk()->assertJsonPath('user.email_verified', false);
    }

    private function artist():User {
        return User::factory()->create(['email'=>'artist@example.org','password'=>self::LOGIN['password']]);
    }

    public function test_web_login_resumes_signed_verification_link(): void
    {
        $user = User::factory()->unverified()->create([
            'email' => 'artist@example.org', 'password' => self::LOGIN['password'],
        ]);
        $verification = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);

        $this->get($verification)->assertRedirect('/login');
        $next = $this->postJson('/api/auth/login', self::LOGIN)->assertOk()->json('redirect');
        $this->assertSame(parse_url($verification, PHP_URL_PATH).'?'.parse_url($verification, PHP_URL_QUERY), $next);
        $this->get('/workspace')->assertRedirect('/verify-email');
        $this->get($next)->assertRedirect('/workspace');
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
    }

    public function test_web_session_lifecycle_requires_login_again_after_logout(): void
    {
        $this->artist();
        $this->get('/workspace')->assertRedirect('/login');
        $this->postJson('/api/auth/login', self::LOGIN)->assertOk()->assertJsonPath('redirect', '/workspace');
        $this->getJson('/api/workspace/albums')->assertOk();
        $this->postJson('/api/auth/logout')->assertOk()->assertJsonPath('redirect', '/');
        Auth::forgetGuards();
        $this->getJson('/api/workspace/albums')->assertUnauthorized();
        $this->postJson('/api/auth/login', self::LOGIN)->assertOk()->assertJsonPath('redirect', '/workspace');
        $this->getJson('/api/workspace/albums')->assertOk();
    }

    public function test_web_remember_me_is_opt_in_and_logout_revokes_it(): void
    {
        $user = $this->artist();
        $recaller = Auth::guard('web')->getRecallerName();
        $initialToken = $user->getRememberToken();
        $ordinaryLogin = $this->postJson('/api/auth/login', self::LOGIN)->assertOk();
        $this->assertSame($initialToken, $user->refresh()->getRememberToken());
        $this->assertNotContains($recaller, array_map(fn ($cookie) => $cookie->getName(), $ordinaryLogin->headers->getCookies()));
        $this->postJson('/api/auth/logout')->assertOk();

        $response = $this->postJson('/api/auth/login', self::LOGIN + ['remember' => true])->assertOk();
        $this->assertNotNull($user->refresh()->getRememberToken());
        $this->assertContains($recaller, array_map(fn ($cookie) => $cookie->getName(), $response->headers->getCookies()));
        $previousToken = $user->getRememberToken();
        $this->postJson('/api/auth/logout')->assertOk();
        $this->assertNotSame($previousToken, $user->refresh()->getRememberToken());
        Auth::forgetGuards();
        $this->getJson('/api/workspace/albums')->assertUnauthorized();
    }

    public function test_web_remember_me_starts_only_after_second_factor(): void
    {
        $user = $this->artist();
        $this->actingAs($user);
        $secret = $this->postJson('/api/auth/mfa/begin', ['current_password' => self::LOGIN['password']])->assertOk()->json('secret');
        $codes = $this->postJson('/api/auth/mfa/enable', [
            'current_password' => self::LOGIN['password'],
            'code' => app(Google2FA::class)->getCurrentOtp($secret),
        ])->assertOk()->json('recovery_codes');
        $this->postJson('/api/auth/logout')->assertOk();
        $beforeChallenge = $user->refresh()->getRememberToken();

        $pending = $this->postJson('/api/auth/login', self::LOGIN + ['remember' => true])
            ->assertOk()->assertJsonPath('redirect', '/two-factor');
        $recaller = Auth::guard('web')->getRecallerName();
        $this->assertNotContains($recaller, array_map(fn ($cookie) => $cookie->getName(), $pending->headers->getCookies()));
        $this->assertSame($beforeChallenge, $user->refresh()->getRememberToken());
        Auth::forgetGuards();
        $this->getJson('/api/workspace/albums')->assertUnauthorized();

        $challenge = $this->postJson('/api/auth/challenge', ['code' => $codes[0]])
            ->assertOk()->assertJsonPath('redirect', '/workspace');
        $this->assertContains($recaller, array_map(fn ($cookie) => $cookie->getName(), $challenge->headers->getCookies()));
        $this->assertNotNull($user->refresh()->getRememberToken());
        $this->getJson('/api/workspace/albums')->assertOk();
    }

    public function test_web_password_change_returns_the_rotated_csrf_token(): void
    {
        $this->actingAs($user = $this->artist())->withSession(['_token' => 'previous-token']);
        $response = $this->postJson('/api/auth/password', [
            'current_password' => self::LOGIN['password'],
            'password' => 'Different#Password42', 'password_confirmation' => 'Different#Password42',
        ])->assertOk()->assertJsonStructure(['csrf_token']);
        $this->assertNotSame('previous-token', $response->json('csrf_token'));
        $response->assertSessionHas('_token', $response->json('csrf_token'));
        $this->assertTrue(Hash::check('Different#Password42', $user->refresh()->password));
    }

    public function test_captcha_fails_closed_and_only_site_key_is_public(): void {
        $this->getJson('/api/token/auth/captcha')->assertExactJson(['site_key'=>'site']);
        config(['services.hcaptcha.secret'=>null]);
        foreach (['register','login','forgot-password','resend-verification'] as $path) {
            $this->postJson('/api/token/auth/'.$path,self::LOGIN)->assertStatus(503);
        }
        Http::assertNothingSent();
    }

    public function test_reset_expires_is_single_use_and_revokes_tokens(): void {
        $user=$this->artist();
        $user->createToken('old');
        $path='/api/token/auth/forgot-password';
        $response=$this->postJson($path,self::LOGIN)->assertOk()->json();
        $this->postJson($path,['email'=>'anonymous@example.org']+self::LOGIN)->assertExactJson($response);
        $mail=Mail::queued(PasswordResetMail::class)->sole();
        $mail->assertSeeInHtml('https://studio.example/#reset-password?token='.$mail->token);
        $this->assertDatabaseMissing('password_reset_tokens',['token'=>$mail->token]);
        $this->travel(16)->minutes();
        $data=['email'=>$user->email,'password'=>'SecureNew!246','password_confirmation'=>'SecureNew!246'];
        $this->postJson('/api/token/auth/reset-password',$data+['token'=>$mail->token])->assertUnprocessable();
        $this->postJson($path,self::LOGIN)->assertOk();
        $data['token']=Mail::queued(PasswordResetMail::class)->last()->token;
        $this->postJson('/api/token/auth/reset-password',$data)->assertOk();
        $this->postJson('/api/token/auth/reset-password',$data)->assertUnprocessable();
        $this->assertTrue(Hash::check($data['password'],$user->refresh()->password));
        $this->assertDatabaseCount('personal_access_tokens',0);
    }

    public function test_change_checks_current_password_and_revokes_other_sessions_and_links():void {
        $user=$this->artist();
        $this->postJson('/api/token/auth/forgot-password',self::LOGIN)->assertOk();
        $user->createToken('old');
        $this->withToken($user->createToken('current')->plainTextToken);
        $data=['password'=>'SecureNew!246','password_confirmation'=>'SecureNew!246'];
        $this->postJson('/api/token/auth/change-password',['current_password'=>'incorrect']+$data)->assertUnprocessable();
        $this->postJson('/api/token/auth/change-password',['current_password'=>self::LOGIN['password']]+$data)->assertOk();
        $this->assertDatabaseCount('password_reset_tokens',0);
        $this->assertSame('current',$user->tokens()->sole()->name);
    }

    public function test_second_factor_requires_confirmation_and_recovery_codes_are_single_use():void {
        $user=$this->artist();
        $this->withToken($user->createToken('current')->plainTextToken);
        $this->postJson('/api/token/auth/2fa/enable')->assertUnprocessable();
        $secret=$this->postJson('/api/token/auth/2fa/enable',['password'=>self::LOGIN['password']])->assertOk()->json('secret');
        $this->assertNotSame($secret,$user->twoFactorSecret->encrypted_secret);
        $otp=app(Google2FA::class)->getCurrentOtp($secret);
        $codes=$this->postJson('/api/token/auth/2fa/confirm',['code'=>$otp])->assertOk()->json('recovery_codes');
        $this->assertCount(10,$codes);
        $this->assertTrue($user->refresh()->two_factor_enabled);
        $this->assertNotContains($codes[0],$user->twoFactorSecret->recovery_codes);
        Auth::forgetGuards();
        $this->withoutToken();
        $challenge=$this->postJson('/api/token/auth/login',self::LOGIN)->assertOk()->assertJsonPath('requires_2fa',true)->assertJsonMissingPath('token')->json('temp_token');
        $verify='/api/token/auth/verify-2fa';
        $this->postJson($verify,['temp_token'=>$challenge,'code'=>$otp])->assertUnprocessable();
        $this->postJson($verify,['temp_token'=>$challenge,'code'=>$codes[0]])->assertOk()->assertJsonStructure(['token']);
        $this->postJson($verify,['temp_token'=>$challenge,'code'=>$codes[1]])->assertUnprocessable();
        $again=$this->postJson('/api/token/auth/login',self::LOGIN)->assertOk()->json('temp_token');
        $this->postJson($verify,['temp_token'=>$again,'code'=>$codes[0]])->assertUnprocessable();
        $this->travel(6)->minutes();
        $this->postJson($verify,['temp_token'=>$again,'code'=>$codes[1]])->assertUnprocessable();
    }

}
