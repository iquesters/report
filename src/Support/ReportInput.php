<?php

namespace Iquesters\Report\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * What the person asked for, read from the address: the dates, filters, search, order and
 * page. Anything unknown is ignored (a filter value must be one the report offers), so the
 * address can be shared and can't reach other data.
 */
final class ReportInput
{
    public const RANGES = [
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'last_30' => 'Last 30 days',
        'last_12' => 'Last 12 months',
        'this_year' => 'This year',
        'last_year' => 'Last year',
        'all' => 'All time',
    ];

    public const DEFAULT_RANGE = 'last_12';

    /** Dates typed by the person instead of one of RANGES. */
    public const CUSTOM = 'custom';

    /**
     * @param  array<string, string>  $filters
     */
    private function __construct(
        public readonly string $range,
        public readonly ?CarbonImmutable $from,
        public readonly ?CarbonImmutable $to,
        public readonly array $filters,
        public readonly string $search,
        public readonly ?string $sort,
        public readonly string $direction,
        public readonly int $page,
    ) {}

    /**
     * @param  array<string, array<string, mixed>>  $columns
     * @param  array<string, array<string, mixed>>  $filters
     */
    public static function read(Request $request, array $columns, array $filters, string $timezone): self
    {
        $text = fn (string $key): string => is_string($value = $request->query($key)) ? trim($value) : '';

        $from = self::day($text('from'), $timezone);
        $to = self::day($text('to'), $timezone);
        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $range = $text('range');
        if ($from || $to) {
            $range = self::CUSTOM;
        } else {
            $range = isset(self::RANGES[$range]) ? $range : self::DEFAULT_RANGE;
            [$from, $to] = self::dates($range, $timezone);
        }

        $asked = $request->query('f');
        $chosen = [];
        foreach ($filters as $key => $filter) {
            $value = is_array($asked) ? ($asked[$key] ?? null) : null;
            if (is_string($value) && $value !== '' && array_key_exists($value, $filter['options'])) {
                $chosen[$key] = $value;
            }
        }

        $sort = $text('sort');

        return new self(
            $range,
            $from,
            $to,
            $chosen,
            mb_substr($text('q'), 0, 100),
            isset($columns[$sort]) && ($columns[$sort]['sortable'] ?? true) ? $sort : null,
            $text('dir') === 'asc' ? 'asc' : 'desc',
            max(1, min(100000, (int) $text('page'))),
        );
    }

    /** The first moment (UTC) of the dates, or null: from the start. */
    public function start(): ?CarbonImmutable
    {
        return $this->from?->startOfDay()->utc();
    }

    /** The moment (UTC) after the last day, or null: no end. */
    public function end(): ?CarbonImmutable
    {
        return $this->to?->addDay()->startOfDay()->utc();
    }

    /** Anything chosen besides the default dates: "Clear filters" is shown. */
    public function isFiltered(): bool
    {
        return $this->range !== self::DEFAULT_RANGE || $this->filters !== [] || $this->search !== '';
    }

    /**
     * The address's query for a link: what is chosen now, with $changes (null removes; `f` is
     * merged). Defaults are left out, and any change but the page goes back to page 1.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public function query(array $changes = []): array
    {
        $now = [
            'range' => in_array($this->range, [self::CUSTOM, self::DEFAULT_RANGE], true) ? null : $this->range,
            'from' => $this->range === self::CUSTOM ? $this->from?->format('Y-m-d') : null,
            'to' => $this->range === self::CUSTOM ? $this->to?->format('Y-m-d') : null,
            'q' => $this->search !== '' ? $this->search : null,
            'sort' => $this->sort,
            'dir' => $this->sort !== null && $this->direction === 'asc' ? 'asc' : null,
            'page' => null,
        ];
        $filters = array_merge($this->filters, $changes['f'] ?? []);
        unset($changes['f']);
        if (array_key_exists('range', $changes)) {
            $now['from'] = $now['to'] = null;
            $changes['range'] = $changes['range'] === self::DEFAULT_RANGE ? null : $changes['range'];
        }

        return array_filter(
            [...$now, ...$changes, 'f' => array_filter($filters, fn ($value) => $value !== null && $value !== '') ?: null],
            fn ($value) => $value !== null,
        );
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable} the first and last day */
    private static function dates(string $range, string $timezone): array
    {
        $today = CarbonImmutable::now($timezone)->startOfDay();

        return match ($range) {
            'this_month' => [$today->startOfMonth(), $today],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->startOfMonth()->subDay()],
            'last_30' => [$today->subDays(29), $today],
            'this_year' => [$today->startOfYear(), $today],
            'last_year' => [$today->subYearNoOverflow()->startOfYear(), $today->startOfYear()->subDay()],
            'all' => [null, null],
            default => [$today->subYearNoOverflow()->addDay(), $today],
        };
    }

    private static function day(string $typed, string $timezone): ?CarbonImmutable
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $typed, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 1970) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $typed, $timezone) ?: null;
    }
}
