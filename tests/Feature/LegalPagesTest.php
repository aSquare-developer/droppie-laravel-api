<?php

use App\Models\Address;
use App\Models\Route;
use App\Models\User;
use App\Services\RouteReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const GOOGLE_TERMS_SENTENCE = 'Droppie uses Google Maps features and content. By using Droppie you are bound by the';
const GOOGLE_PRIVACY_SENTENCE = 'We use the Google Maps APIs. See the';

function configureLegal(array $overrides = []): void
{
    config(['legal' => array_merge([
        'operator_name' => 'Example Operator OÜ',
        'registry_code' => '12345678',
        'address' => 'Example street 1, Tallinn',
        'contact_email' => 'privacy@example.test',
        'effective_date' => '2027-01-15',
    ], $overrides)]);
}

function legalActAs(string $who): mixed
{
    return match ($who) {
        'guest' => test(),
        'verified' => test()->actingAs(User::factory()->create()),
        'unverified' => test()->actingAs(User::factory()->unverified()->create()),
    };
}

it('opens both legal pages for guests, verified and unverified users', function (string $who, string $page) {
    configureLegal();

    legalActAs($who)->get(route($page))
        ->assertOk()
        ->assertSee($page === 'terms' ? 'Terms of Use' : 'Privacy Policy')
        ->assertSee('Example Operator OÜ')
        ->assertSee('privacy@example.test')
        ->assertSee('15 January 2027');
})->with(['guest', 'verified', 'unverified'])->with(['terms', 'privacy']);

it('serves the pages at /terms and /privacy', function () {
    configureLegal();

    $this->get('/terms')->assertOk();
    $this->get('/privacy')->assertOk();
});

it('contains the required Google sentences with their links', function () {
    configureLegal();

    $this->get(route('terms'))
        ->assertSee(GOOGLE_TERMS_SENTENCE)
        ->assertSee('<a href="https://maps.google.com/help/terms_maps/"', false)
        ->assertSee('Google Maps/Google Earth Additional Terms of Service')
        ->assertSee('<a href="https://policies.google.com/privacy"', false);

    $this->get(route('privacy'))
        ->assertSee(GOOGLE_PRIVACY_SENTENCE)
        ->assertSee('<a href="https://policies.google.com/privacy"', false)
        ->assertSee('https://www.aki.ee');
});

it('shows the optional operator lines only when they are set', function () {
    configureLegal();

    $this->get(route('privacy'))
        ->assertSee('Registry code: 12345678')
        ->assertSee('Address: Example street 1, Tallinn');

    configureLegal(['registry_code' => '', 'address' => null]);

    $this->get(route('privacy'))
        ->assertOk()
        ->assertDontSee('Registry code:')
        ->assertDontSee('Address:');
});

it('answers 404 and hides the links in production while a required value is missing', function (string $key, ?string $value) {
    app()->detectEnvironment(fn (): string => 'production');
    configureLegal([$key => $value]);

    $this->get(route('terms'))->assertNotFound();
    $this->get(route('privacy'))->assertNotFound();

    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee(route('terms'))
        ->assertDontSee(route('privacy'))
        ->assertDontSee('By creating an account you agree');

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Terms of Use')
        ->assertDontSee('Privacy Policy');
})->with([
    'no operator name' => ['operator_name', null],
    'blank operator name' => ['operator_name', '   '],
    'no contact email' => ['contact_email', ''],
    'invalid contact email' => ['contact_email', 'not-an-email'],
    'no effective date' => ['effective_date', null],
    'invalid effective date' => ['effective_date', '2027-02-30'],
    'wrong date format' => ['effective_date', '15.01.2027'],
]);

it('publishes the pages in production once the required values are set', function () {
    app()->detectEnvironment(fn (): string => 'production');
    configureLegal(['registry_code' => null, 'address' => null]);

    $this->get(route('terms'))->assertOk()->assertDontSee('Draft:');
    $this->get(route('privacy'))->assertOk();
    $this->get(route('login'))->assertSee(route('terms'))->assertSee(route('privacy'));
});

it('opens the pages outside production with a draft notice naming the missing variables', function () {
    configureLegal(['operator_name' => null, 'contact_email' => null, 'effective_date' => null]);

    $this->get(route('terms'))
        ->assertOk()
        ->assertSee('Draft: set LEGAL_OPERATOR_NAME, LEGAL_CONTACT_EMAIL, LEGAL_EFFECTIVE_DATE')
        ->assertSee('Not configured (LEGAL_OPERATOR_NAME)');
});

it('shows the legal footer on guest and signed-in pages', function (string $page, bool $auth) {
    configureLegal();
    $request = $auth ? $this->actingAs(User::factory()->create()) : $this;

    $request->get(route($page))
        ->assertOk()
        ->assertSee('<footer class="site-footer">', false)
        ->assertSeeInOrder(['Terms of Use', 'Privacy Policy'])
        ->assertSee('href="'.route('terms').'"', false)
        ->assertSee('href="'.route('privacy').'"', false);
})->with([
    'login' => ['login', false],
    'register' => ['register', false],
    'forgot password' => ['password.request', false],
    'dashboard' => ['dashboard', true],
    'reports' => ['reports', true],
    'account' => ['account', true],
    'support' => ['support', true],
]);

