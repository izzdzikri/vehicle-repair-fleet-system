<?php

namespace App\Support;

class CsvSanitizer
{
    /**
     * Neutralise spreadsheet formula injection on string cells in a CSV row
     * while keeping numeric values (including negative numbers) numeric.
     *
     * @param  array<int|string, mixed>  $row
     * @return array<int|string, mixed>
     */
    public static function sanitizeRow(array $row): array
    {
        return array_map([self::class, 'sanitizeCell'], $row);
    }

    public static function sanitizeCell(mixed $value): mixed
    {
        if ($value === null || is_int($value) || is_float($value) || is_bool($value)) {
            return $value;
        }

        $str = (string) $value;
        if ($str === '' || is_numeric($str)) {
            return $value;
        }

        $trimmed = ltrim($str);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
            return "'".$str;
        }

        return $str;
    }
}
