<?php

use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('services.google.places_api_key', 'places-key');
    Config::set('services.google.places_country', 'FI,EE');
    Http::preventStrayRequests();
});

function fakeFindPlace(float $lat = 58.378, float $lng = 26.729): void
{
    Http::fake([
        'maps.googleapis.com/maps/api/place/findplacefromtext/json*' => Http::response([
            'status' => 'OK',
            'candidates' => [['geometry' => ['location' => ['lat' => $lat, 'lng' => $lng]]]],
        ]),
    ]);
}

it('shows country and city fields on the account page', function () {
    $user = User::factory()->withProfile(['first_name' => 'Artur', 'country_code' => 'EE', 'country' => 'Estonia', 'city' => 'Tartu'])->create();

    $this->actingAs($user)
        ->get(route('account'))
        ->assertOk()
        ->assertSee('<option value="EE" selected>Estonia</option>', false)
        ->assertSee('name="city"', false)
        ->assertSee('value="Tartu"', false)
        ->assertDontSee('Country of residence');
});

it('saves the country code with its name and locates the city', function () {
    fakeFindPlace();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => 'Artur', 'country_code' => 'ee', 'city' => 'Tartu'])
        ->assertRedirect(route('account'));

    $profile = $user->profile()->first();

    expect($profile->country_code)->toBe('EE')
        ->and($profile->country)->toBe('Estonia')
        ->and($profile->city)->toBe('Tartu')
        ->and($profile->city_latitude)->toBe(58.378)
        ->and($profile->city_longitude)->toBe(26.729);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'findplacefromtext')
        && $request['input'] === 'Tartu, Estonia'
        && $request['fields'] === 'geometry');
});

it('does not look the city up again when it did not change', function () {
    fakeFindPlace();
    $user = User::factory()->withProfile([
        'first_name' => 'Artur', 'country_code' => 'EE', 'country' => 'Estonia', 'city' => 'Tartu',
        'city_latitude' => 58.378, 'city_longitude' => 26.729,
    ])->create();

    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Artur', 'country_code' => 'EE', 'city' => 'Tartu', 'company_name' => 'Droppie']);

    Http::assertNothingSent();
    expect($user->profile()->first()->city_latitude)->toBe(58.378);
});

it('saves the profile without coordinates when the city cannot be located', function (int $status, array $body) {
    Http::fake(['*' => Http::response($body, $status)]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => 'Artur', 'country_code' => 'EE', 'city' => 'Nowhere'])
        ->assertRedirect(route('account'))
        ->assertSessionHasNoErrors();

    $profile = $user->profile()->first();
    expect($profile->city)->toBe('Nowhere')
        ->and($profile->city_latitude)->toBeNull();
})->with([
    'no results' => [200, ['status' => 'ZERO_RESULTS', 'candidates' => []]],
    'google error' => [500, []],
]);

it('clears the coordinates when the city is removed', function () {
    $user = User::factory()->withProfile([
        'first_name' => 'Artur', 'country_code' => 'EE', 'city' => 'Tartu', 'city_latitude' => 58.378, 'city_longitude' => 26.729,
    ])->create();

    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Artur', 'country_code' => 'EE', 'city' => '']);

    expect($user->profile()->first())->city->toBeNull()->city_latitude->toBeNull();
    Http::assertNothingSent();
});

