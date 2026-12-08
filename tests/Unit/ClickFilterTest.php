<?php

use App\Support\ClickFilter;
use Illuminate\Http\Request;

function redirectRequest(string $userAgent, string $method = 'GET', array $headers = []): Request
{
    $server = ['HTTP_USER_AGENT' => $userAgent];

    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return Request::create('/AbCd1234', $method, server: $server);
}

it('records visits from ordinary browsers', function (string $userAgent) {
    expect(ClickFilter::shouldRecord(redirectRequest($userAgent)))->toBeTrue();
})->with([
    'chrome desktop' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
    'safari iphone' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
    'firefox linux' => 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0',
    'cubot android phone' => 'Mozilla/5.0 (Linux; Android 10; CUBOT X30) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36',
    'no user agent' => '',
]);

it('skips link-preview fetchers, crawlers and http libraries', function (string $userAgent) {
    expect(ClickFilter::shouldRecord(redirectRequest($userAgent)))->toBeFalse();
})->with([
    'slack unfurl' => 'Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)',
    'twitter' => 'Twitterbot/1.0',
    'facebook' => 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
    'discord' => 'Mozilla/5.0 (compatible; Discordbot/2.0; +https://discordapp.com)',
    'telegram' => 'TelegramBot (like TwitterBot)',
    'whatsapp' => 'WhatsApp/2.23.20.0 A',
    'linkedin' => 'LinkedInBot/1.0 (compatible; Mozilla/5.0; Apache-HttpClient +http://www.linkedin.com)',
    'googlebot' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
    'bingbot' => 'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)',
    'skype' => 'Mozilla/5.0 (Windows NT 6.1; WOW64) SkypeUriPreview Preview/0.5',
    'curl' => 'curl/8.5.0',
    'python requests' => 'python-requests/2.32.3',
    'go' => 'Go-http-client/1.1',
    'headless chrome' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/131.0.0.0 Safari/537.36',
    // Every fediverse server that receives a post fetches its links for a preview.
    'mastodon' => 'http.rb/5.1.1 (Mastodon/4.2.1; +https://mastodon.social/)',
    'pleroma' => 'Pleroma 2.6.0; https://pleroma.example <admin@pleroma.example>',
    'akkoma' => 'Akkoma 3.10.4; https://akkoma.example <admin@akkoma.example>',
    'misskey' => 'Misskey/2024.2.0 (https://misskey.io)',
]);

it('skips HEAD requests', function () {
    $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    expect(ClickFilter::shouldRecord(redirectRequest($chrome, 'HEAD')))->toBeFalse();
});

it('skips prefetch and prerender requests', function (string $header, string $value) {
    $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    expect(ClickFilter::shouldRecord(redirectRequest($chrome, headers: [$header => $value])))->toBeFalse();
})->with([
    'sec-purpose prefetch' => ['Sec-Purpose', 'prefetch'],
    'sec-purpose prerender' => ['Sec-Purpose', 'prefetch;prerender'],
    'legacy purpose' => ['Purpose', 'prefetch'],
    'safari preview' => ['X-Purpose', 'preview'],
    'firefox' => ['X-Moz', 'prefetch'],
]);
