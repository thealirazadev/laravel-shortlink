<?php

use App\Models\Link;
use App\Models\User;

it('lists only the caller\'s links, paginated', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    Link::factory()->for($user)->count(2)->create();
    Link::factory()->for($other)->create();

    $response = $this->actingAs($user, 'sanctum')->getJson('/api/links');

    $response->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2);
});

it('returns an empty list for an account with no links', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')->getJson('/api/links')
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 0);
});

it('shows a link owned by the caller', function () {
    $user = User::factory()->create();
    $link = Link::factory()->for($user)->create();

    $this->actingAs($user, 'sanctum')->getJson("/api/links/{$link->id}")
        ->assertOk()
        ->assertJsonPath('data.code', $link->code);
});

it('rejects showing another user\'s link with 403', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $link = Link::factory()->for($owner)->create();

    $this->actingAs($other, 'sanctum')->getJson("/api/links/{$link->id}")
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');
});

it('returns 404 for a missing link id', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')->getJson('/api/links/999999')
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('soft deletes a link and the code then returns 410', function () {
    $user = User::factory()->create();
    $link = Link::factory()->for($user)->create();

    $this->actingAs($user, 'sanctum')->deleteJson("/api/links/{$link->id}")
        ->assertNoContent();

    expect($link->fresh()->trashed())->toBeTrue();

    $this->get('/'.$link->code)->assertStatus(410);
});

it('lists links created in the same second newest first, with a stable page order', function () {
    $user = User::factory()->create();
    $createdAt = now()->startOfSecond();
    $links = collect(range(1, 3))->map(fn () => Link::factory()->for($user)->create(['created_at' => $createdAt]));
    $newestFirst = $links->pluck('id')->reverse()->values()->all();

    $this->actingAs($user, 'sanctum')->getJson('/api/links')
        ->assertOk()
        ->assertJsonPath('data.*.id', $newestFirst);

    $paged = collect(range(1, 3))->map(
        fn (int $page) => $this->actingAs($user, 'sanctum')->getJson("/api/links?per_page=1&page={$page}")->json('data.0.id'),
    );

    expect($paged->all())->toBe($newestFirst);
});

it('rejects deleting another user\'s link with 403 and leaves it working', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $link = Link::factory()->for($owner)->create(['target_url' => 'https://example.com/kept']);

    $this->actingAs($other, 'sanctum')->deleteJson("/api/links/{$link->id}")
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');

    expect($link->fresh()->trashed())->toBeFalse();
    $this->get('/'.$link->code)->assertRedirect('https://example.com/kept');
});

it('answers 404 when the owner deletes a link twice', function () {
    $user = User::factory()->create();
    $link = Link::factory()->for($user)->create();

    $this->actingAs($user, 'sanctum')->deleteJson("/api/links/{$link->id}")->assertNoContent();
    $this->actingAs($user, 'sanctum')->deleteJson("/api/links/{$link->id}")
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('requires a token on every link route', function (string $method, string $uri) {
    $link = Link::factory()->create();

    $this->json($method, str_replace('{id}', (string) $link->id, $uri))
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');

    expect($link->fresh()->trashed())->toBeFalse();
})->with([
    'list' => ['GET', '/api/links'],
    'create' => ['POST', '/api/links'],
    'show' => ['GET', '/api/links/{id}'],
    'delete' => ['DELETE', '/api/links/{id}'],
    'stats' => ['GET', '/api/links/{id}/stats'],
]);
