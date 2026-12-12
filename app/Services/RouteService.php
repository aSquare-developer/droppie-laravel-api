<?php

namespace App\Services;

use App\Enums\DistanceStatus;
use App\Enums\TravelMode;
use App\Exceptions\AddressLookupException;
use App\Exceptions\InvalidAddressException;
use App\Jobs\CalculateRouteDistance;
use App\Models\Address;
use App\Models\Route;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class RouteService
{
    public function __construct(private readonly AddressLookupService $addresses)
    {
        //
    }

    public function createRoute(User $user, array $data): Route
    {
        // Every route belongs to the user's trip log (the active vehicle record), whatever the mode,
        // so PDF reports and their sequence stay one per vehicle record. Only car trips move the odometer.
        $vehicle = $user->requireActiveVehicle();

        $route = $user->routes()->create([
            ...Arr::only($data, ['started_at']),
            'vehicle_id' => $vehicle->id,
            'travel_mode' => $user->profile?->travel_mode ?? TravelMode::Drive,
            'start_address_id' => $this->resolveAddress($user, 'start', $data['start_place_id'], $data['start_address_session_token'] ?? null)->id,
            'end_address_id' => $this->resolveAddress($user, 'end', $data['end_place_id'], $data['end_address_session_token'] ?? null)->id,
            'distance_status' => DistanceStatus::Pending,
        ]);

        CalculateRouteDistance::dispatch($route);

        return $route->load(['startAddress', 'endAddress']);
    }

    public function updateRoute(Route $route, array $data): Route
    {
        $this->ensureRouteCanBeChanged($route);

        $payload = Arr::only($data, ['started_at']);
        $user = $route->user;

        if (array_key_exists('start_place_id', $data)) {
            $payload = [
                ...$payload,
                'start_address_id' => $this->resolveAddress($user, 'start', $data['start_place_id'], $data['start_address_session_token'] ?? null)->id,
            ];
        }

        if (array_key_exists('end_place_id', $data)) {
            $payload = [
                ...$payload,
                'end_address_id' => $this->resolveAddress($user, 'end', $data['end_place_id'], $data['end_address_session_token'] ?? null)->id,
            ];
        }

        $route->fill($payload);

        $addressesChanged = $route->isDirty([
            'start_address_id',
            'end_address_id',
        ]);

        if ($addressesChanged) {
            $route->distance_km = null;
            $route->distance_status = DistanceStatus::Pending;
            $route->distance_error = null;
        }

        $route->save();

        if ($addressesChanged) {
            CalculateRouteDistance::dispatch($route->fresh());
        }

        return $route->fresh(['startAddress', 'endAddress']);
    }

    public function deleteRoute(Route $route): void
    {
        $this->ensureRouteCanBeChanged($route);

        $route->delete();
    }

    private function ensureRouteCanBeChanged(Route $route): void
    {
        if ($route->isDistanceCalculationInProgress()) {
            throw new ConflictHttpException('Route cannot be edited or deleted while distance is being calculated.');
        }
    }

    private function resolveAddress(User $user, string $prefix, string $placeId, ?string $sessionToken): Address
    {
        try {
            return $this->addresses->resolvePlace($user, $placeId, $sessionToken);
        } catch (InvalidAddressException $exception) {
            throw ValidationException::withMessages([
                $prefix.'_place_id' => $exception->getMessage(),
            ]);
        } catch (AddressLookupException $exception) {
            throw new HttpException(503, $exception->getMessage(), $exception);
        }
    }
}
