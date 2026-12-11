<?php

use App\Mail\FailureAlert;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

// The real round trip (mariadb-dump into a file, restore into another database) is checked by hand
// and on the server with db:restore-test; here fake tools keep the tests independent of the client
// version installed on the machine.

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/droppie-backup-test-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($this->dir.'/bin');
    config(['backup.path' => $this->dir.'/backups', 'backup.keep_days' => 14]);
    Mail::fake();
});

afterEach(function () {
    File::deleteDirectory($this->dir);
});

/**
 * A fake dump tool: saves its arguments and the option file it was given, then runs $body.
 */
function fakeDump(string $dir, string $body): string
{
    $script = $dir.'/bin/fake-dump';
    file_put_contents($script, <<<SH
#!/bin/sh
printf '%s\\n' "\$@" > "{$dir}/args"
cat "\${1#--defaults-extra-file=}" > "{$dir}/options"
{$body}
SH);
    chmod($script, 0755);
    config(['backup.dump_binary' => $script]);

    return $script;
}

function backups(string $dir): array
{
    return File::glob($dir.'/backups/*');
}

it('writes a compressed dump readable only by the owner and keeps the password off the command line', function () {
    fakeDump($this->dir, "printf 'CREATE TABLE users (id int);\\n-- Dump completed on 2026-12-11\\n'");
    config(['database.connections.mariadb.password' => 'p@ss "word"']);

    $this->artisan('db:backup')->expectsOutputToContain('Backup written to')->assertSuccessful();

    $files = backups($this->dir);
    expect($files)->toHaveCount(1)
        ->and(basename($files[0]))->toMatch('/^droppie-\d{4}-\d{2}-\d{2}-\d{6}\.sql\.gz$/')
        ->and(gzdecode(file_get_contents($files[0])))->toContain('CREATE TABLE users')
        ->and(fileperms($files[0]) & 0777)->toBe(0600)
        ->and(fileperms($this->dir.'/backups') & 0777)->toBe(0700);

    $args = file_get_contents($this->dir.'/args');
    expect($args)->not->toContain('p@ss')
        ->toContain('--single-transaction')
        ->toContain(config('database.connections.mariadb.database'))
        ->and(file_get_contents($this->dir.'/options'))->toContain('password="p@ss \"word\""');

    // The option file with the password is deleted afterwards.
    $optionsFile = substr(strtok($args, "\n"), strlen('--defaults-extra-file='));
    expect(file_exists($optionsFile))->toBeFalse();
});

it('fails, keeps no partial file and alerts the admin when the dump tool fails', function (string $body, string $error) {
    config(['services.alerts.email' => 'admin@example.com']);
    fakeDump($this->dir, $body);

    $this->artisan('db:backup')->expectsOutputToContain($error)->assertFailed();

    expect(backups($this->dir))->toBe([]);
    Mail::assertSent(FailureAlert::class);
})->with([
    'error exit' => ["echo 'Access denied for user' >&2; exit 2", 'Access denied for user'],
    'dump cut off' => ["printf 'CREATE TABLE users (id int);\\n'", 'did not finish the dump'],
]);

it('fails clearly when no dump tool is installed', function () {
    config(['backup.dump_binary' => $this->dir.'/bin/missing-dump']);

    $this->artisan('db:backup')->assertFailed();
    expect(backups($this->dir))->toBe([]);
});

it('deletes backups older than the retention only after a successful backup', function () {
    File::ensureDirectoryExists($this->dir.'/backups');
    $old = $this->dir.'/backups/droppie-2026-11-01-024700.sql.gz';
    $recent = $this->dir.'/backups/droppie-2026-12-05-024700.sql.gz';
    $stalePart = $this->dir.'/backups/droppie-2026-11-02-024700.sql.gz.part';
    $other = $this->dir.'/backups/keep-me.txt';

    foreach ([$old, $recent, $stalePart, $other] as $file) {
        file_put_contents($file, 'x');
    }

    touch($old, now()->subDays(15)->getTimestamp());
    touch($stalePart, now()->subDays(15)->getTimestamp());
    touch($other, now()->subDays(30)->getTimestamp());
    touch($recent, now()->subDays(6)->getTimestamp());

    fakeDump($this->dir, 'exit 1');
    $this->artisan('db:backup')->assertFailed();
    expect(file_exists($old))->toBeTrue();

    fakeDump($this->dir, "printf -- '-- Dump completed\\n'");
    $this->artisan('db:backup')->expectsOutputToContain('Deleted 2 backup(s)')->assertSuccessful();

    expect(file_exists($old))->toBeFalse()
        ->and(file_exists($stalePart))->toBeFalse()
        ->and(file_exists($recent))->toBeTrue()
        ->and(file_exists($other))->toBeTrue()
        ->and(backups($this->dir))->toHaveCount(3);
});

it('runs the backup every night with a sentry check-in', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'db:backup'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('47 2 * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('never restores into the live database', function () {
    fakeDump($this->dir, "printf -- '-- Dump completed\\n'");
    $this->artisan('db:backup')->assertSuccessful();

    $this->artisan('db:restore-test')
        ->expectsOutputToContain('Pass --database=')
        ->assertFailed();

    $this->artisan('db:restore-test', ['--database' => config('database.connections.mariadb.database')])
        ->expectsOutputToContain('That is the live database')
        ->assertFailed();
});

it('says when there is no backup to restore', function () {
    $this->artisan('db:restore-test', ['--database' => 'droppie_restore'])
        ->expectsOutputToContain('There is no backup yet')
        ->assertFailed();

    $this->artisan('db:restore-test', ['file' => $this->dir.'/nope.sql.gz', '--database' => 'droppie_restore'])
        ->expectsOutputToContain('Cannot read')
        ->assertFailed();
});
