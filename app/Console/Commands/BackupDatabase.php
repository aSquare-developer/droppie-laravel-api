<?php

namespace App\Console\Commands;

use App\Services\FailureAlerter;
use App\Support\MysqlClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * A compressed, consistent dump of the application database (one transaction, so the app keeps
 * running). Old dumps are deleted only after a new one succeeded, so a broken run never leaves
 * the server without backups.
 */
class BackupDatabase extends Command
{
    public const PREFIX = 'droppie-';

    public const SUFFIX = '.sql.gz';

    protected $signature = 'db:backup';

    protected $description = 'Dump the database into a compressed file and delete old backups';

    public function handle(FailureAlerter $alerter): int
    {
        $directory = (string) config('backup.path');
        $target = $directory.'/'.self::PREFIX.now()->format('Y-m-d-His').self::SUFFIX;
        $partial = $target.'.part';
        $optionsFile = null;

        try {
            $connection = MysqlClient::connection();
            $binary = MysqlClient::binary(config('backup.dump_binary'), ['mariadb-dump', 'mysqldump']);

            File::ensureDirectoryExists($directory, 0700);
            $optionsFile = MysqlClient::optionsFile($connection);

            $this->dump($binary, $optionsFile, (string) $connection['database'], $partial);

            rename($partial, $target);
            chmod($target, 0600);
        } catch (Throwable $exception) {
            File::delete($partial);
            $alerter->alert('Database backup', $exception, ['target' => $target]);
            $this->components->error('Backup failed: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            if ($optionsFile !== null) {
                File::delete($optionsFile);
            }
        }

        $this->components->info(sprintf('Backup written to %s (%s).', $target, $this->size(filesize($target))));

        $deleted = $this->prune($directory, $target);

        if ($deleted > 0) {
            $this->components->info("Deleted {$deleted} backup(s) older than ".config('backup.keep_days').' days.');
        }

        return self::SUCCESS;
    }

    private function dump(string $binary, string $optionsFile, string $database, string $partial): void
    {
        $process = new Process([
            $binary,
            // Must be the first option.
            '--defaults-extra-file='.$optionsFile,
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--no-tablespaces',
            '--hex-blob',
            '--default-character-set=utf8mb4',
            $database,
        ]);
        $process->setTimeout(max(60, (int) config('backup.timeout_seconds')));

        $gzip = gzopen($partial, 'wb6');

        if ($gzip === false) {
            throw new RuntimeException("Could not write {$partial}.");
        }

        chmod($partial, 0600);
        $tail = '';
        $errors = '';

        try {
            $process->run(function (string $type, string $chunk) use ($gzip, &$tail, &$errors): void {
                if ($type === Process::ERR) {
                    $errors .= $chunk;

                    return;
                }

                gzwrite($gzip, $chunk);
                $tail = substr($tail.$chunk, -200);
            });
        } finally {
            gzclose($gzip);
        }

        if (! $process->isSuccessful()) {
            throw new RuntimeException(sprintf('%s exited with code %d: %s', basename($binary), $process->getExitCode(), trim($errors)));
        }

        // Both tools end a complete dump with this comment; without it the dump was cut off.
        if (! str_contains($tail, '-- Dump completed')) {
            throw new RuntimeException(basename($binary).' did not finish the dump.');
        }
    }

    private function prune(string $directory, string $keep): int
    {
        $cutoff = now()->subDays(max(1, (int) config('backup.keep_days')))->getTimestamp();
        $deleted = 0;

        foreach (File::glob($directory.'/'.self::PREFIX.'*'.self::SUFFIX.'*') as $file) {
            $isBackup = str_ends_with($file, self::SUFFIX) || str_ends_with($file, self::SUFFIX.'.part');

            if ($isBackup && $file !== $keep && filemtime($file) < $cutoff && File::delete($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    private function size(int|false $bytes): string
    {
        $bytes = (int) $bytes;

        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' MB' : round($bytes / 1024, 1).' KB';
    }
}
