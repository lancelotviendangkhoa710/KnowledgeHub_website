<?php

namespace Tests\Feature\Auth;

use App\Services\Auth\Turnstile;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** AUTH-09: the turnstile middleware. An empty body fails validation right after it, so no database is needed. */
class TurnstileTest extends TestCase
{
    private const ENDPOINTS = ['/api/auth/register', '/api/auth/forgot-password', '/api/auth/email/verification-notification'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.turnstile.secret' => 'test-key']);
        Mail::fake();
    }

    public function test_missing_and_rejected_tokens_are_refused_on_every_protected_endpoint(): void
    {
        Http::fake(['*' => Http::response(['success' => false])]);

        foreach (self::ENDPOINTS as $url) {
            $this->postJson($url, [])->assertUnprocessable()->assertJsonPath('code', 'captcha_failed');
            $this->postJson($url, ['captcha_token' => 'bad'])->assertUnprocessable()->assertJsonPath('code', 'captcha_failed');
        }
        Mail::assertNothingSent();
    }

    public function test_a_valid_token_passes_and_only_public_addresses_are_forwarded(): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);

        $this->postJson('/api/auth/forgot-password', ['captcha_token' => 'ok'])->assertJsonValidationErrors('email');
        Http::assertSent(fn (Request $request) => $request['secret'] === 'test-key'
            && $request['response'] === 'ok' && ! isset($request['remoteip']));

        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])
            ->postJson('/api/auth/forgot-password', ['captcha_token' => 'ok']);
        Http::assertSent(fn (Request $request) => isset($request['remoteip']) && $request['remoteip'] === '8.8.8.8');
    }

    public function test_cloudflare_errors_answer_503(): void
    {
        Http::fakeSequence()
            ->push('', 500)
            ->push('not json')
            ->whenEmpty(fn () => throw new ConnectionException('timeout'));

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/auth/forgot-password', ['captcha_token' => 'ok'])
                ->assertStatus(503)->assertJsonPath('code', 'captcha_unavailable');
        }
    }

    public function test_empty_secret_is_off_locally_and_refused_in_production(): void
    {
        config(['services.turnstile.secret' => '']);
        Http::fake();

        foreach (['local', 'testing'] as $environment) {
            $this->app['env'] = $environment;
            $this->assertFalse(app(Turnstile::class)->enabled());
        }
        $this->postJson('/api/auth/forgot-password', [])->assertJsonValidationErrors('email');

        $this->app['env'] = 'production';
        $this->postJson('/api/auth/forgot-password', ['captcha_token' => 'ok'])
            ->assertStatus(503)->assertJsonPath('code', 'captcha_unavailable');
        Http::assertNothingSent();
    }
}
