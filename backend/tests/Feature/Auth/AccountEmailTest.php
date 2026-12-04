<?php

namespace Tests\Feature\Auth;

use App\Mail\Auth\GoogleOnlyMail;
use App\Mail\Auth\ResetPasswordMail;
use App\Mail\Auth\VerifyEmailMail;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\EmailVerificationService;
use App\Services\Auth\ProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** AUTH-09: email verification, password reset and the new login answers. */
class AccountEmailTest extends TestCase
{
    use RefreshDatabase;

    private const WEB = ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/login'];

    private const NEW_PASSWORD = ['password' => 'new-password-456', 'password_confirmation' => 'new-password-456'];

    protected function setUp(): void
    {
        parent::setUp();

        Role::insert([['id' => (string) Str::uuid(), 'name' => 'user', 'description' => 'Default user role']]);
        Mail::fake();
    }

    public function test_register_sends_a_link_that_activates_the_account_once(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'An', 'email' => 'an@example.com',
            'password' => 'password-123', 'password_confirmation' => 'password-123',
        ])->assertCreated();

        Mail::assertSent(VerifyEmailMail::class, 1);
        $mail = Mail::sent(VerifyEmailMail::class)->first();
        $this->assertTrue($mail->hasTo('an@example.com'));
        $this->assertStringStartsWith('http://localhost:3000/verify-email?', $mail->url);
        $mail->assertSeeInHtml('Xác thực email')->assertSeeInText($mail->url);
        parse_str(parse_url($mail->url, PHP_URL_QUERY), $link);

        $this->postJson('/api/auth/email/verify', $link)->assertUnprocessable()->assertJsonPath('code', 'password_required')->assertJsonPath('email', 'an@example.com');
        $this->postJson('/api/auth/email/verify', $link + ['password' => 'password-123'])
            ->assertOk()->assertJsonPath('data.result', 'verified');

        $user = User::where('email', 'an@example.com')->firstOrFail();
        $this->assertSame('active', $user->status);
        $this->assertNotNull($user->email_verified_at);
        $this->assertGuest('web');

        $this->postJson('/api/auth/email/verify', $link)->assertOk()->assertJsonPath('data.result', 'already_verified');
    }

    public function test_the_other_two_emails_render_in_html_and_text(): void
    {
        foreach ([new ResetPasswordMail('An', 'http://x.test/r'), new GoogleOnlyMail('An', 'http://x.test/l')] as $mail) {
            $mail->assertSeeInHtml('Chào An,')->assertSeeInHtml($mail->url)->assertSeeInText($mail->url);
        }
    }

    public function test_tampered_wrong_or_expired_links_change_nothing(): void
    {
        $user = $this->createUser('p@example.com', 'pending');
        $link = $this->verificationLink($user);

        foreach ([
            ['signature' => str_repeat('0', 64)],
            ['expires' => $link['expires'] + 3600],
            ['id' => $this->createUser('other@example.com', 'pending')->id],
            ['hash' => ['x']],
        ] as $change) {
            $this->postJson('/api/auth/email/verify', $change + $link)
                ->assertUnprocessable()->assertJsonPath('code', 'link_invalid');
        }
        $this->postJson('/api/auth/email/verify', [])->assertUnprocessable()->assertJsonPath('code', 'link_invalid');

        $this->travel(61)->minutes();
        $this->postJson('/api/auth/email/verify', $link)->assertUnprocessable()->assertJsonPath('code', 'link_expired');

        $this->assertSame('pending', $user->fresh()->status);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_link_is_bound_to_the_current_email(): void
    {
        $user = $this->createUser('old@example.com', 'pending');
        $link = $this->verificationLink($user);
        $user->forceFill(['email' => 'new@example.com'])->save();

        $this->postJson('/api/auth/email/verify', $link)->assertUnprocessable()->assertJsonPath('code', 'link_invalid');
    }

    public function test_a_link_never_lifts_inactive_or_banned(): void
    {
        foreach (['inactive', 'banned'] as $status) {
            $user = $this->createUser("{$status}@example.com", 'pending');
            $link = $this->verificationLink($user);
            $user->forceFill(['status' => $status])->save();

            $this->postJson('/api/auth/email/verify', $link)->assertOk();
            $this->assertSame($status, $user->fresh()->status);
        }
    }

    public function test_resend_answers_the_same_and_has_a_cooldown(): void
    {
        $this->createUser('p@example.com', 'pending');
        $this->createUser('a@example.com', 'active');
        $url = '/api/auth/email/verification-notification';

        $bodies = [];
        foreach (['a@example.com', 'nobody@example.com', 'p@example.com'] as $email) {
            $bodies[] = $this->postJson($url, ['email' => $email])->assertStatus(202)->json();
        }
        $this->assertCount(1, array_unique($bodies, SORT_REGULAR));
        Mail::assertSent(VerifyEmailMail::class, 1);

        foreach (['p@example.com', 'nobody@example.com'] as $email) {
            $this->postJson($url, ['email' => $email])->assertStatus(429)
                ->assertJsonPath('code', 'resend_cooldown')->assertJsonStructure(['retry_after']);
        }

        $this->travel(61)->seconds();
        $this->postJson($url, ['email' => 'p@example.com'])->assertStatus(202);
    }

    public function test_resend_is_also_limited_per_public_address(): void
    {
        $url = '/api/auth/email/verification-notification';

        $this->withServerVariables(['REMOTE_ADDR' => '8.8.4.4'])->postJson($url, ['email' => 'one@example.com'])->assertStatus(202);
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.4.4'])->postJson($url, ['email' => 'two@example.com'])->assertStatus(429);
        // The refused request must not have used up the second address.
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->postJson($url, ['email' => 'two@example.com'])->assertStatus(202);
    }

    public function test_forgot_password_answers_the_same_for_every_kind_of_account(): void
    {
        $this->createUser('normal@example.com', 'active');
        $this->createUser('google@example.com', 'active', googleOnly: true);
        $this->createUser('pending@example.com', 'pending');
        $this->createUser('banned@example.com', 'banned');

        $bodies = [];
        foreach (['nobody', 'banned', 'normal', 'google', 'pending'] as $name) {
            $bodies[] = $this->postJson('/api/auth/forgot-password', ['email' => "{$name}@example.com"])->assertOk()->json();
        }

        $this->assertCount(1, array_unique($bodies, SORT_REGULAR));
        Mail::assertSentCount(3);
        Mail::assertNotSent(VerifyEmailMail::class);
        Mail::assertSent(ResetPasswordMail::class, fn ($mail) => $mail->hasTo('normal@example.com')
            && str_starts_with($mail->url, 'http://localhost:3000/reset-password?token='));
        Mail::assertSent(GoogleOnlyMail::class, fn ($mail) => $mail->hasTo('google@example.com'));
        Mail::assertSent(ResetPasswordMail::class, fn ($mail) => $mail->hasTo('pending@example.com'));
        $this->assertDatabaseCount('password_reset_tokens', 2);

        $this->postJson('/api/auth/forgot-password', ['email' => 'normal@example.com'])
            ->assertStatus(429)->assertJsonPath('code', 'resend_cooldown');
    }

    public function test_only_the_column_marks_an_account_as_google_only(): void
    {
        // Verified at creation but with a password: the old timestamp guess must no longer apply.
        $user = $this->createUser('later@example.com', 'active');
        $user->forceFill(['email_verified_at' => $user->created_at])->save();

        $this->postJson('/api/auth/forgot-password', ['email' => 'later@example.com'])->assertOk();

        Mail::assertSent(ResetPasswordMail::class);
        Mail::assertNotSent(GoogleOnlyMail::class);
    }

    public function test_migration_backfills_only_accounts_verified_at_creation_and_can_roll_back(): void
    {
        $migration = require database_path('migrations/2026_12_05_000001_add_has_password_to_users_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'has_password'));

        $now = now()->startOfSecond();
        foreach (['google' => $now, 'edge' => $now->copy()->addSecond(), 'link' => $now->copy()->addMinutes(2), 'none' => null] as $name => $verifiedAt) {
            DB::table('users')->insert([
                'id' => (string) Str::uuid(), 'name' => $name, 'email' => "{$name}@example.com", 'password' => 'x',
                'status' => 'active', 'created_at' => $now, 'updated_at' => $now, 'email_verified_at' => $verifiedAt,
            ]);
        }

        $migration->up();

        $this->assertSame(
            ['edge' => false, 'google' => false, 'link' => true, 'none' => true],
            DB::table('users')->orderBy('name')->pluck('has_password', 'name')->all(),
        );
    }

    public function test_setting_a_password_marks_the_account_as_having_one(): void
    {
        $reset = $this->createUser('g1@example.com', 'active', googleOnly: true);
        $this->postJson('/api/auth/reset-password', [
            'email' => 'g1@example.com', 'token' => Password::broker()->createToken($reset),
        ] + self::NEW_PASSWORD)->assertOk();
        $this->assertFalse($reset->fresh()->isGoogleOnly());

        $changed = $this->createUser('g2@example.com', 'active', googleOnly: true);
        app(ProfileService::class)->changePassword($changed, 'password-123', 'new-password-456');
        $this->assertFalse($changed->fresh()->isGoogleOnly());
    }

    public function test_reset_changes_the_password_once_and_revokes_sessions_and_tokens(): void
    {
        $user = $this->createUser('r@example.com', 'active');
        $user->createToken('phone');
        $login = $this->withHeaders(self::WEB)
            ->postJson('/api/auth/login', ['email' => 'r@example.com', 'password' => 'password-123'])->assertOk();
        $cookie = $login->getCookie(config('session.cookie'), false)->getValue();
        // The reset comes from another device: no cookie, no web origin.
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->flushSession();

        // Control: the cookie works before the reset.
        $this->withCredentials()->withUnencryptedCookie(config('session.cookie'), $cookie)->withHeaders(self::WEB)
            ->getJson('/api/me')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->flushSession();
        $this->unencryptedCookies = [];

        $data = ['email' => 'r@example.com', 'token' => Password::broker()->createToken($user)];

        $this->postJson('/api/auth/reset-password/check', $data)->assertOk();
        $this->postJson('/api/auth/reset-password', $data + ['password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/auth/reset-password', $data + self::NEW_PASSWORD)->assertOk();

        $this->assertTrue(Hash::check('new-password-456', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertGuest('web');

        $this->postJson('/api/auth/reset-password', $data + self::NEW_PASSWORD)
            ->assertUnprocessable()->assertJsonPath('code', 'link_expired');
        $this->postJson('/api/auth/reset-password/check', $data)->assertUnprocessable()->assertJsonPath('code', 'link_expired');

        $this->app['auth']->forgetGuards();
        $this->withCredentials()->withUnencryptedCookie(config('session.cookie'), $cookie)->withHeaders(self::WEB)
            ->getJson('/api/me')->assertUnauthorized();
    }

    public function test_a_verification_link_alone_does_not_activate_a_pending_account(): void
    {
        // Someone else registered this address with a password the mailbox owner does not know.
        $user = $this->createUser('victim@example.com', 'pending');
        $link = $this->verificationLink($user);

        foreach ([[], ['password' => ['password-123']]] as $extra) {
            $this->postJson('/api/auth/email/verify', $link + $extra)->assertJsonPath('code', 'password_required');
        }
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/email/verify', $link + ['password' => 'guess-'.$i])
                ->assertUnprocessable()->assertJsonPath('code', 'wrong_password');
        }
        $this->postJson('/api/auth/email/verify', $link + ['password' => 'password-123'])
            ->assertStatus(429)->assertJsonPath('code', 'too_many_attempts');

        $this->assertSame('pending', $user->fresh()->status);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_the_mailbox_owner_takes_over_a_pending_account_by_resetting_the_password(): void
    {
        $user = $this->createUser('victim@example.com', 'pending');
        $data = ['email' => 'victim@example.com', 'token' => Password::broker()->createToken($user)];

        $this->postJson('/api/auth/reset-password/check', $data)->assertOk();
        $this->postJson('/api/auth/reset-password', $data + self::NEW_PASSWORD)->assertOk();

        $this->assertSame('active', $user->fresh()->status);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertFalse(Hash::check('password-123', $user->fresh()->password));
    }

    public function test_changing_the_password_cancels_a_pending_reset_link(): void
    {
        $user = $this->createUser('c@example.com', 'active');
        $data = ['email' => 'c@example.com', 'token' => Password::broker()->createToken($user)];

        app(ProfileService::class)->changePassword($user, 'password-123', 'changed-password-1');

        $this->postJson('/api/auth/reset-password', $data + self::NEW_PASSWORD)
            ->assertUnprocessable()->assertJsonPath('code', 'link_expired');
        $this->assertTrue(Hash::check('changed-password-1', $user->fresh()->password));
    }

    public function test_a_non_string_email_is_a_validation_error(): void
    {
        foreach (['forgot-password', 'email/verification-notification', 'reset-password'] as $path) {
            $this->postJson("/api/auth/{$path}", ['email' => ['x']])
                ->assertUnprocessable()->assertJsonValidationErrors('email');
        }
    }

    public function test_expired_wrong_or_banned_reset_tokens_are_refused(): void
    {
        $user = $this->createUser('e@example.com', 'active');
        $data = ['email' => 'e@example.com', 'token' => Password::broker()->createToken($user)];

        $this->postJson('/api/auth/reset-password', ['token' => 'wrong'] + $data + self::NEW_PASSWORD)
            ->assertUnprocessable()->assertJsonPath('code', 'link_expired');

        $user->forceFill(['status' => 'banned'])->save();
        $this->postJson('/api/auth/reset-password', $data + self::NEW_PASSWORD)
            ->assertUnprocessable()->assertJsonPath('code', 'link_expired');
        $user->forceFill(['status' => 'active'])->save();

        $this->travel(61)->minutes();
        $this->postJson('/api/auth/reset-password/check', $data)->assertUnprocessable()->assertJsonPath('code', 'link_expired');
        $this->postJson('/api/auth/reset-password', $data + self::NEW_PASSWORD)
            ->assertUnprocessable()->assertJsonPath('code', 'link_expired');

        $this->assertTrue(Hash::check('password-123', $user->fresh()->password));
    }

    public function test_only_pending_accounts_are_told_to_verify(): void
    {
        $this->createUser('p@example.com', 'pending');
        $this->createUser('a@example.com', 'active'); // email_verified_at stays null
        $this->createUser('i@example.com', 'inactive');
        $this->createUser('b@example.com', 'banned');
        $login = fn (string $email, string $typed = 'password-123') => $this
            ->postJson('/api/auth/login', ['email' => $email, 'password' => $typed]);

        $login('p@example.com')->assertForbidden()->assertJsonPath('code', 'email_not_verified');
        $login('p@example.com', 'wrong-password')->assertUnprocessable()->assertJsonMissingPath('code');
        $login('a@example.com')->assertOk();
        $login('i@example.com')->assertUnprocessable()->assertJsonValidationErrors('email')->assertJsonMissingPath('code');
        $login('b@example.com')->assertUnprocessable()->assertJsonValidationErrors('email')->assertJsonMissingPath('code');
    }

    public function test_third_failure_asks_for_captcha_and_a_valid_token_lets_the_user_in(): void
    {
        config(['services.turnstile.secret' => 'test-key']);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);
        $this->createUser('a@example.com', 'active');
        $login = fn (array $extra) => $this
            ->postJson('/api/auth/login', $extra + ['email' => 'a@example.com', 'password' => 'wrong-password']);

        $login([])->assertUnprocessable()->assertJsonMissingPath('code');
        $login([])->assertUnprocessable()->assertJsonMissingPath('code');
        $login([])->assertUnprocessable()->assertJsonPath('code', 'captcha_required');
        $login(['password' => 'password-123'])->assertUnprocessable()->assertJsonPath('code', 'captcha_required');
        Http::assertNothingSent();

        $login(['password' => 'password-123', 'captcha_token' => 'ok'])->assertOk();
        Http::assertSentCount(1);
    }

    public function test_ten_failures_lock_for_fifteen_minutes(): void
    {
        $this->freezeSecond();
        $this->createUser('a@example.com', 'active');
        $login = fn (string $password) => $this
            ->postJson('/api/auth/login', ['email' => 'a@example.com', 'password' => $password]);

        // Stay under the per-minute route limit so the failure counter is what locks.
        for ($i = 1; $i <= 9; $i++) {
            $login('wrong-password')->assertUnprocessable();
            $this->travel(15)->seconds();
        }
        $login('wrong-password')->assertStatus(429)
            ->assertJsonPath('code', 'too_many_attempts')->assertJsonPath('retry_after', 900);

        $this->travel(2)->minutes();
        $login('password-123')->assertStatus(429)->assertJsonPath('code', 'too_many_attempts');

        $this->travel(14)->minutes();
        $login('password-123')->assertOk();
    }

    public function test_per_minute_route_limit_uses_the_same_error_code(): void
    {
        $login = fn () => $this->postJson('/api/auth/login', ['email' => 'x@example.com', 'password' => 'wrong-password']);
        for ($i = 0; $i < 5; $i++) {
            $login();
        }

        $login()->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('code', 'too_many_attempts')->assertJsonStructure(['retry_after']);
    }

    private function verificationLink(User $user): array
    {
        app(EmailVerificationService::class)->send($user);
        parse_str(parse_url(Mail::sent(VerifyEmailMail::class)->last()->url, PHP_URL_QUERY), $link);

        return $link;
    }

    private function createUser(string $email, string $status, bool $googleOnly = false): User
    {
        $user = new User(['name' => 'Test User', 'email' => $email, 'password' => 'password-123']);
        $user->status = $status;
        if ($googleOnly) {
            $user->email_verified_at = now();
            $user->has_password = false;
        }
        $user->save();

        return $user;
    }
}
