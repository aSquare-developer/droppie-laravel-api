<?php

it('links a favicon that is a real icon file', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('<link rel="icon" href="'.asset('favicon.ico').'" sizes="any">', false);

    // An ICO file starts with the reserved word 0 and the type word 1.
    expect(substr(file_get_contents(public_path('favicon.ico')), 0, 4))->toBe("\x00\x00\x01\x00");
});
