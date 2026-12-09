<?php

use App\Models\Click;
use App\Models\Link;
use App\Models\User;
use App\Support\ClientIp;

/*
 * Behind a load balancer every request arrives from the balancer's address, so without
 * trusted proxies all visitors share one redirect rate limit and one unique_ips hash.
 * TRUSTED_PROXIES (config/trustedproxy.php) names the proxies whose X-Forwarded-For is
 * believed; by default no proxy is trusted and the header is ignored, so a client
 * cannot pick its own address.
 */

const BALANCER = '10.0.0.5';

function visitThroughBalancer(Link $link, string $visitor)
{
    return test()->withServerVariables(['REMOTE_ADDR' => BALANCER])
        ->withHeaders(['X-Forwarded-For' => $visitor])
        ->get('/'.$link->code);
}

function uniqueIpsOf(Link $link): int
{
    return test()->actingAs($link->user, 'sanctum')
        ->getJson("/api/links/{$link->id}/stats")
        ->assertOk()
        ->json('data.totals.unique_ips');
}

beforeEach(function () {
    $this->link = Link::factory()->for(User::factory())->create(['target_url' => 'https://example.com/target']);
});

it('reads TRUSTED_PROXIES into the trusted proxy setting', function (?string $value, ?string $expected) {
    try {
        foreach (['_SERVER', '_ENV'] as $scope) {
            if ($value === null) {
                unset($GLOBALS[$scope]['TRUSTED_PROXIES']);
            } else {
                $GLOBALS[$scope]['TRUSTED_PROXIES'] = $value;
            }
        }

        expect((require config_path('trustedproxy.php'))['proxies'])->toBe($expected);
    } finally {
        unset($_SERVER['TRUSTED_PROXIES'], $_ENV['TRUSTED_PROXIES']);
    }
})->with([
    'unset: trust none' => [null, null],
    'empty: trust none' => ['', null],
    'a list' => ['10.0.0.0/8, 192.0.2.1', '10.0.0.0/8, 192.0.2.1'],
    'any calling address' => ['*', '*'],
]);

it('trusts no proxy by default and ignores X-Forwarded-For', function () {
    expect(config('trustedproxy.proxies'))->toBeNull();

    visitThroughBalancer($this->link, '203.0.113.7')->assertRedirect('https://example.com/target');
    visitThroughBalancer($this->link, '198.51.100.20')->assertRedirect('https://example.com/target');

    expect(Click::pluck('ip')->unique()->values()->all())->toBe([ClientIp::hash(BALANCER)])
        ->and(uniqueIpsOf($this->link))->toBe(1);
});

it('reads the visitor address from X-Forwarded-For sent by a trusted proxy', function (string $setting) {
    config(['trustedproxy.proxies' => $setting]);

    visitThroughBalancer($this->link, '203.0.113.7')->assertRedirect('https://example.com/target');
    visitThroughBalancer($this->link, '198.51.100.20')->assertRedirect('https://example.com/target');

    expect(Click::orderBy('id')->pluck('ip')->all())->toBe([ClientIp::hash('203.0.113.7'), ClientIp::hash('198.51.100.20')])
        ->and(uniqueIpsOf($this->link))->toBe(2);
})->with([
    'one address' => ['10.0.0.5'],
    'a CIDR range' => ['10.0.0.0/8'],
    'a list with spaces' => ['192.0.2.1, 10.0.0.5'],
    'any calling address' => ['*'],
]);

it('ignores X-Forwarded-For from an address that is not a trusted proxy', function () {
    config(['trustedproxy.proxies' => '192.0.2.1']);

    visitThroughBalancer($this->link, '203.0.113.7')->assertRedirect('https://example.com/target');

    expect(Click::sole()->ip)->toBe(ClientIp::hash(BALANCER));
});

it('gives every visitor behind a trusted proxy their own redirect limit', function () {
    config(['trustedproxy.proxies' => BALANCER]);

    for ($i = 0; $i < 120; $i++) {
        visitThroughBalancer($this->link, '203.0.113.7')->assertRedirect();
    }
    visitThroughBalancer($this->link, '203.0.113.7')->assertStatus(429);

    visitThroughBalancer($this->link, '198.51.100.20')->assertRedirect('https://example.com/target');
});

it('shares one redirect limit across visitors behind an untrusted proxy', function () {
    for ($i = 0; $i < 120; $i++) {
        visitThroughBalancer($this->link, '203.0.113.'.($i % 250))->assertRedirect();
    }

    visitThroughBalancer($this->link, '198.51.100.20')->assertStatus(429);
});
