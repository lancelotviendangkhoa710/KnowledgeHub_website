<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::insert([
            ['id' => (string) Str::uuid(), 'name' => 'user', 'description' => 'Default user role'],
            ['id' => (string) Str::uuid(), 'name' => 'contributor', 'description' => 'Content team'],
            ['id' => (string) Str::uuid(), 'name' => 'admin', 'description' => 'Platform admin'],
        ]);
    }

    public function test_guest_can_register_as_a_pending_user_without_a_token(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Test User',
            'email' => 'NEW@example.com',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.email', 'new@example.com')
            ->assertJsonMissingPath('data.user')->assertJsonMissingPath('data.token');
        $this->assertGuest('web');
        $this->assertSame(['user'], User::where('email', 'new@example.com')->firstOrFail()->roles->pluck('name')->all());

        $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'status' => 'pending']);
        $this->assertDatabaseCount('user_roles', 1);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_registration_rejects_duplicate_active_email(): void
    {
        $this->createUser('duplicate@example.com', 'active');

        $this->postJson('/api/auth/register', [
            'name' => 'Another User',
            'email' => 'DUPLICATE@example.com',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_allows_email_from_a_soft_deleted_user(): void
    {
        $user = $this->createUser('reusable@example.com', 'inactive');
        $user->delete();

        $this->postJson('/api/auth/register', [
            'name' => 'Replacement User',
            'email' => 'REUSABLE@example.com',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
        ])->assertCreated();

        $this->assertDatabaseHas('users', [
            'email' => 'reusable@example.com',
            'deleted_at' => null,
            'status' => 'pending',
        ]);
    }

    public function test_pending_user_cannot_login(): void
    {
        $this->createUser('pending@example.com', 'pending');

        $this->postJson('/api/auth/login', [
            'email' => 'pending@example.com',
            'password' => 'password-123',
        ])->assertForbidden()->assertJsonPath('code', 'email_not_verified');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_active_user_can_login_and_logout_only_the_current_token(): void
    {
        $user = $this->createUser('active@example.com', 'active');
        $tokenA = $user->createToken('device-a')->plainTextToken;
        $tokenB = $user->createToken('device-b')->plainTextToken;

        $login = $this->postJson('/api/auth/login', [
            'email' => 'active@example.com',
            'password' => 'password-123',
        ])->assertOk();

        $loginToken = $login->json('data.token');
        $this->assertNotEmpty($loginToken);
        $this->assertDatabaseCount('personal_access_tokens', 3);

        $this->withHeader('Authorization', 'Bearer '.$loginToken)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 2);
        $this->withHeader('Authorization', 'Bearer '.$tokenA)
            ->postJson('/api/auth/logout')
            ->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 1);

        // Laravel's test application reuses guard instances between requests.
        app('auth')->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$loginToken)
            ->postJson('/api/auth/logout')
            ->assertUnauthorized();
    }

    public function test_authenticated_user_cannot_register_through_the_public_endpoint(): void
    {
        $user = $this->createUser('signed-in@example.com', 'active');

        $this->actingAs($user)->postJson('/api/auth/register', [
            'name' => 'Second Account',
            'email' => 'second@example.com',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
        ])->assertForbidden();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_authenticated_user_cannot_login_again_through_the_public_endpoint(): void
    {
        $user = $this->createUser('signed-in@example.com', 'active');

        $this->actingAs($user)->postJson('/api/auth/login', [
            'email' => 'signed-in@example.com',
            'password' => 'password-123',
        ])->assertForbidden();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_is_throttled_per_account_and_source(): void
    {
        $this->createUser('throttled@example.com', 'active');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/login', [
                'email' => 'throttled@example.com',
                'password' => 'wrong-password',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/auth/login', [
            'email' => 'throttled@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }

    public function test_login_is_capped_per_public_address_across_accounts(): void
    {
        // A fresh address per run: the counters live in the cache the environment selects, so a fixed one
        // would still be counting from the previous run.
        $ip = '8.8.'.random_int(1, 254).'.'.random_int(1, 254);

        for ($attempt = 1; $attempt <= 25; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson('/api/auth/login', ['email' => "nobody{$attempt}@example.com", 'password' => 'wrong-password'])
                ->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/auth/login', ['email' => 'nobody26@example.com', 'password' => 'wrong-password'])
            ->assertStatus(429);
    }

    public function test_internal_proxy_address_is_not_one_shared_login_cap_for_everybody(): void
    {
        // 127.0.0.1 stands for the proxy: many different visitors must not exhaust a shared per-address cap.
        $marker = Str::random(8);

        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $this->postJson('/api/auth/login', ['email' => "visitor{$attempt}-{$marker}@example.com", 'password' => 'wrong-password'])
                ->assertUnprocessable();
        }
    }

    private function createUser(string $email, string $status): User
    {
        $user = new User([
            'name' => 'Test User',
            'email' => $email,
            'password' => Hash::make('password-123'),
        ]);
        $user->id = (string) Str::uuid();
        $user->status = $status;
        $user->save();
        $user->roles()->attach(Role::where('name', 'user')->value('id'));

        return $user;
    }
}
