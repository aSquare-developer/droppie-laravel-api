<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Runs the MariaDB command line tools for a database connection. The credentials go into a
 * temporary option file readable only by us, never into the command line, where any user on the
 * shared host could read them in the process list.
 */
class MysqlClient
{
    /**
     * @param  array<string, mixed>  $connection  a config('database.connections.*') entry
     */
    public static function optionsFile(array $connection, ?string $username = null, ?string $password = null): string
    {
        $file = tempnam(sys_get_temp_dir(), 'droppie-db-');

        if ($file === false) {
            throw new RuntimeException('Could not create a temporary file for the database credentials.');
        }

        chmod($file, 0600);

        $lines = ['[client]', 'user='.self::quote((string) ($username ?? $connection['username'] ?? ''))];
        $password ??= (string) ($connection['password'] ?? '');

        if ($password !== '') {
            $lines[] = 'password='.self::quote($password);
        }

        if (filled($connection['unix_socket'] ?? null)) {
            $lines[] = 'socket='.self::quote((string) $connection['unix_socket']);
        } else {
            $lines[] = 'host='.self::quote((string) ($connection['host'] ?? '127.0.0.1'));
            $lines[] = 'port='.(int) ($connection['port'] ?? 3306);
        }

        file_put_contents($file, implode("\n", $lines)."\n");

        return $file;
    }

    /**
     * @param  list<string>  $candidates
     */
    public static function binary(?string $configured, array $candidates): string
    {
        if (filled($configured)) {
            return $configured;
        }

        $finder = new ExecutableFinder;

        foreach ($candidates as $candidate) {
            if (($path = $finder->find($candidate)) !== null) {
                return $path;
            }
        }

        throw new RuntimeException('None of '.implode(', ', $candidates).' was found. Set the path in the .env file.');
    }

    /**
     * @return array<string, mixed>
     */
    public static function connection(?string $name = null): array
    {
        $name ??= (string) config('database.default');
        $connection = config("database.connections.{$name}");

        if (! is_array($connection) || ! in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException("The [{$name}] connection is not a MariaDB or MySQL database.");
        }

        return $connection;
    }

    private static function quote(string $value): string
    {
        return '"'.addcslashes($value, "\\\"\n").'"';
    }
}
