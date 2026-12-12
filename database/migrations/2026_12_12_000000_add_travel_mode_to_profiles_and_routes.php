<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Until now every route was a car route, so existing profiles and routes become "drive".
     */
    public function up(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->string('travel_mode', 20)->default('drive')->after('company_name');
        });

        Schema::table('routes', function (Blueprint $table) {
            $table->string('travel_mode', 20)->default('drive')->after('vehicle_id');
        });

        // A report without car trips may have no odometer readings.
        Schema::table('trip_reports', function (Blueprint $table) {
            $table->decimal('odometer_start_km', 10, 1)->nullable()->change();
            $table->decimal('odometer_end_km', 10, 1)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('trip_reports', function (Blueprint $table) {
            $table->decimal('odometer_start_km', 10, 1)->default(0)->nullable(false)->change();
            $table->decimal('odometer_end_km', 10, 1)->default(0)->nullable(false)->change();
        });

        Schema::table('routes', function (Blueprint $table) {
            $table->dropColumn('travel_mode');
        });

        Schema::table('user_profiles', function (Blueprint $table) {
            $table->dropColumn('travel_mode');
        });
    }
};
