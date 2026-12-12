<?php

namespace App\Enums;

/**
 * How the user travels. Chosen in the profile; every route keeps the mode it was created with,
 * so changing the profile never changes old trips.
 */
enum TravelMode: string
{
    case Drive = 'drive';
    case Bicycle = 'bicycle';
    case Walk = 'walk';

    public function label(): string
    {
        return match ($this) {
            self::Drive => 'Car',
            self::Bicycle => 'Scooter or bicycle',
            self::Walk => 'On foot',
        };
    }

    /**
     * Google Routes API travelMode. Scooters ride where bicycles do, so they share BICYCLE.
     */
    public function googleTravelMode(): string
    {
        return match ($this) {
            self::Drive => 'DRIVE',
            self::Bicycle => 'BICYCLE',
            self::Walk => 'WALK',
        };
    }

    public function noRouteMessage(): string
    {
        return match ($this) {
            self::Drive => 'No drivable route was found between the selected addresses.',
            self::Bicycle => 'No cycling route was found between the selected addresses.',
            self::Walk => 'No walking route was found between the selected addresses.',
        };
    }

    /**
     * Only car trips move the vehicle's odometer.
     */
    public function usesCar(): bool
    {
        return $this === self::Drive;
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        $labels = [];

        foreach (self::cases() as $mode) {
            $labels[$mode->value] = $mode->label();
        }

        return $labels;
    }
}
