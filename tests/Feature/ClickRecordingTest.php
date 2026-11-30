<?php

use App\Models\Click;
use App\Models\Link;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;

it('redirects link-preview bots without counting a click', function () {
    $link = Link::factory()->create(['target_url' => 'https://example.com/target']);

    $this->withHeaders(['User-Agent' => 'Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)'])
        ->get('/'.$link->code)
        ->assertRedirect('https://example.com/target');

    $this->assertDatabaseCount('clicks', 0);
});

it('answers a HEAD request without counting a click', function () {
    $link = Link::factory()->create(['target_url' => 'https://example.com/target']);

    $this->call('HEAD', '/'.$link->code)
        ->assertRedirect('https://example.com/target');

    $this->assertDatabaseCount('clicks', 0);
});

it('does not count a browser prefetch as a click', function () {
    $link = Link::factory()->create(['target_url' => 'https://example.com/target']);

    $this->withHeaders(['Sec-Purpose' => 'prefetch'])
        ->get('/'.$link->code)
        ->assertRedirect('https://example.com/target');

    $this->assertDatabaseCount('clicks', 0);
});

it('writes the click after the redirect response is handled, not before', function () {
    $link = Link::factory()->create(['target_url' => 'https://example.com/target']);
    $clicksWhenResponseWasReady = null;

    Event::listen(RequestHandled::class, function () use (&$clicksWhenResponseWasReady) {
        $clicksWhenResponseWasReady = Click::count();
    });

    $this->get('/'.$link->code)->assertRedirect('https://example.com/target');

    expect($clicksWhenResponseWasReady)->toBe(0);
    $this->assertDatabaseCount('clicks', 1);
});
