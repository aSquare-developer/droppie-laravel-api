<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Laravel's database cache only deletes an expired row when its key is read again, so keys
 * that are never read again (old route distances, rate limiter counters) stay forever.
 */
class PruneExpiredCache extends Command
{
    protected $signature = 'cache:prune-expired';

    protected $description = 'Delete expired rows from the database cache and cache lock tables';

    public function handle(): int
    {
        $store = (string) config('cache.default');

        if (config("cache.stores.{$store}.driver") !== 'database') {
            $this->components->info("The [{$store}] cache store does not use the database; nothing to prune.");

            return self::SUCCESS;
        }

        $now = now()->getTimestamp();
        $connection = config("cache.stores.{$store}.connection");
        $deleted = [];

        foreach ([
            // Both keys exist in config/cache.php but may be null, as lock_table is by default.
            'cache' => config("cache.stores.{$store}.table") ?: 'cache',
            'locks' => config("cache.stores.{$store}.lock_table") ?: 'cache_locks',
        ] as $label => $table) {
            $deleted[$label] = Schema::connection($connection)->hasTable($table)
                ? DB::connection($connection)->table($table)->where('expiration', '<=', $now)->delete()
                : 0;
        }

        $this->components->info("Deleted {$deleted['cache']} expired cache rows and {$deleted['locks']} expired locks.");

        return self::SUCCESS;
    }
}
