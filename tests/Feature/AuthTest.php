<?php

use App\Models\User;
use App\Support\LogPseudonym;
use App\Support\PasswordVerifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

it('registers a user and returns a token', function () {
    $response = $this->postJson('/api/register', [
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.user.email', 'ada@example.com')
        ->assertJsonStructure(['data' => ['user' => ['id', 'name', 'email'], 'token']]);

    expect(User::where('email', 'ada@example.com')->exists())->toBeTrue();
});

it('rejects registration with invalid data', function () {
    $response = $this->postJson('/api/register', [
        'name' => '',
        'email' => 'not-an-email',
        'password' => 'short',
        'password_confirmation' => 'mismatch',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['code', 'message', 'details']]);
});

it('logs in with valid credentials', function () {
    User::factory()->create([
        'email' => 'ada@example.com',
        'password' => Hash::make('secret123'),
    ]);

    $response = $this->postJson('/api/login', [
        'email' => 'ada@example.com',
        'password' => 'secret123',
    ]);

    $response->assertOk()
        ->assertJsonStructure(['data' => ['user' => ['id', 'name', 'email'], 'token']]);
});

it('rejects login with the wrong password using a safe message', function () {
    User::factory()->create([
        'email' => 'ada@example.com',
        'password' => Hash::make('secret123'),
    ]);

    $response = $this->postJson('/api/login', [
        'email' => 'ada@example.com',
        'password' => 'wrong-password',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');
});

it('revokes the token on logout so it cannot be reused', function () {
    $user = User::factory()->create();
    $token = $user->createToken('api')->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/logout')
        ->assertNoContent();

    expect($user->fresh()->tokens()->count())->toBe(0);

    // The sanctum guard caches its resolved user per test process; force it
    // to re-resolve so the second request re-checks the (now deleted) token.
    Auth::forgetGuards();

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/logout')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('rejects a protected route without a token', function () {
    $this->postJson('/api/links', ['target_url' => 'https://example.com'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('runs one password hash check for an unknown email, like for a wrong password', function () {
    User::factory()->create([
        'email' => 'ada@example.com',
        'password' => Hash::make('secret123'),
    ]);

    // A proxied mock forwards every other call (make, isHashed, ...) to the real hasher.
    $hasher = Mockery::mock(app('hash'));
    $hasher->shouldReceive('check')->twice()->passthru();
    Hash::swap($hasher);

    $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'secret123'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');

    $this->postJson('/api/login', ['email' => 'ada@example.com', 'password' => 'wrong-password'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');
});

it('returns the same error for an unknown email and a wrong password', function () {
    User::factory()->create([
        'email' => 'ada@example.com',
        'password' => Hash::make('secret123'),
    ]);

    $unknown = $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'secret123']);
    $wrong = $this->postJson('/api/login', ['email' => 'ada@example.com', 'password' => 'wrong-password']);

    expect($unknown->json())->toBe($wrong->json());
});

it('does not accept a password that matches the timing dummy hash', function () {
    // The dummy hash belongs to no account, so no password may ever log in through it.
    $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'anything'])
        ->assertStatus(422);

    expect(PasswordVerifier::verify(null, 'anything'))->toBeFalse();
});

it('logs failed logins with a pseudonym instead of the raw email', function () {
    Log::spy();

    $this->postJson('/api/login', ['email' => 'Ada@Example.com', 'password' => 'wrong']);
    $this->postJson('/api/login', ['email' => ' ada@example.com', 'password' => 'wrong']);

    $contexts = [];
    Log::shouldHaveReceived('warning')
        ->with('auth.login_failed', Mockery::on(function (array $context) use (&$contexts) {
            $contexts[] = $context;

            return true;
        }))
        ->twice();

    foreach ($contexts as $context) {
        expect($context)->toHaveKey('email_hash')->not->toHaveKey('email')
            ->and(json_encode($context))->not->toContain('example.com');
    }

    // The same account maps to the same pseudonym regardless of case or padding.
    expect($contexts[0]['email_hash'])->toBe($contexts[1]['email_hash'])
        ->and($contexts[0]['email_hash'])->toBe(LogPseudonym::email('ada@example.com'));
});
