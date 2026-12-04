<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * A full SQL dump of the database, written in PHP so it works on shared
 * hosting with no mysqldump: every table's structure and rows, gzipped,
 * kept in storage/app/backups. Restore by importing the .sql.gz file
 * (phpMyAdmin → Import, or `gunzip < file | mysql dbname`).
 */
class DatabaseBackup
{
    /** Rows per INSERT statement. */
    protected const CHUNK = 300;

    public static function folder()
    {
        $folder = storage_path('app/backups');
        File::ensureDirectoryExists($folder);

        return $folder;
    }

    /** backup-2026-11-01-221500.sql.gz and the like, newest first. */
    public static function all()
    {
        return collect(File::files(static::folder()))
            ->filter(fn ($file) => static::valid($file->getFilename()))
            ->map(fn ($file) => [
                'name' => $file->getFilename(),
                'size' => $file->getSize(),
                'time' => \Carbon\Carbon::createFromTimestamp($file->getMTime()),
            ])
            ->sortByDesc('time')->values();
    }

    public static function valid($name)
    {
        return (bool) preg_match('/^backup-\d{4}-\d{2}-\d{2}-\d{6}\.sql\.gz$/', $name);
    }

    public static function path($name)
    {
        abort_unless(static::valid($name) && is_file(static::folder().'/'.$name), 404);

        return static::folder().'/'.$name;
    }

    /** Writes a new backup and returns its file name. */
    public static function create()
    {
        @set_time_limit(0);

        $name = 'backup-'.now()->format('Y-m-d-His').'.sql.gz';
        $path = static::folder().'/'.$name;
        $pdo = DB::connection()->getPdo();
        $driver = DB::connection()->getDriverName();
        $out = gzopen($path, 'wb6');

        try {
            $write = fn ($text) => gzwrite($out, $text);
            $write('-- '.config('app.name').' database backup, '.now()->toDateTimeString()."\n");
            $write('-- driver: '.$driver."\n\n");
            if ($driver === 'mysql' || $driver === 'mariadb') {
                $write("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
            }

            foreach (static::tables($driver) as $table) {
                $quoted = static::quoteName($driver, $table);
                $write("-- ----- {$table}\nDROP TABLE IF EXISTS {$quoted};\n".static::createStatement($driver, $table).";\n\n");

                $rows = [];
                $columns = null;
                foreach (DB::table($table)->cursor() as $row) {
                    $row = (array) $row;
                    $columns ??= implode(', ', array_map(fn ($c) => static::quoteName($driver, $c), array_keys($row)));
                    $rows[] = '('.implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? $v : $pdo->quote((string) $v)), $row)).')';
                    if (count($rows) >= self::CHUNK) {
                        $write("INSERT INTO {$quoted} ({$columns}) VALUES\n".implode(",\n", $rows).";\n");
                        $rows = [];
                    }
                }
                if ($rows) {
                    $write("INSERT INTO {$quoted} ({$columns}) VALUES\n".implode(",\n", $rows).";\n");
                }
                $write("\n");
            }

            if ($driver === 'mysql' || $driver === 'mariadb') {
                $write("SET FOREIGN_KEY_CHECKS=1;\n");
            }
        } catch (\Throwable $e) {
            gzclose($out);
            @unlink($path);
            throw $e;
        }

        gzclose($out);

        return $name;
    }

    protected static function tables($driver)
    {
        if ($driver === 'sqlite') {
            return collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"))
                ->pluck('name')->all();
        }

        return collect(DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))
            ->map(fn ($row) => array_values((array) $row)[0])->all();
    }

    protected static function createStatement($driver, $table)
    {
        if ($driver === 'sqlite') {
            return DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table])->sql;
        }

        return array_values((array) DB::selectOne('SHOW CREATE TABLE `'.str_replace('`', '``', $table).'`'))[1];
    }

    protected static function quoteName($driver, $name)
    {
        return $driver === 'sqlite' ? '"'.str_replace('"', '""', $name).'"' : '`'.str_replace('`', '``', $name).'`';
    }
}
