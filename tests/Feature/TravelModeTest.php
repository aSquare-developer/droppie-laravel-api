<?php

use App\Enums\TravelMode;
use App\Exceptions\GoogleRouteException;
use App\Jobs\CalculateRouteDistance;
use App\Models\Address;
use App\Models\Route;
use App\Models\User;
use App\Services\GoogleAddressService;
use App\Services\GoogleRouteService;
use App\Services\RouteReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function travelUser(TravelMode $mode = TravelMode::Drive, array $vehicle = ['registration_number' => '123 ABC', 'odometer_km' => 1000.0]): User
{
    return User::factory()
        ->withProfile(['first_name' => 'Mari', 'last_name' => 'Tamm', 'travel_mode' => $mode])
        ->withVehicle($vehicle)
        ->create();
}

function travelTrip(User $user, TravelMode $mode, string $date, float $km): Route
{
    return Route::factory()->create([
        'user_id' => $user->id,
        'travel_mode' => $mode,
        'started_at' => $date,
        'distance_km' => $km,
        'distance_status' => 'completed',
    ]);
}

it('starts every profile and existing route as a car', function () {
    $user = User::factory()->withProfile()->create();
    $route = Route::factory()->create(['user_id' => $user->id]);

    expect($user->profile->fresh()->travel_mode)->toBe(TravelMode::Drive)
        ->and($route->fresh()->travel_mode)->toBe(TravelMode::Drive);
});

it('saves the travel mode in the profile on the web and through the api', function () {
    $user = travelUser();

    $this->actingAs($user)
        ->get(route('account'))
        ->assertSee('Travel mode')
        ->assertSee('Scooter or bicycle');

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => 'Mari', 'travel_mode' => 'bicycle'])
        ->assertRedirect();
    expect($user->profile->fresh()->travel_mode)->toBe(TravelMode::Bicycle);

    $this->actingAs($user, 'sanctum')
        ->patchJson('/api/profile', ['travel_mode' => 'walk'])
        ->assertOk()
        ->assertJsonPath('user.travel_mode', 'walk');
    $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/me')->assertJsonPath('user.travel_mode', 'walk');

    $this->patchJson('/api/profile', ['travel_mode' => 'helicopter'])->assertJsonValidationErrors('travel_mode');
    expect($user->profile->fresh()->travel_mode)->toBe(TravelMode::Walk);
});

it('creates routes in the profile mode and keeps the mode when the profile changes', function () {
    Queue::fake();
    $user = travelUser(TravelMode::Bicycle);

    // Known places are not looked up again.
    Address::factory()->create(['place_id' => 'a']);
    Address::factory()->create(['place_id' => 'b']);
    $google = Mockery::mock(GoogleAddressService::class);
    $google->shouldNotReceive('validatePlace');
    app()->instance(GoogleAddressService::class, $google);

    $response = $this->actingAs($user, 'sanctum')
        ->postJson('/api/routes', ['start_place_id' => 'a', 'end_place_id' => 'b', 'started_at' => '2026-06-01'])
        ->assertCreated()
        ->assertJsonPath('data.travel_mode', 'bicycle');

    $route = Route::query()->findOrFail($response->json('data.id'));
    expect($route->travel_mode)->toBe(TravelMode::Bicycle);

    $user->profile->update(['travel_mode' => TravelMode::Drive]);
    expect($route->fresh()->travel_mode)->toBe(TravelMode::Bicycle);
});

it('asks google for the route in the travel mode of the route', function (TravelMode $mode, string $googleMode) {
    config(['services.google.routes_api_key' => 'test-key']);
    Cache::flush();
    Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [['distanceMeters' => 4_200]]])]);

    $route = Route::factory()->create([
        'user_id' => travelUser()->id,
        'travel_mode' => $mode,
        'distance_status' => 'pending',
        'distance_km' => null,
    ]);

    (new CalculateRouteDistance($route))->handle(app(GoogleRouteService::class));

    expect($route->fresh()->distance_km)->toEqual(4.2);
    Http::assertSent(fn (Request $request) => $request['travelMode'] === $googleMode);
})->with([
    'car' => [TravelMode::Drive, 'DRIVE'],
    'scooter or bicycle' => [TravelMode::Bicycle, 'BICYCLE'],
    'on foot' => [TravelMode::Walk, 'WALK'],
]);

