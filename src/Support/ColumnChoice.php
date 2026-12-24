<?php

namespace Iquesters\Report\Support;

use Iquesters\Foundation\Reporting\Report;
use Iquesters\Report\Models\ReportPreference;

/** The columns a person sees in a report, in their order: what they chose, or the report's own. */
final class ColumnChoice
{
    /**
     * @param  array<string, array<string, mixed>>  $columns
     * @return array<int, string>
     */
    public static function for(Report $report, array $columns, int $userId): array
    {
        $saved = ReportPreference::query()->where('user_id', $userId)->where('report', $report->key())->first()?->columns;

        // A column the report no longer has is dropped.
        return self::known((array) $saved, $columns) ?: self::defaults($columns);
    }

    /**
     * Keeps the choice; the report's own columns in their order (or none) go back to the default.
     *
     * @param  array<string, array<string, mixed>>  $columns
     * @param  array<int, mixed>  $chosen
     * @return array<int, string> the columns shown from now on
     */
    public static function save(Report $report, array $columns, int $userId, array $chosen): array
    {
        $chosen = self::known($chosen, $columns);
        $where = ['user_id' => $userId, 'report' => $report->key()];
        if ($chosen === [] || $chosen === self::defaults($columns)) {
            ReportPreference::query()->where($where)->delete();

            return self::defaults($columns);
        }
        ReportPreference::query()->updateOrCreate($where, ['columns' => $chosen]);

        return $chosen;
    }

    /**
     * @param  array<string, array<string, mixed>>  $columns
     * @return array<int, string>
     */
    public static function defaults(array $columns): array
    {
        return array_keys(array_filter($columns, fn (array $column) => $column['default'] ?? true));
    }

    /**
     * @param  array<int, mixed>  $keys
     * @param  array<string, array<string, mixed>>  $columns
     * @return array<int, string>
     */
    private static function known(array $keys, array $columns): array
    {
        return array_values(array_unique(array_filter($keys, fn ($key) => is_string($key) && isset($columns[$key]))));
    }
}
