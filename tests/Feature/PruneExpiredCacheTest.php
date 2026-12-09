<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('deletes expired cache rows and locks and keeps live ones', function () {
    Config::set('cache.default', 'database');
    $now = now()->getTimestamp();

    DB::table('cache')->insert([
        ['key' => 'droppie-cache-routes:distance:old', 'value' => 's:4:"12.4";', 'expiration' => $now - 60],
        ['key' => 'droppie-cache-routes:distance:new', 'value' => 's:4:"10.0";', 'expiration' => $now + 3600],
    ]);
    DB::table('cache_locks')->insert([
        ['key' => 'droppie-cache-lock-old', 'owner' => 'a', 'expiration' => $now - 60],
        ['key' => 'droppie-cache-lock-new', 'owner' => 'b', 'expiration' => $now + 60],
    ]);

    $this->artisan('cache:prune-expired')
        ->expectsOutputToContain('Deleted 1 expired cache rows and 1 expired locks.')
        ->assertSuccessful();

    expect(DB::table('cache')->pluck('key')->all())->toBe(['droppie-cache-routes:distance:new'])
        ->and(DB::table('cache_locks')->pluck('key')->all())->toBe(['droppie-cache-lock-new']);
});

it('does nothing when the cache does not use the database', function () {
    Config::set('cache.default', 'array');
    DB::table('cache')->insert(['key' => 'k', 'value' => 'v', 'expiration' => now()->getTimestamp() - 60]);

    $this->artisan('cache:prune-expired')
        ->expectsOutputToContain('does not use the database')
        ->assertSuccessful();

    expect(DB::table('cache')->count())->toBe(1);
});
