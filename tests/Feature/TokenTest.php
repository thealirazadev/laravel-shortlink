<?php

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

function bearer(string $token): array
{
    // The sanctum guard caches its resolved user per test process; forget it
    // so every request re-authenticates from the header it sends.
    Auth::forgetGuards();

    return ['Authorization' => "Bearer {$token}"];
}

it('lists the caller\'s tokens, flags the current one and never exposes token values', function () {
    $user = User::factory()->create();
    $current = $user->createToken('laptop')->plainTextToken;
    $user->createToken('ci-script');
    User::factory()->create()->createToken('someone-else');

    $response = $this->withHeaders(bearer($current))->getJson('/api/tokens');

    $response->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2);

    $tokens = collect($response->json('data'));
    expect($tokens->pluck('name')->sort()->values()->all())->toBe(['ci-script', 'laptop'])
        ->and($tokens->firstWhere('name', 'laptop')['current'])->toBeTrue()
        ->and($tokens->firstWhere('name', 'ci-script')['current'])->toBeFalse();

    foreach ($tokens as $token) {
        expect(array_keys($token))->toBe(['id', 'name', 'last_used_at', 'expires_at', 'created_at', 'current']);
    }
});

it('issues a named token whose plaintext works once returned', function () {
    $user = User::factory()->create();
    $session = $user->createToken('api')->plainTextToken;

    $response = $this->withHeaders(bearer($session))->postJson('/api/tokens', [
        'name' => 'deploy-bot',
        'expires_at' => '2099-01-01T00:00:00+05:00',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.token.name', 'deploy-bot')
        ->assertJsonPath('data.token.current', false)
        ->assertJsonPath('data.token.expires_at', '2098-12-31T19:00:00Z');

    $plain = $response->json('data.plain_text_token');
    expect($plain)->toBeString()->not->toBeEmpty();

    $this->withHeaders(bearer($plain))->getJson('/api/links')->assertOk();
});

it('validates the token name and expiry', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')->postJson('/api/tokens', ['expires_at' => '2000-01-01T00:00:00Z'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['details' => ['name', 'expires_at']]]);
});

it('revokes one of the caller\'s tokens so it stops authenticating', function () {
    $user = User::factory()->create();
    $session = $user->createToken('laptop')->plainTextToken;
    $stolen = $user->createToken('phone');

    $this->withHeaders(bearer($session))
        ->deleteJson("/api/tokens/{$stolen->accessToken->id}")
        ->assertNoContent();

    expect(PersonalAccessToken::find($stolen->accessToken->id))->toBeNull();

    $this->withHeaders(bearer($stolen->plainTextToken))->getJson('/api/links')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');

    $this->withHeaders(bearer($session))->getJson('/api/links')->assertOk();
});

it('answers 404 for another user\'s token and leaves it intact', function () {
    $user = User::factory()->create();
    $victimToken = User::factory()->create()->createToken('victim')->accessToken;

    $this->actingAs($user, 'sanctum')->deleteJson("/api/tokens/{$victimToken->id}")
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');

    expect(PersonalAccessToken::find($victimToken->id))->not->toBeNull();
});

it('revokes every other token on the account but keeps the current one', function () {
    $user = User::factory()->create();
    $current = $user->createToken('laptop')->plainTextToken;
    $user->createToken('phone');
    $user->createToken('tablet');
    $bystander = User::factory()->create()->createToken('other-account')->accessToken;

    $this->withHeaders(bearer($current))->deleteJson('/api/tokens')
        ->assertOk()
        ->assertJsonPath('data.revoked', 2);

    expect($user->tokens()->pluck('name')->all())->toBe(['laptop'])
        ->and(PersonalAccessToken::find($bystander->id))->not->toBeNull();

    $this->withHeaders(bearer($current))->getJson('/api/tokens')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('rejects a token past the configured lifetime', function () {
    config(['sanctum.expiration' => 60]);

    $user = User::factory()->create();
    $this->travelTo(now()->subHours(2));
    $old = $user->createToken('old')->plainTextToken;
    $this->travelBack();

    $this->withHeaders(bearer($old))->getJson('/api/tokens')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('requires authentication for token management', function () {
    $this->getJson('/api/tokens')->assertStatus(401);
    $this->postJson('/api/tokens', ['name' => 'x'])->assertStatus(401);
    $this->deleteJson('/api/tokens')->assertStatus(401);
    $this->deleteJson('/api/tokens/1')->assertStatus(401);
});

it('schedules a daily prune of expired tokens', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains((string) $event->command, 'sanctum:prune-expired'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 0 * * *');
});