it('shows the footer on the verification notice and on the legal pages themselves', function () {
    configureLegal();

    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('verification.notice'))
        ->assertOk()
        ->assertSee('<footer class="site-footer">', false);

    $this->get(route('terms'))->assertSee('<footer class="site-footer">', false);
});

it('tells users on sign-in and registration that an account means agreeing to the terms', function (string $page) {
    configureLegal();

    $this->get(route($page))
        ->assertOk()
        ->assertSee('By creating an account you agree to the')
        ->assertSee('and acknowledge the')
        ->assertSeeInOrder(['Continue with Google', '<form', 'By creating an account you agree'], false);
})->with(['login', 'register']);

it('puts the Google Maps attribution in the address suggestions and on the trip list', function () {
    $user = User::factory()->withVehicle()->create();
    $route = Route::factory()->create(['user_id' => $user->id, 'distance_status' => 'completed']);

    $response = $this->actingAs($user)
        ->get(route('dashboard', ['date' => $route->started_at->toDateString()]))
        ->assertOk();

    $html = $response->getContent();

    // Inside each suggestion box, after the list that JavaScript fills.
    foreach (['start', 'end'] as $field) {
        expect($html)->toMatch('/data-address-suggestions="'.$field.'" hidden>\s*<div class="address-suggestion-list" data-address-suggestion-list><\/div>\s*<div class="google-attribution"/');
    }

    // Below the trip list, outside the regions the status refresh replaces.
    expect($html)->toContain('class="google-attribution google-attribution-list"')
        ->and(substr_count($html, 'alt="Google Maps"'))->toBe(6)
        ->and($html)->toContain('images/google-maps/GoogleMaps_Logo_Gray.svg')
        ->and($html)->toContain('images/google-maps/GoogleMaps_Logo_White.svg');
});

it('shows the attribution on the edit form only when it holds a saved address', function () {
    $user = User::factory()->withVehicle()->create();
    $route = Route::factory()->create(['user_id' => $user->id, 'distance_status' => 'completed']);

    $this->actingAs($user)
        ->get(route('dashboard', ['edit' => $route->id]))
        ->assertOk()
        ->assertSee('google-attribution google-attribution-form', false);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertDontSee('google-attribution-form', false);
});

it('does not show the trip list attribution when there are no trips', function () {
    $this->actingAs(User::factory()->withVehicle()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('google-attribution-list', false);
});

it('puts the attribution next to the report history', function () {
    $user = User::factory()->withProfile(['first_name' => 'Mari', 'last_name' => 'Tamm'])->withVehicle(['registration_number' => '123 ABC', 'odometer_km' => 10])->create();
    Route::factory()->create(['user_id' => $user->id, 'started_at' => '2026-06-01', 'distance_status' => 'completed', 'distance_km' => 5]);
    app(RouteReportService::class)->getOrCreateReport($user, '2026-06-01', '2026-06-30');

    $this->actingAs($user)
        ->get(route('reports'))
        ->assertOk()
        ->assertSeeInOrder(['</table>', 'google-attribution google-attribution-list'], false);
});

it('includes the Google Maps logo in the PDF report right after the table', function () {
    $user = User::factory()
        ->withProfile(['first_name' => 'Mari', 'last_name' => 'Tamm'])
        ->withVehicle(['registration_number' => '123 ABC', 'odometer_km' => 1000])
        ->create();
    $start = Address::factory()->create(['formatted_address' => 'Mannerheimintie 1, Helsinki']);
    $end = Address::factory()->create(['formatted_address' => 'Otakaari 1, Espoo']);
    Route::factory()->create([
        'user_id' => $user->id,
        'start_address_id' => $start->id,
        'end_address_id' => $end->id,
        'started_at' => '2026-06-01',
        'distance_km' => 2.5,
        'distance_status' => 'completed',
    ]);
    $report = app(RouteReportService::class)->getOrCreateReport($user, '2026-06-01', '2026-06-30');

    $logo = base64_encode(file_get_contents(public_path('images/google-maps/GoogleMaps_Logo_Gray.svg')));

    $this->view('pdf.routes-report', ['report' => $report, 'from' => '01.06.2026', 'to' => '30.06.2026'])
        ->assertSeeInOrder(['Mannerheimintie 1, Helsinki', '</table>', 'class="google-attribution"', 'Total:'], false)
        ->assertSee('src="data:image/svg+xml;base64,'.$logo.'" alt="Google Maps"', false);
});

it('keeps the official logo files in place', function (string $file) {
    expect(public_path('images/google-maps/'.$file))->toBeFile();
})->with(['GoogleMaps_Logo_Gray.svg', 'GoogleMaps_Logo_White.svg', 'GoogleMaps_Logo_Gray_4x.png']);
