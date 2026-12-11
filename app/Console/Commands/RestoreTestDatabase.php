<?php

namespace App\Console\Commands;

use App\Support\MysqlClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Proves a backup can be restored: loads it into a separate, empty database and compares every
 * table with the live one. It never writes to the live database.
 */
class RestoreTestDatabase extends Command
{
    private const CONNECTION = 'backup_restore_test';

    protected $signature = 'db:restore-test
        {file? : Backup file; the newest backup when left out}
        {--database= : An empty database to restore into (never the live one)}
        {--username= : User for that database, when it is not the app\'s database user (the password is asked)}
        {--fresh : Drop every table in that database first}';

    protected $description = 'Restore a backup into a separate database and compare it with the live database';

    public function handle(): int
    {
        $optionsFile = null;

        try {
            $file = $this->backupFile();
            $live = MysqlClient::connection();
            $target = (string) $this->option('database');

            if ($target === '') {
                throw new RuntimeException('Pass --database=<name of an empty database>.');
            }

            if ($target === $live['database']) {
                throw new RuntimeException('That is the live database. Restore into a separate one.');
            }

            $username = $this->option('username') ?: null;
            $password = $username === null ? null : (string) $this->secret("Password for {$username}");

            config(['database.connections.'.self::CONNECTION => array_merge($live, array_filter([
                'database' => $target,
                'username' => $username,
                'password' => $password,
            ], fn ($value) => $value !== null))]);

            $this->prepareTarget();

            $this->components->task('Restoring '.basename($file)." into {$target}", function () use ($file, $live, $username, $password, &$optionsFile, $target): void {
                $optionsFile = MysqlClient::optionsFile($live, $username, $password);
                $this->load($file, $optionsFile, $target);
            });

            return $this->compare() ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $exception) {
            $this->components->error('Restore test failed: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            if ($optionsFile !== null) {
                File::delete($optionsFile);
            }

            DB::purge(self::CONNECTION);
        }
    }

    private function backupFile(): string
    {
        $file = $this->argument('file');

        if ($file === null) {
            $backups = File::glob(config('backup.path').'/'.BackupDatabase::PREFIX.'*'.BackupDatabase::SUFFIX);
            $file = end($backups) ?: throw new RuntimeException('There is no backup yet. Run php artisan db:backup.');
        }

        if (! is_file($file) || ! is_readable($file)) {
            throw new RuntimeException("Cannot read {$file}.");
        }

        return $file;
    }

    private function prepareTarget(): void
    {
        $schema = Schema::connection(self::CONNECTION);

        if ($schema->getTableListing((string) $this->option('database'), schemaQualified: false) === []) {
            return;
        }

        if (! $this->option('fresh')) {
            throw new RuntimeException('The database '.$this->option('database').' is not empty. Use --fresh to drop its tables first.');
        }

        $schema->dropAllTables();
    }

    private function load(string $file, string $optionsFile, string $target): void
    {
        $input = fopen('compress.zlib://'.$file, 'rb');

        if ($input === false) {
            throw new RuntimeException("Cannot read {$file}.");
        }

        $process = new Process([
            MysqlClient::binary(config('backup.client_binary'), ['mariadb', 'mysql']),
            '--defaults-extra-file='.$optionsFile,
            '--default-character-set=utf8mb4',
            $target,
        ]);
        $process->setInput($input);
        $process->setTimeout(max(60, (int) config('backup.timeout_seconds')));

        try {
            $process->run();
        } finally {
            fclose($input);
        }

        if (! $process->isSuccessful()) {
            throw new RuntimeException(trim($process->getErrorOutput()) ?: 'The database client exited with code '.$process->getExitCode().'.');
        }
    }

    /**
     * Rows added after the backup was made show up as a difference; a missing table is an error.
     */
    private function compare(): bool
    {
        // Without a schema Laravel lists the tables of every database the user can see.
        $live = Schema::getTableListing((string) DB::getDatabaseName(), schemaQualified: false);
        $restored = Schema::connection(self::CONNECTION)->getTableListing((string) $this->option('database'), schemaQualified: false);
        $rows = [];
        $missing = [];

        foreach ($live as $table) {
            $liveCount = DB::table($table)->count();

            if (! in_array($table, $restored, true)) {
                $missing[] = $table;
                $rows[] = [$table, $liveCount, 'missing'];

                continue;
            }

            $rows[] = [$table, $liveCount, DB::connection(self::CONNECTION)->table($table)->count()];
        }

        $this->table(['Table', 'Live now', 'Restored'], $rows);

        if ($missing !== []) {
            $this->components->error('Missing after restore: '.implode(', ', $missing).'.');

            return false;
        }

        $this->components->info(count($restored).' tables restored. Differences in row counts are changes made after the backup.');

        return true;
    }
}
