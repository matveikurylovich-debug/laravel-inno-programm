<?php

declare(strict_types=1);

use Illuminate\Http\Request;

afterEach(function (): void {
    Request::setTrustedHosts([]);
});

it('serves signing keys to internal services while rejecting unknown hosts', function (): void {
    $this->app->instance('env', 'production');

    $this->getJson('http://auth-nginx/api/v1/internal/jwks')
        ->assertOk()
        ->assertJsonStructure(['keys' => [['kid', 'kty', 'n', 'e']]]);

    $this->getJson('http://untrusted.example/api/v1/internal/jwks')
        ->assertStatus(400);
});
