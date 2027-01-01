<?php

namespace App\Models;

use App\Enums\TravelMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['first_name', 'last_name', 'company_name', 'travel_mode', 'country', 'country_code', 'city', 'city_latitude', 'city_longitude'])]
class UserProfile extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'travel_mode' => 'drive',
    ];

    protected function casts(): array
    {
        return [
            'travel_mode' => TravelMode::class,
            'city_latitude' => 'float',
            'city_longitude' => 'float',
        ];
    }

    /**
     * Preferences for address suggestions: prefer the profile country and places near the
     * profile city. When Google finds matches near the city, matches farther away are hidden;
     * when it finds none, addresses elsewhere are still suggested (GoogleAddressService).
     *
     * @return array{region?: string, location?: array{0: float, 1: float}}
     */
    public function addressSearchBias(): array
    {
        $bias = [];

        if (filled($this->country_code)) {
            $bias['region'] = strtolower($this->country_code);
        }

        if ($this->city_latitude !== null && $this->city_longitude !== null) {
            $bias['location'] = [$this->city_latitude, $this->city_longitude];
        }

        return $bias;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
