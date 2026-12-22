<?php

use App\Models\Click;
use App\Models\Link;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('returns totals and clicks_by_day matching recorded clicks, with no ips in recent', function () {
    $user = User::factory()->create();
    $link = Link::factory()->for($user)->create();

    Click::factory()->for($link)->count(3)->create([
        'created_at' => now(),
        'referrer' => 'https://news.example',
    ]);
    Click::factory()->for($link)->count(2)->create([
        'created_at' => now()->subDay(),
    ]);

    $response = $this->actingAs($user, 'sanctum')->getJson("/api/links/{$link->id}/stats");

    $response->assertOk()
        ->assertJsonPath('data.totals.clicks', 5)
        ->assertJsonPath('data.link.code', $link->code);

    $byDay = collect($response->json('data.clicks_by_day'))->sum('clicks');
    expect($byDay)->toBe(5);

    foreach ($response->json('data.recent') as $click) {
        expect($click)->not->toHaveKey('ip');
    }
});

it('rejects stats for a non-owner', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $link = Link::factory()->for($owner)->create();

    $this->actingAs($other, 'sanctum')->getJson("/api/links/{$link->id}/stats")
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');
});

it('returns 404 for stats on a missing link', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')->getJson('/api/links/999999/stats')
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('buckets clicks by UTC day in ascending date order', function () {
    $user = User::factory()->create();
    $link = Link::factory()->for($user)->create();

    Click::factory()->for($link)->count(2)->create(['created_at' => '2026-07-15 23:59:59']);
    Click::factory()->for($link)->count(1)->create(['created_at' => '2026-07-13 00:00:00']);
    Click::factory()->for($link)->count(3)->create(['created_at' => '2026-07-14 12:30:00']);
    Click::factory()->for($link)->count(1)->create(['created_at' => '2026-07-16 00:00:00']);

    // Another link's clicks must not leak into this link's buckets.
    Click::factory()->for(Link::factory()->for($user))->count(4)->create(['created_at' => '2026-07-14 08:00:00']);

    $this->actingAs($user, 'sanctum')->getJson("/api/links/{$link->id}/stats")
        ->assertOk()
        ->assertJsonPath('data.totals.clicks', 7)
        ->assertJsonPath('data.clicks_by_day', [
            ['date' => '2026-07-13', 'clicks' => 1],
            ['date' => '2026-07-14', 'clicks' => 3],
            ['date' => '2026-07-15', 'clicks' => 2],
            ['date' => '2026-07-16', 'clicks' => 1],
        ]);
});

it('counts distinct non-null ip hashes as unique_ips', function () {
    $user = User::factory()->create();
    $link = Link::factory()->for($user)->create();

    Click::factory()->for($link)->count(3)->create(['ip' => 'hash-a']);
    Click::factory()->for($link)->count(2)->create(['ip' => 'hash-b']);
    Click::factory()->for($link)->count(2)->create(['ip' => null]);

    $this->actingAs($user, 'sanctum')->getJson("/api/links/{$link->id}/stats")
        ->assertOk()
        ->assertJsonPath('data.totals.clicks', 7)
        ->assertJsonPath('data.totals.unique_ips', 2);
});

it('returns zeroed totals and empty lists for a link with no clicks', function () {
    $user = User::factory()->create();
    $link = Link::factory()->for($user)->create();

    $this->actingAs($user, 'sanctum')->getJson("/api/links/{$link->id}/stats")
        ->assertOk()
        ->assertJsonPath('data.totals', ['clicks' => 0, 'unique_ips' => 0])
        ->assertJsonPath('data.clicks_by_day', [])
        ->assertJsonPath('data.recent', []);
});

it('skips clicks without a timestamp instead of failing the daily buckets', function () {
    $user = User::factory()->create();
    $link = Link::factory()->for($user)->create();

    Click::factory()->for($link)->create(['created_at' => '2026-07-14 12:00:00']);
    DB::table('clicks')->insert(['link_id' => $link->id, 'created_at' => null]);

    $this->actingAs($user, 'sanctum')->getJson("/api/links/{$link->id}/stats")
        ->assertOk()
        ->assertJsonPath('data.totals.clicks', 2)
        ->assertJsonPath('data.clicks_by_day', [['date' => '2026-07-14', 'clicks' => 1]]);
});

it('never loads every click row to build the stats', function () {
    $user = User::factory()->create();
    $link = Link::factory()->for($user)->create();
    Click::factory()->for($link)->count(30)->create();

    DB::enableQueryLog();

    $this->actingAs($user, 'sanctum')->getJson("/api/links/{$link->id}/stats")->assertOk();

    $clickQueries = collect(DB::getQueryLog())
        ->pluck('query')
        // SQLite quotes identifiers with double quotes, MySQL with backticks.
        ->filter(fn (string $sql) => preg_match('/["`]clicks["`]/', $sql) === 1);

    // Every query against clicks is either an aggregate or a bounded page.
    expect($clickQueries)->not->toBeEmpty();
    $clickQueries->each(function (string $sql) {
        expect(str_contains(strtolower($sql), 'count(') || str_contains(strtolower($sql), 'limit'))->toBeTrue();
    });
});

it('lists recent clicks from the same second newest first', function () {
    $user = User::factory()->create();
    $link = Link::factory()->for($user)->create();
    $createdAt = now()->startOfSecond();

    foreach (['https://first.example', 'https://second.example', 'https://third.example'] as $referrer) {
        Click::factory()->for($link)->create(['created_at' => $createdAt, 'referrer' => $referrer]);
    }

    $this->actingAs($user, 'sanctum')->getJson("/api/links/{$link->id}/stats")
        ->assertOk()
        ->assertJsonPath('data.recent.*.referrer', [
            'https://third.example',
            'https://second.example',
            'https://first.example',
        ]);
});
