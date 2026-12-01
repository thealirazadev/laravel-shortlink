<?php

use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\RateLimiter;

it('returns 429 with the rate limited envelope and headers once the auth limit is exceeded', function () {
    for ($i = 0; $i < 10; $i++) {
        $this->postJson('/api/login', ['email' => 'nope@example.com', 'password' => 'wrong']);
    }

    $response = $this->postJson('/api/login', ['email' => 'nope@example.com', 'password' => 'wrong']);

    $response->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited')
        ->assertHeader('X-RateLimit-Limit', '10')
        ->assertHeader('X-RateLimit-Remaining', '0');

    expect($response->headers->has('Retry-After'))->toBeTrue();
});

it('does not rate limit a different ip once one ip is exhausted', function () {
    for ($i = 0; $i < 10; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->postJson('/api/login', ['email' => 'nope@example.com', 'password' => 'wrong']);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->postJson('/api/login', ['email' => 'nope@example.com', 'password' => 'wrong'])
        ->assertStatus(429);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
        ->postJson('/api/login', ['email' => 'nope@example.com', 'password' => 'wrong'])
        ->assertStatus(422);
});

it('limits link creation per user per minute without blocking the rest of the api', function () {
    $user = User::factory()->create();
    $limit = AppServiceProvider::LINKS_PER_MINUTE;

    for ($i = 0; $i < $limit; $i++) {
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/links', ['target_url' => "https://example.com/{$i}"])
            ->assertCreated();
    }

    $response = $this->actingAs($user, 'sanctum')
        ->postJson('/api/links', ['target_url' => 'https://example.com/one-too-many']);

    $response->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited')
        ->assertHeader('X-RateLimit-Limit', (string) $limit)
        ->assertHeader('X-RateLimit-Remaining', '0');
    expect($response->headers->has('Retry-After'))->toBeTrue();
    $this->assertDatabaseCount('links', $limit);

    // Reading links shares only the general api limiter, so it keeps working.
    $this->actingAs($user, 'sanctum')->getJson('/api/links')->assertOk();

    // Another user has their own creation budget.
    $this->actingAs(User::factory()->create(), 'sanctum')
        ->postJson('/api/links', ['target_url' => 'https://example.com/other-user'])
        ->assertCreated();
});

it('limits link creation per user per day', function () {
    $user = User::factory()->create();
    $key = md5('links'.'links:day:'.$user->id);

    for ($i = 0; $i < AppServiceProvider::LINKS_PER_DAY; $i++) {
        RateLimiter::hit($key, 86400);
    }

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/links', ['target_url' => 'https://example.com/over-daily-budget'])
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited')
        ->assertHeader('X-RateLimit-Limit', (string) AppServiceProvider::LINKS_PER_DAY);

    $this->assertDatabaseCount('links', 0);
});
