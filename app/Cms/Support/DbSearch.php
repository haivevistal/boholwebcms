<?php

/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

namespace App\Cms\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use PDO;

/**
 * Text search that works the same on every database (2.20.0): upper and lower case are ignored for all letters
 * (É and é, not only A–Z) and % or _ typed by someone are plain characters, not wildcards.
 *
 *   $query->whereSearch(['title', 'content'], $term);        // any column contains the term
 *   $query->orWhereSearch('email', $term);
 *
 * MySQL / MariaDB: LIKE with the table's _ci collation (also ignores accents).
 * PostgreSQL: ILIKE. SQLite: a lower-case function that knows every alphabet. SQL Server: LIKE (case-insensitive
 * collation), with [ escaped too.
 */
final class DbSearch
{
    /** @var array<int, true> SQLite connections that have cms_lower() */
    private static array $sqlite = [];

    public static function register(): void
    {
        Builder::macro('whereSearch', function (array|string $columns, ?string $term, string $boolean = 'and') {
            /** @var Builder $this */
            return DbSearch::apply($this, (array) $columns, (string) $term, $boolean);
        });
        Builder::macro('orWhereSearch', function (array|string $columns, ?string $term) {
            /** @var Builder $this */
            return DbSearch::apply($this, (array) $columns, (string) $term, 'or');
        });
    }

    /** "%term%" with \, % and _ (and [ on SQL Server) escaped with a backslash. */
    public static function pattern(string $term, string $driver = 'mysql'): string
    {
        return '%'.addcslashes($term, $driver === 'sqlsrv' ? '\\%_[' : '\\%_').'%';
    }

    public static function apply(Builder $query, array $columns, string $term, string $boolean = 'and'): Builder
    {
        $term = trim($term);
        $columns = array_values(array_filter($columns));
        if ($term === '' || ! $columns) {
            return $query;
        }
        $conn = $query->getConnection();
        $driver = $conn->getDriverName();
        $pattern = self::pattern($term, $driver);
        if ($driver === 'sqlite') {
            self::sqliteLower($conn);
        }
        $grammar = $query->getGrammar();

        return $query->where(function (Builder $w) use ($columns, $driver, $pattern, $grammar) {
            foreach ($columns as $column) {
                $col = $grammar->wrap($column);
                match ($driver) {
                    'pgsql' => $w->orWhereRaw("CAST({$col} AS TEXT) ILIKE ?", [$pattern]),
                    'sqlite' => $w->orWhereRaw("cms_lower({$col}) LIKE cms_lower(?) ESCAPE '\\'", [$pattern]),
                    'sqlsrv' => $w->orWhereRaw("{$col} LIKE ? ESCAPE '\\'", [$pattern]),
                    // MySQL and MariaDB escape with \ by default.
                    default => $w->orWhereRaw("{$col} LIKE ?", [$pattern]),
                };
            }
        }, null, null, $boolean);
    }

    /** SQLite's own lower() only knows A–Z. */
    private static function sqliteLower(Connection $conn): void
    {
        $pdo = $conn->getPdo();
        $id = spl_object_id($pdo);
        if (isset(self::$sqlite[$id])) {
            return;
        }
        $fn = static fn ($v) => $v === null ? null : mb_strtolower((string) $v, 'UTF-8');
        if (class_exists(\Pdo\Sqlite::class) && $pdo instanceof \Pdo\Sqlite) {
            $pdo->createFunction('cms_lower', $fn, 1, PDO::SQLITE_DETERMINISTIC);
        } else {
            $pdo->sqliteCreateFunction('cms_lower', $fn, 1, defined('PDO::SQLITE_DETERMINISTIC') ? PDO::SQLITE_DETERMINISTIC : 0);
        }
        self::$sqlite[$id] = true;
    }
}
