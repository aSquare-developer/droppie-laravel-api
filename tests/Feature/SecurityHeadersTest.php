<?php

use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function assertSecurityHeaders($response): void
{
    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
}

it('sends security headers on web pages, api responses, errors and the health check', function () {
    assertSecurityHeaders($this->get(route('login'))->assertOk());
    assertSecurityHeaders($this->getJson('/api/me')->assertUnauthorized());
    assertSecurityHeaders($this->get('/no-such-page')->assertNotFound());
    assertSecurityHeaders($this->get('/up')->assertOk());

    $user = User::factory()->withProfile()->create();
    assertSecurityHeaders($this->actingAs($user)->get(route('account'))->assertOk());
});

it('sends hsts only in production over https', function () {
    $this->get('https://droppie.test/login')->assertHeaderMissing('Strict-Transport-Security');

    app()->detectEnvironment(fn (): string => 'production');

    $this->get('http://droppie.test/login')->assertHeaderMissing('Strict-Transport-Security');
    $this->get('https://droppie.test/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

it('makes the session cookie https-only in production unless it is turned off explicitly', function (mixed $configured, bool $expected) {
    config(['session.secure' => $configured]);
    app()->detectEnvironment(fn (): string => 'production');

    (new AppServiceProvider(app()))->boot();

    expect(config('session.secure'))->toBe($expected);
})->with([
    'not set' => [null, true],
    'empty in .env' => ['', true],
    'explicitly off' => [false, false],
]);

it('leaves the session cookie setting alone outside production', function () {
    config(['session.secure' => null]);

    (new AppServiceProvider(app()))->boot();

    expect(config('session.secure'))->toBeNull();
});
