<?php

namespace App\Services;

use App\Exceptions\AddressLookupException;
use App\Exceptions\InvalidAddressException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoogleAddressService
{
    public function __construct(private readonly ApiUsageCounter $usage = new ApiUsageCounter)
    {
        //
    }

    /**
     * Radius around the profile city: suggestions inside it are preferred, and when any of
     * them is inside it, the ones farther away are dropped.
     */
    private const CITY_BIAS_RADIUS_METERS = 50000;

    /**
     * @param  array{region?: string, location?: array{0: float, 1: float}}  $bias
     * @return array<int, array<string, string|null>>
     */
    public function autocomplete(string $input, ?string $sessionToken = null, array $bias = []): array
    {
        $input = trim($input);

        if (mb_strlen($input) < 3) {
            return [];
        }

        $params = [
            'input' => $input,
            'key' => $this->placesApiKey(),
            'language' => config('services.google.maps_language', 'en'),
            'types' => 'address',
        ];

        if ($sessionToken) {
            $params['sessiontoken'] = $sessionToken;
        }

        if ($components = $this->countryComponents()) {
            $params['components'] = $components;
        }

        // region only ranks results; components above restricts them to the configured countries.
        if (filled($bias['region'] ?? null)) {
            $params['region'] = $bias['region'];
        }

        // location and radius rank places near the profile city higher, but Google still returns
        // matches from elsewhere. origin adds distance_meters to every prediction, which
        // nearProfileCity() below uses to drop those far matches. No strictbounds: typing another
        // city's name must still find addresses there.
        if (isset($bias['location'])) {
            $params['location'] = implode(',', $bias['location']);
            $params['radius'] = self::CITY_BIAS_RADIUS_METERS;
            $params['origin'] = $params['location'];
        }

        $payload = $this->googleGet(
            'https://maps.googleapis.com/maps/api/place/autocomplete/json',
            $params,
            'Google Places Autocomplete',
            ApiUsageCounter::PLACES_AUTOCOMPLETE
        );

        if (($payload['status'] ?? null) === 'ZERO_RESULTS') {
            return [];
        }

        $this->ensureGoogleStatus($payload, 'Google Places Autocomplete');

        $predictions = collect($payload['predictions'] ?? []);

        // Filtered here, while distance_meters is still available, and before AddressLookupService
        // drops the results that repeat the user's history, so those still count as near ones.
        if (isset($bias['location'])) {
            $predictions = $this->nearProfileCity($predictions);
        }

        return $predictions
            ->map(fn (array $prediction): array => [
                'place_id' => $prediction['place_id'] ?? null,
                'description' => $prediction['description'] ?? null,
                'main_text' => data_get($prediction, 'structured_formatting.main_text'),
                'secondary_text' => data_get($prediction, 'structured_formatting.secondary_text'),
            ])
            ->filter(fn (array $prediction): bool => filled($prediction['place_id']) && filled($prediction['description']))
            ->values()
            ->all();
    }

    /**
     * The predictions within CITY_BIAS_RADIUS_METERS of the profile city, when there is at least
     * one; otherwise all of them, so an address elsewhere is still found (for example when the
     * user types another city's name).
     *
     * @param  Collection<int, array<string, mixed>>  $predictions
     * @return Collection<int, array<string, mixed>>
     */
    private function nearProfileCity(Collection $predictions): Collection
    {
        $near = $predictions->filter(
            fn (array $prediction): bool => is_numeric($prediction['distance_meters'] ?? null)
                && $prediction['distance_meters'] <= self::CITY_BIAS_RADIUS_METERS
        );

        return $near->isNotEmpty() ? $near : $predictions;
    }

    /**
     * Coordinates of a city, used to bias address suggestions towards it. Returns null when
     * Google cannot find it or is unavailable; the caller then simply skips the bias.
     *
     * @return array{0: float, 1: float}|null
     */
    public function locateCity(string $city, ?string $countryCode = null): ?array
    {
        $city = trim($city);

        if ($city === '' || blank(config('services.google.places_api_key'))) {
            return null;
        }

        $country = $countryCode ? config('countries.'.strtoupper($countryCode)) : null;

        try {
            $payload = $this->googleGet(
                'https://maps.googleapis.com/maps/api/place/findplacefromtext/json',
                [
                    'input' => collect([$city, $country])->filter()->implode(', '),
                    'inputtype' => 'textquery',
                    'fields' => 'geometry',
                    'language' => config('services.google.maps_language', 'en'),
                    'key' => $this->placesApiKey(),
                ],
                'Google Find Place',
                ApiUsageCounter::PLACES_FIND_PLACE
            );
        } catch (AddressLookupException|ConnectionException) {
            return null;
        }

        $lat = data_get($payload, 'candidates.0.geometry.location.lat');
        $lng = data_get($payload, 'candidates.0.geometry.location.lng');

        return ($payload['status'] ?? null) === 'OK' && is_numeric($lat) && is_numeric($lng)
            ? [(float) $lat, (float) $lng]
            : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function validatePlace(string $placeId, ?string $sessionToken = null): array
    {
        $placeId = trim($placeId);

        if ($placeId === '') {
            throw new InvalidAddressException('Select an address from the suggestions.');
        }

        $params = [
            'place_id' => $placeId,
            'key' => $this->placesApiKey(),
            'fields' => 'place_id,formatted_address,address_component,geometry,name',
            'language' => config('services.google.maps_language', 'en'),
        ];

        if ($sessionToken) {
            $params['sessiontoken'] = $sessionToken;
        }

        $payload = $this->googleGet(
            'https://maps.googleapis.com/maps/api/place/details/json',
            $params,
            'Google Place Details',
            ApiUsageCounter::PLACES_DETAILS
        );

        $this->ensureGoogleStatus($payload, 'Google Place Details', invalidStatuses: ['INVALID_REQUEST', 'NOT_FOUND', 'ZERO_RESULTS']);

        $result = $payload['result'] ?? null;

        if (! is_array($result)) {
            throw new InvalidAddressException('Google did not return details for the selected address.');
        }

        $address = $this->normalizePlaceResult($result, $placeId);
        $this->ensureCompleteAddress($address);
        $this->ensurePostalValidation($address);

        return $address;
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function normalizePlaceResult(array $result, string $fallbackPlaceId): array
    {
        $components = collect($result['address_components'] ?? []);

        $component = function (array|string $types, string $field = 'long_name') use ($components): ?string {
            foreach ((array) $types as $type) {
                $match = $components->first(
                    fn (array $component): bool => in_array($type, $component['types'] ?? [], true)
                );

                if ($match) {
                    return $match[$field] ?? $match['long_name'] ?? null;
                }
            }

            return null;
        };

        $postalCode = $component('postal_code');
        $postalCodeSuffix = $component('postal_code_suffix');

        if ($postalCode && $postalCodeSuffix) {
            $postalCode = $postalCode.'-'.$postalCodeSuffix;
        }

        return [
            'place_id' => $result['place_id'] ?? $fallbackPlaceId,
            'formatted_address' => $result['formatted_address'] ?? null,
            'postal_code' => $postalCode,
            'city' => $component([
                'locality',
                'postal_town',
                'administrative_area_level_3',
                'administrative_area_level_2',
                'sublocality',
                'sublocality_level_1',
            ]),
            'country' => $component('country'),
            'country_code' => $component('country', 'short_name'),
            'street' => $component('route'),
            'street_number' => $component('street_number'),
            'latitude' => data_get($result, 'geometry.location.lat'),
            'longitude' => data_get($result, 'geometry.location.lng'),
        ];
    }

    /**
     * @param  array<string, mixed>  $address
     */
    private function ensureCompleteAddress(array $address): void
    {
        $required = [
            'formatted_address' => 'formatted address',
            'postal_code' => 'postal code',
            'city' => 'city',
            'country' => 'country',
            'street' => 'street',
            'street_number' => 'building number',
            'latitude' => 'coordinates',
            'longitude' => 'coordinates',
        ];

        $missing = collect($required)
            ->filter(fn (string $label, string $key): bool => blank($address[$key] ?? null))
            ->values()
            ->unique()
            ->all();

        if ($missing !== []) {
            throw new InvalidAddressException(
                'The selected address is missing: '.implode(', ', $missing).'. Select an exact address with a postal code, city, street, and building number.'
            );
        }
    }

    /**
     * @param  array<string, mixed>  $address
     */
    private function ensurePostalValidation(array $address): void
    {
        if (! config('services.google.address_validation_enabled', false)) {
            return;
        }

        $payload = [
            'address' => [
                'regionCode' => $address['country_code'],
                'locality' => $address['city'],
                'postalCode' => $address['postal_code'],
                'addressLines' => [
                    Str::of($address['street'].' '.$address['street_number'])->squish()->toString(),
                ],
            ],
        ];

        $response = Http::timeout(8)
            ->beforeSending(fn () => $this->usage->record(ApiUsageCounter::ADDRESS_VALIDATION))
            ->withHeaders([
                'X-Goog-Api-Key' => $this->addressValidationApiKey(),
            ])
            ->post('https://addressvalidation.googleapis.com/v1:validateAddress', $payload);

        if (! $response->successful()) {
            throw new AddressLookupException('Google Address Validation API is currently unavailable.');
        }

        $verdict = $response->json('result.verdict', []);

        if (
            ($verdict['hasUnconfirmedComponents'] ?? false)
            || ($verdict['hasUnresolvedTokens'] ?? false)
            || ($verdict['hasReplacedComponents'] ?? false)
        ) {
            throw new InvalidAddressException('Google could not confirm all address components. Check the postal code, city, street, and building number.');
        }
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function googleGet(string $url, array $params, string $context, string $service): array
    {
        $response = Http::timeout(8)
            ->beforeSending(fn () => $this->usage->record($service))
            ->get($url, $params);

        if (! $response->successful()) {
            throw new AddressLookupException($context.' is currently unavailable.');
        }

        return $response->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, string>  $invalidStatuses
     */
    private function ensureGoogleStatus(array $payload, string $context, array $invalidStatuses = []): void
    {
        $status = $payload['status'] ?? null;

        if ($status === 'OK') {
            return;
        }

        $message = $payload['error_message'] ?? ($context.' returned status '.($status ?: 'UNKNOWN').'.');

        if (in_array($status, $invalidStatuses, true)) {
            throw new InvalidAddressException('Select an address from the suggestions.');
        }

        throw new AddressLookupException($message);
    }

    private function placesApiKey(): string
    {
        $key = config('services.google.places_api_key');

        if (blank($key)) {
            throw new AddressLookupException('Google Places API key is not configured.');
        }

        return $key;
    }

    private function addressValidationApiKey(): string
    {
        $key = config('services.google.address_validation_api_key');

        if (blank($key)) {
            throw new AddressLookupException('Google Address Validation API key is not configured.');
        }

        return $key;
    }

    private function countryComponents(): ?string
    {
        $countries = collect(explode(',', (string) config('services.google.places_country')))
            ->map(fn (string $country): string => strtolower(trim($country)))
            ->filter()
            ->map(fn (string $country): string => 'country:'.$country)
            ->implode('|');

        return $countries !== '' ? $countries : null;
    }
}
