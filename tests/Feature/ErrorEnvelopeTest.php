<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

it('reports a wrong method on an API route as a client error', function () {
    $this->actingAs(User::factory()->create(), 'sanctum')
        ->putJson('/api/links')
        ->assertStatus(405)
        ->assertJsonPath('error.code', 'method_not_allowed');
});

it('reports any other client error with a client error code', function () {
    Route::get('/api/test-payload-too-large', fn () => abort(413));

    $this->getJson('/api/test-payload-too-large')
        ->assertStatus(413)
        ->assertJsonPath('error.code', 'bad_request');
});
