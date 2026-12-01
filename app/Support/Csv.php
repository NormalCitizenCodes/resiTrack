<?php

namespace App\Support;

class Csv
{
    /**
     * A cell a spreadsheet can only read as text. Excel runs anything that starts like a formula,
     * and people type their own names, addresses and comments.
     */
    public static function text(mixed $value): string
    {
        $text = is_scalar($value) ? (string) $value : '';

        return preg_match('/^\s*[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }
}