it('rejects an unknown country code', function () {
    $this->actingAs(User::factory()->create(), 'sanctum')
        ->patchJson('/api/profile', ['country_code' => 'XX'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('country_code');
});

it('maps a country name sent by older api clients to its code', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->patchJson('/api/profile', ['country' => 'estonia'])
        ->assertOk()
        ->assertJsonPath('user.country_code', 'EE');
});

it('prefers the profile country and city in address suggestions', function () {
    Http::fake(['maps.googleapis.com/maps/api/place/autocomplete/json*' => Http::response(['status' => 'ZERO_RESULTS'])]);
    $user = User::factory()->withProfile([
        'first_name' => 'Artur', 'country_code' => 'EE', 'city' => 'Tartu', 'city_latitude' => 58.378, 'city_longitude' => 26.729,
    ])->create();

    $this->actingAs($user, 'sanctum')->getJson('/api/addresses/autocomplete?input=Riia')->assertOk();

    Http::assertSent(fn (Request $request): bool => $request['region'] === 'ee'
        && $request['location'] === '58.378,26.729'
        && (int) $request['radius'] === 50000
        && $request['components'] === 'country:fi|country:ee');
});

it('sends no preference when the profile has no country or city', function () {
    Http::fake(['maps.googleapis.com/maps/api/place/autocomplete/json*' => Http::response(['status' => 'ZERO_RESULTS'])]);

    $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/addresses/autocomplete?input=Riia')->assertOk();

    Http::assertSent(fn (Request $request): bool => ! isset($request['region']) && ! isset($request['location']));
});

function tartuProfileUser(): User
{
    return User::factory()->withProfile([
        'first_name' => 'Artur', 'country_code' => 'EE', 'country' => 'Estonia', 'city' => 'Tartu',
        'city_latitude' => 58.378, 'city_longitude' => 26.729,
    ])->create();
}

/** A Places Autocomplete (Legacy) prediction, with distance_meters as Google adds it when origin is sent. */
function kaldaPrediction(string $placeId, string $city, ?int $distanceMeters): array
{
    return array_filter([
        'place_id' => $placeId,
        'description' => "Kalda tee 43, {$city}, Estonia",
        'structured_formatting' => ['main_text' => 'Kalda tee 43', 'secondary_text' => "{$city}, Estonia"],
        'distance_meters' => $distanceMeters,
    ], fn ($value): bool => $value !== null);
}

function fakeAutocomplete(array $predictions): void
{
    Http::fake(['maps.googleapis.com/maps/api/place/autocomplete/json*' => Http::response([
        'status' => 'OK',
        'predictions' => $predictions,
    ])]);
}

it('sends the profile city as origin and keeps only the suggestions near it', function () {
    fakeAutocomplete([
        kaldaPrediction('place-paikuse', 'Paikuse', 160_000),
        kaldaPrediction('place-tartu', 'Tartu', 1_200),
        kaldaPrediction('place-viljandi', 'Viljandi', 75_000),
        kaldaPrediction('place-elva', 'Elva', 50_000),
    ]);

    $this->actingAs(tartuProfileUser(), 'sanctum')
        ->getJson('/api/addresses/autocomplete?input='.urlencode('Kalda tee 43'))
        ->assertOk()
        ->assertJsonPath('data.*.place_id', ['place-tartu', 'place-elva'])
        // The response format is unchanged: no distance leaks out.
        ->assertJsonMissingPath('data.0.distance_meters');

    Http::assertSent(fn (Request $request): bool => $request['origin'] === '58.378,26.729'
        && $request['location'] === '58.378,26.729'
        && (int) $request['radius'] === 50000
        && ! isset($request['strictbounds']));
});

it('drops far suggestions even when the near Google match repeats a Recent address', function () {
    $user = tartuProfileUser();
    $address = Address::factory()->create([
        'place_id' => 'place-tartu',
        'formatted_address' => 'Kalda tee 43, 50703 Tartu, Estonia',
        'city' => 'Tartu',
        'street' => 'Kalda tee',
    ]);
    $user->addressUsages()->create(['address_id' => $address->id, 'use_count' => 1, 'last_used_at' => now()]);

    fakeAutocomplete([
        kaldaPrediction('place-tartu', 'Tartu', 1_200),
        kaldaPrediction('place-paikuse', 'Paikuse', 160_000),
        kaldaPrediction('place-viljandi', 'Viljandi', 75_000),
    ]);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/addresses/autocomplete?input='.urlencode('Kalda tee 43'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.place_id', 'place-tartu')
        ->assertJsonPath('data.0.source', 'history');
});

it('returns every suggestion when none is near the profile city', function () {
    fakeAutocomplete([
        kaldaPrediction('place-paikuse', 'Paikuse', 160_000),
        kaldaPrediction('place-viljandi', 'Viljandi', 75_000),
        kaldaPrediction('place-unknown', 'Somewhere', null),
    ]);

    $this->actingAs(tartuProfileUser(), 'sanctum')
        ->getJson('/api/addresses/autocomplete?input='.urlencode('Kalda tee 43'))
        ->assertOk()
        ->assertJsonPath('data.*.place_id', ['place-paikuse', 'place-viljandi', 'place-unknown']);
});

it('sends no origin and filters nothing when the profile has no city coordinates', function () {
    fakeAutocomplete([
        kaldaPrediction('place-paikuse', 'Paikuse', 160_000),
        kaldaPrediction('place-tartu', 'Tartu', 1_200),
    ]);
    $user = User::factory()->withProfile(['first_name' => 'Artur', 'country_code' => 'EE', 'city' => 'Tartu'])->create();

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/addresses/autocomplete?input='.urlencode('Kalda tee 43'))
        ->assertOk()
        ->assertJsonPath('data.*.place_id', ['place-paikuse', 'place-tartu']);

    Http::assertSent(fn (Request $request): bool => ! isset($request['origin']) && ! isset($request['location']));
});

it('locates the city again on save when an earlier lookup left no coordinates', function () {
    fakeFindPlace();
    $user = User::factory()->withProfile([
        'first_name' => 'Artur', 'country_code' => 'EE', 'country' => 'Estonia', 'city' => 'Tartu',
        'city_latitude' => null, 'city_longitude' => null,
    ])->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => 'Artur', 'country_code' => 'EE', 'city' => 'Tartu'])
        ->assertRedirect(route('account'));

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'findplacefromtext')
        && $request['input'] === 'Tartu, Estonia');
    expect($user->profile()->first())
        ->city_latitude->toBe(58.378)
        ->city_longitude->toBe(26.729);
});

it('locates the city again when only one coordinate is missing', function () {
    fakeFindPlace();
    $user = User::factory()->withProfile([
        'first_name' => 'Artur', 'country_code' => 'EE', 'country' => 'Estonia', 'city' => 'Tartu',
        'city_latitude' => 58.378, 'city_longitude' => null,
    ])->create();

    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Artur', 'country_code' => 'EE', 'city' => 'Tartu']);

    Http::assertSentCount(1);
    expect($user->profile()->first()->city_longitude)->toBe(26.729);
});

it('does not call Google on save when no city is set', function () {
    $user = User::factory()->withProfile(['first_name' => 'Artur', 'country_code' => 'EE', 'city' => null])->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => 'Artur', 'country_code' => 'EE', 'company_name' => 'Droppie'])
        ->assertRedirect(route('account'));

    Http::assertNothingSent();
});
