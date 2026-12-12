<?php

use App\Http\Controllers\Web\AdminUserController;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

afterEach(fn () => Carbon::setTestNow());

it('answers 404 to guests, users and moderators', function (?string $role) {
    if ($role !== null) {
        $this->actingAs(User::factory()->state(['role' => $role])->create());
    }

    $this->get('/admin/users')->assertNotFound();
})->with([
    'guest' => [null],
    'user' => ['user'],
    'moderator' => ['moderator'],
]);

it('lists registered users with their details and last activity', function () {
    Carbon::setTestNow('2026-12-12 12:00:00');

    $admin = User::factory()->admin()->withProfile(['first_name' => 'Boss'])->create(['email' => 'boss@example.com', 'last_active_at' => now()]);
    $mari = User::factory()->withProfile(['first_name' => 'Mari', 'last_name' => 'Maasikas'])->create([
        'email' => 'mari@example.com',
        'created_at' => '2026-11-01 08:00:00',
        'last_active_at' => now()->subHours(3),
    ]);
    $mari->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => 'g-1']);
    Route::factory()->count(2)->create(['user_id' => $mari->id, 'vehicle_id' => $mari->activeVehicle->id]);
    User::factory()->unverified()->withProfile(['first_name' => 'Jaan'])->create(['email' => 'jaan@example.com', 'last_active_at' => null]);

    $this->actingAs($admin)
        ->get(route('admin.users'))
        ->assertOk()
        ->assertSee('3 registered')
        ->assertSeeInOrder(['boss@example.com', 'mari@example.com', 'jaan@example.com'])
        ->assertSee('Mari Maasikas')
        ->assertSee('Google')
        ->assertSee('01.11.2026')
        ->assertSee('3 hours ago')
        ->assertSee('12.12.2026 11:00')
        ->assertSee('not verified')
        ->assertSee('Never');
});

it('sorts by registration date', function () {
    $admin = User::factory()->admin()->create(['created_at' => '2026-01-01', 'last_active_at' => now()]);
    User::factory()->create(['email' => 'old@example.com', 'created_at' => '2026-02-01', 'last_active_at' => now()->subMinute()]);
    User::factory()->create(['email' => 'new@example.com', 'created_at' => '2026-03-01', 'last_active_at' => null]);

    $this->actingAs($admin)
        ->get(route('admin.users', ['sort' => 'registered']))
        ->assertOk()
        ->assertSeeInOrder(['new@example.com', 'old@example.com', $admin->email]);
});

it('searches by email and name', function () {
    $admin = User::factory()->admin()->create(['email' => 'boss@example.com']);
    User::factory()->withProfile(['first_name' => 'Mari', 'last_name' => 'Maasikas'])->create(['email' => 'mm@example.com']);
    User::factory()->withProfile(['first_name' => 'Jaan'])->create(['email' => 'jaan@example.com']);

    $this->actingAs($admin)->get(route('admin.users', ['search' => 'maasik']))
        ->assertSee('mm@example.com')->assertDontSee('jaan@example.com')->assertSee('1 found');

    $this->actingAs($admin)->get(route('admin.users', ['search' => 'JAAN@']))
        ->assertSee('jaan@example.com')->assertDontSee('mm@example.com');

    // LIKE wildcards are matched literally.
    $this->actingAs($admin)->get(route('admin.users', ['search' => '%']))
        ->assertSee('No users found.');
});

it('paginates and keeps the filters in the page links', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->count(AdminUserController::PER_PAGE)->create();

    $this->actingAs($admin)
        ->get(route('admin.users', ['sort' => 'registered']))
        ->assertOk()
        ->assertSee('1 / 2')
        ->assertSee('sort=registered&amp;page=2', false);
});

it('ignores an unknown sort and links the page from the overview', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.users', ['sort' => 'password']))->assertOk();
    $this->actingAs($admin)->get(route('admin'))->assertSee(route('admin.users'));
});
