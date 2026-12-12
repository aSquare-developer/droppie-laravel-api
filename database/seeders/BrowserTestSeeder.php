<?php

namespace Database\Seeders;

use App\Enums\DistanceStatus;
use App\Models\Address;
use App\Models\Route;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data for the Playwright browser tests (tests/Browser): one verified user with a finished and a
 * queued route on the same day. There is no queue worker during the tests, so the queued route
 * stays queued until a test finishes it.
 */
class BrowserTestSeeder extends Seeder
{
    public const EMAIL = 'browser@example.com';

    public const PASSWORD = 'droppie-browser-2026';

    public function run(): void
    {
        $user = User::factory()
            ->withProfile(['first_name' => 'Mari'])
            ->withVehicle(['registration_number' => '123 ABC'])
            ->create(['email' => self::EMAIL, 'password' => self::PASSWORD]);

        $vehicle = $user->activeVehicle()->first();

        foreach ([
            ['Tartu mnt 1, Tallinn', 'Narva mnt 5, Tallinn', DistanceStatus::Completed, 10.0],
            ['Pärnu mnt 10, Tallinn', 'Ülikooli 18, Tartu', DistanceStatus::Pending, null],
        ] as [$from, $to, $status, $distance]) {
            Route::factory()->create([
                'user_id' => $user->id,
                'vehicle_id' => $vehicle->id,
                'start_address_id' => Address::factory()->create(['formatted_address' => $from])->id,
                'end_address_id' => Address::factory()->create(['formatted_address' => $to])->id,
                'started_at' => '2026-06-01',
                'distance_km' => $distance,
                'distance_status' => $status,
            ]);
        }
    }
}
