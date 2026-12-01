<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Pdo\Sqlite;
use WeakMap;

/**
 * What every search box means by "contains": capitals and accents never matter (Munoz finds
 * Muñoz, and the other way round), and % _ and \ are ordinary characters, not wildcards.
 *
 * The database compares plain letters, so each column is folded in the query itself: PostgreSQL
 * has translate(), and SQLite gets a small function of ours. Capitals are listed too because SQLite's
 * own lower() knows only a to z.
 */
class Search
{
    /** Letters in Filipino and Spanish names, and the curly apostrophes phones type. */
    private const LETTERS = [
        'ñ' => 'n', 'Ñ' => 'n', 'ç' => 'c', 'Ç' => 'c',
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'Á' => 'a', 'À' => 'a', 'Â' => 'a', 'Ä' => 'a', 'Ã' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'Ó' => 'o', 'Ò' => 'o', 'Ô' => 'o', 'Ö' => 'o', 'Õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u',
        '‘' => "''", '’' => "''",
    ];

    /** Accents stored apart from their letter: tilde, acute, grave, circumflex, diaeresis, cedilla. */
    private const MARKS = ["\u{0303}", "\u{0301}", "\u{0300}", "\u{0302}", "\u{0308}", "\u{0327}"];

    /**
     * Rows where any of the columns contains the text.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @param  list<literal-string>  $columns  fixed names, never anything typed
     */
    public static function contains(Builder $query, array $columns, string $text): void
    {
        $pattern = '%'.strtr(self::fold($text), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        $query->whereRaw(self::folded($columns)." like ? escape '!'", [$pattern]);
    }

    /** The same comparison on text already loaded. */
    public static function has(string $text, string $part): bool
    {
        return str_contains(self::fold($text), self::fold($part));
    }

    private static function fold(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }

    /**
     * The columns as one folded text, so a row is folded once. The bar keeps a match inside one column.
     *
     * @param  list<literal-string>  $columns
     * @return literal-string
     */
    private static function folded(array $columns): string
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            $together = "''";

            foreach ($columns as $column) {
                $together .= " || coalesce({$column}, '') || '|'";
            }

            // Letters of the first list with no partner in the second (the marks) are removed.
            return "translate(lower({$together}), '".implode('', array_keys(self::LETTERS)).implode('', self::MARKS)."', '".implode('', self::LETTERS)."')";
        }

        self::teachSqlite();

        return 'search_fold('.implode(', ', $columns).')';
    }

    /**
     * SQLite has no translate(), and one replace() per letter made a query of thousands of characters
     * (Laravel's debug page then needs the mbstring extension just to shorten it), so each SQLite
     * connection is given a small function once.
     */
    private static function teachSqlite(): void
    {
        /** @var WeakMap<PDO, true>|null $taught */
        static $taught = null;
        $taught ??= new WeakMap;
        $pdo = DB::connection()->getPdo();

        if ($pdo instanceof Sqlite && ! isset($taught[$pdo])) {
            $letters = [...str_replace("''", "'", self::LETTERS), ...array_fill_keys(self::MARKS, '')];
            $pdo->createFunction('search_fold', fn (string|int|float|null ...$texts): string => strtolower(strtr(implode('|', $texts), $letters)), -1, Sqlite::DETERMINISTIC);
            $taught[$pdo] = true;
        }
    }
}
