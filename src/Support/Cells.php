<?php

namespace Iquesters\Report\Support;

use Iquesters\Foundation\Reporting\Format;
use Iquesters\Foundation\Support\LocalTime;

/** A value of a report as people read it on the page, and as a spreadsheet takes it. */
final class Cells
{
    /** @param array<string, mixed> $column */
    public static function text(mixed $value, array $column, string $currency): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($column['type'] ?? 'text') {
            'money', 'number' => Format::value($value, $column['type'], $currency),
            'date' => LocalTime::date($value, 'date'),
            'datetime' => LocalTime::format($value, LocalTime::style('datetime')),
            'status' => self::option($value, $column)[0],
            default => (string) $value,
        };
    }

    /**
     * @param  array<string, mixed>  $column
     * @return array{0: string, 1: string} the label and its tone
     */
    public static function option(mixed $value, array $column): array
    {
        $option = $column['options'][(string) $value] ?? null;

        return is_array($option) ? [$option[0], $option[1] ?? 'plain'] : [$option ?? (string) $value, 'plain'];
    }

    /** For a CSV: plain numbers, and times a spreadsheet understands (in the viewer's zone). */
    public static function csv(mixed $value, array $column): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($column['type'] ?? 'text') {
            'money' => number_format((float) $value, 2, '.', ''),
            'number' => (string) round((float) $value, 2),
            'date' => substr((string) $value, 0, 10),
            'datetime' => LocalTime::format($value, 'Y-m-d H:i'),
            'status' => self::safe(self::option($value, $column)[0]),
            default => self::safe((string) $value),
        };
    }

    /** Text people typed must not run as a formula when the file is opened (a mobile with its + is fine). */
    public static function safe(string $text): string
    {
        return preg_match('/^\s*[=+\-@\t\r]/', $text) && ! preg_match('/^\+[\d\s()-]+$/', $text) ? "'".$text : $text;
    }
}
