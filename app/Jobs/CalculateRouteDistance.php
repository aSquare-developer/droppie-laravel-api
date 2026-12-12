<?php

namespace App\Jobs;

use App\Enums\DistanceStatus;
use App\Enums\TravelMode;
use App\Exceptions\GoogleRouteException;
use App\Models\Route;
use App\Services\FailureAlerter;
use App\Services\GoogleRouteService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class CalculateRouteDistance implements ShouldQueue
{
    use Queueable;

    /**
     * Retries for temporary Google failures live here, not in the HTTP client, so a route
     * costs at most $tries Google requests while Google is down.
     */
    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [15, 60];

    public int $timeout = 45;

    public bool $failOnTimeout = true;

    /**
     * Create a new job instance.
     */
    public function __construct(public Route $route)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(GoogleRouteService $googleRouteService): void
    {
        $this->route->loadMissing(['startAddress', 'endAddress']);

        if (! $this->route->startAddress || ! $this->route->endAddress) {
            throw new \RuntimeException('Route addresses are missing.');
        }

        $this->route->update([
            'distance_status' => DistanceStatus::Processing,
            'distance_error' => null,
        ]);

        try {
            $distanceKm = $googleRouteService->getDistanceInKm(
                $this->route->startAddress->formatted_address,
                $this->route->endAddress->formatted_address,
                $this->route->startAddress->place_id,
                $this->route->endAddress->place_id,
                $this->route->travel_mode ?? TravelMode::Drive,
            );
        } catch (GoogleRouteException $exception) {
            if ($exception->isRetryable()) {
                throw $exception;
            }

            // A missing or rejected API key needs the administrator. "No route" is about the
            // addresses the user picked and is shown on the route itself.
            if ($exception->reason !== GoogleRouteException::NO_ROUTE) {
                app(FailureAlerter::class)->alert(self::class, $exception, [
                    'route_id' => $this->route->id,
                    'reason' => $exception->reason,
                ]);

                // The job ends normally here, so report the error to the log and Sentry ourselves.
                report($exception);
            }

            $this->failed($exception);

            return;
        }

        $this->route->update([
            'distance_km' => $distanceKm,
            'distance_status' => DistanceStatus::Completed,
        ]);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Route distance job failed', [
            'route_id' => $this->route->id,
            'exception' => $exception->getMessage(),
            'exception_class' => $exception::class,
        ]);

        $this->route->update([
            'distance_status' => DistanceStatus::Failed,
            'distance_error' => $exception instanceof GoogleRouteException
                ? $exception->getMessage()
                : 'Unable to calculate route distance.',
        ]);
    }
}