it('caches distances per travel mode', function () {
    config(['services.google.routes_api_key' => 'test-key']);
    Cache::flush();
    Http::fakeSequence()
        ->push(['routes' => [['distanceMeters' => 10_000]]])
        ->push(['routes' => [['distanceMeters' => 8_000]]]);

    $service = app(GoogleRouteService::class);

    expect($service->getDistanceInKm('A', 'B', 'pa', 'pb'))->toBe(10.0)
        ->and($service->getDistanceInKm('A', 'B', 'pa', 'pb', TravelMode::Bicycle))->toBe(8.0)
        ->and($service->getDistanceInKm('A', 'B', 'pa', 'pb'))->toBe(10.0)
        ->and($service->getDistanceInKm('A', 'B', 'pa', 'pb', TravelMode::Bicycle))->toBe(8.0);

    Http::assertSentCount(2);
});

it('says which kind of route was not found', function () {
    config(['services.google.routes_api_key' => 'test-key']);
    Cache::flush();
    Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => []])]);

    expect(fn () => app(GoogleRouteService::class)->getDistanceInKm('A', 'B', 'pa', 'pb', TravelMode::Walk))
        ->toThrow(GoogleRouteException::class, 'No walking route was found between the selected addresses.');
});

it('lists every trip in the report but moves the odometer only with car trips', function () {
    $user = travelUser();
    travelTrip($user, TravelMode::Drive, '2026-10-02', 20);
    travelTrip($user, TravelMode::Bicycle, '2026-10-03', 5);
    travelTrip($user, TravelMode::Walk, '2026-10-04', 1.5);
    travelTrip($user, TravelMode::Drive, '2026-10-05', 30);

    $report = app(RouteReportService::class)->getOrCreateReport($user, '2026-10-01', '2026-10-31');
    $rows = collect($report->rows);

    // The rows are stored as JSON, which writes 1000.0 as 1000.
    expect($rows->pluck('travel_mode')->all())->toBe(['drive', 'bicycle', 'walk', 'drive'])
        ->and($rows->pluck('odometer_start_km')->all())->toEqual([1000.0, null, null, 1020.0])
        ->and($rows->pluck('odometer_end_km')->all())->toEqual([1020.0, null, null, 1050.0])
        ->and($report->odometer_start_km)->toBe(1000.0)
        ->and($report->odometer_end_km)->toBe(1050.0)
        ->and($report->total_distance_km)->toBe(56.5)
        ->and($user->activeVehicle()->value('odometer_km'))->toEqual(1050.0);

    $html = view('pdf.routes-report', ['report' => $report, 'from' => '01.10.2026', 'to' => '31.10.2026'])->render();
    expect($html)->toContain('Scooter or bicycle')
        ->toContain('On foot')
        ->toContain('by car 50.0 km')
        ->toContain('<td class="reading">–</td>');
});

it('makes a report without car trips without asking for vehicle details', function () {
    $user = travelUser(TravelMode::Bicycle, ['registration_number' => null, 'odometer_km' => null]);
    travelTrip($user, TravelMode::Bicycle, '2026-10-03', 5);

    $report = app(RouteReportService::class)->getOrCreateReport($user, '2026-10-01', '2026-10-31');

    expect($report->odometer_start_km)->toBeNull()
        ->and($report->odometer_end_km)->toBeNull()
        ->and($report->total_distance_km)->toBe(5.0)
        ->and($user->activeVehicle()->value('odometer_km'))->toBeNull();

    $this->actingAs($user)->get(route('reports'))->assertOk()->assertSee('–');
    expect(view('pdf.routes-report', ['report' => $report, 'from' => '01.10.2026', 'to' => '31.10.2026'])->render())->toContain('Not specified')
        ->not->toContain('by car');
});

it('still asks for vehicle details when the period has car trips', function () {
    $user = travelUser(TravelMode::Bicycle, ['registration_number' => null, 'odometer_km' => null]);
    travelTrip($user, TravelMode::Bicycle, '2026-10-03', 5);
    travelTrip($user, TravelMode::Drive, '2026-10-04', 12);

    expect(fn () => app(RouteReportService::class)->getOrCreateReport($user, '2026-10-01', '2026-10-31'))
        ->toThrow(ValidationException::class, 'Add the vehicle registration number to the profile.');
});

it('shows the travel mode on the dashboard', function () {
    $user = travelUser(TravelMode::Walk);
    $route = travelTrip($user, TravelMode::Bicycle, '2026-10-03', 5);
    $route->update([
        'start_address_id' => Address::factory()->create(['formatted_address' => 'Pärnu mnt 10'])->id,
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Travel mode: <strong>On foot</strong>', false)
        ->assertSee('<span class="mode-pill">Scooter or bicycle</span>', false);

    // An edited route keeps its own mode.
    $this->get(route('dashboard', ['edit' => $route->id]))
        ->assertSee('Travel mode: <strong>Scooter or bicycle</strong>', false);
});
