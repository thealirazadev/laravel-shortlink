<?php

use App\Models\User;

function createLinkAs(User $user, string $target)
{
    return test()->actingAs($user, 'sanctum')->postJson('/api/links', ['target_url' => $target]);
}

it('rejects targets with a non-web scheme', function (string $target) {
    createLinkAs(User::factory()->create(), $target)
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');
})->with([
    'javascript' => 'javascript:alert(document.cookie)',
    'javascript with slashes' => 'javascript://example.com/%0Aalert(1)',
    'data' => 'data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==',
    'file' => 'file:///etc/passwd',
    'ftp' => 'ftp://example.com/file',
    'protocol relative' => '//example.com/path',
]);

it('rejects a target on the shortener\'s own host so links cannot chain or loop', function (string $target) {
    config(['app.url' => 'https://sho.rt']);

    createLinkAs(User::factory()->create(), $target)
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonPath('error.details.target_url.0', 'The target url must not point at this link shortener.');

    $this->assertDatabaseCount('links', 0);
})->with([
    'another short code' => 'https://sho.rt/AbCd1234',
    'the root' => 'http://sho.rt',
    'upper case host' => 'https://SHO.RT/AbCd1234',
    'trailing dot' => 'https://sho.rt./AbCd1234',
    'explicit port' => 'https://sho.rt:443/AbCd1234',
]);

it('rejects a target on the host the request was served from', function () {
    config(['app.url' => 'https://sho.rt']);

    $this->actingAs(User::factory()->create(), 'sanctum')
        ->postJson('http://api.sho.rt/api/links', ['target_url' => 'https://api.sho.rt/AbCd1234'])
        ->assertStatus(422)
        ->assertJsonPath('error.details.target_url.0', 'The target url must not point at this link shortener.');
});

it('rejects a target that hides its real host behind credentials', function (string $target) {
    createLinkAs(User::factory()->create(), $target)
        ->assertStatus(422)
        ->assertJsonPath('error.details.target_url.0', 'The target url must not contain a username or password.');
})->with([
    'fake host as user' => 'https://login.bank.example@evil.example/',
    'user and password' => 'https://user:secret@example.com/',
]);

it('still accepts ordinary targets, including subdomains of the shortener\'s host', function (string $target) {
    config(['app.url' => 'https://sho.rt']);

    createLinkAs(User::factory()->create(), $target)
        ->assertCreated()
        ->assertJsonPath('data.target_url', $target);
})->with([
    'plain https' => 'https://example.com/very/long/path?q=1#frag',
    'plain http' => 'http://example.com',
    'subdomain' => 'https://blog.sho.rt/post',
    'host containing the shortener host' => 'https://sho.rt.example.com/',
    'email in the query' => 'https://example.com/?ref=me@example.org',
]);
