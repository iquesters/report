<?php

namespace Iquesters\Report\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Iquesters\Foundation\Reporting\Report;
use Iquesters\Foundation\Reporting\ReportScope;

/**
 * One report with what was asked of it: the rows of a page, the totals, the charts' numbers
 * and every row for a download. The only SQL text used is the report's own; what the person
 * typed or chose is always a bound value.
 */
final class ReportRun
{
    public const PER_PAGE = 25;

    /** A donut has at most this many parts; the smaller ones become "Other". */
    private const PARTS = 6;

    /** A bar chart shows this many, the biggest first. */
    private const BARS = 6;

    /** @var array<string, mixed>|null */
    private ?array $summary = null;

    /**
     * @param  array<string, array<string, mixed>>  $columns
     * @param  array<string, array<string, mixed>>  $filters
     */
    public function __construct(
        private readonly Report $report,
        private readonly ReportScope $scope,
        private readonly ReportInput $input,
        private readonly array $columns,
        private readonly array $filters,
    ) {}

    public function count(): int
    {
        return (int) $this->summary()['report_rows'];
    }

    public function pages(): int
    {
        return max(1, (int) ceil($this->count() / self::PER_PAGE));
    }

    public function page(): int
    {
        return min($this->input->page, $this->pages());
    }

    /** @return array<string, array{label: string, type: string, value: float}> */
    public function totals(): array
    {
        return collect($this->report->totals())
            ->reject(fn (array $total) => $total['hidden'] ?? false)
            ->map(fn (array $total, string $key) => ['label' => $total['label'], 'type' => $total['type'] ?? 'number', 'value' => (float) $this->summary()['total_'.$key]])
            ->all();
    }

    /** @return Collection<int, object> */
    public function rows(): Collection
    {
        return $this->ordered($this->selected(array_keys($this->columns)))
            ->offset(($this->page() - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE)
            ->get();
    }

    /**
     * Every filtered row, for a download.
     *
     * @param  array<int, string>  $keys
     * @return LazyCollection<int, object>
     */
    public function everyRow(array $keys): LazyCollection
    {
        return $this->ordered($this->selected($keys))->cursor();
    }

    /**
     * The charts with their numbers. A chart without any is left out.
     *
     * @return array<int, array<string, mixed>>
     */
    public function charts(): array
    {
        if ($this->count() === 0) {
            return [];
        }
        $totals = $this->report->totals();

        return collect($this->report->charts())->map(function (array $chart) use ($totals) {
            $total = $totals[$chart['total']] ?? null;
            if (! $total) {
                return null;
            }
            $points = $chart['type'] === 'line' ? $this->overTime($total['sql']) : $this->grouped($chart, $total['sql']);
            $chart += ['value_type' => $total['type'] ?? 'number', 'value_label' => $total['label'], 'points' => $points];

            return collect($points)->contains(fn (array $point) => $point['value'] != 0) ? $chart : null;
        })->filter()->values()->all();
    }

    /** @return array<string, mixed> */
    private function summary(): array
    {
        if ($this->summary === null) {
            $query = $this->filtered()->selectRaw('COUNT(*) as report_rows');
            foreach ($this->report->totals() as $key => $total) {
                $query->selectRaw("{$total['sql']} as total_{$key}");
            }
            $this->summary = (array) $query->first();
        }

        return $this->summary;
    }

    private function filtered(): Builder
    {
        $query = $this->report->query($this->scope);
        $date = $this->report->dateColumn();
        if ($start = $this->input->start()) {
            $query->whereRaw("{$date} >= ?", [$start->format('Y-m-d H:i:s')]);
        }
        if ($end = $this->input->end()) {
            $query->whereRaw("{$date} < ?", [$end->format('Y-m-d H:i:s')]);
        }
        foreach ($this->input->filters as $key => $value) {
            $query->whereRaw("{$this->filters[$key]['sql']} = ?", [$value]);
        }
        $searchable = array_filter($this->columns, fn (array $column) => $column['search'] ?? false);
        if ($this->input->search !== '' && $searchable !== []) {
            $like = '%'.addcslashes($this->input->search, '%_\\').'%';
            $query->where(function ($q) use ($searchable, $like) {
                foreach ($searchable as $column) {
                    $q->orWhereRaw("{$column['sql']} LIKE ?", [$like]);
                }
            });
        }

        return $query;
    }

    /** @param array<int, string> $keys */
    private function selected(array $keys): Builder
    {
        $query = $this->filtered();
        foreach ($keys as $key) {
            $query->selectRaw("{$this->columns[$key]['sql']} as col_{$key}");
        }
        if ($id = $this->report->rowId()) {
            $query->selectRaw("{$id} as report_row_id");
        }

        return $query;
    }

    private function ordered(Builder $query): Builder
    {
        if ($this->input->sort !== null) {
            $column = $this->columns[$this->input->sort];
            $query->orderByRaw(($column['sort'] ?? $column['sql']).' '.$this->input->direction);
        }
        $query->orderByRaw($this->report->dateColumn().' desc');

        // The same order on every page, also for rows made in the same second.
        return ($id = $this->report->rowId()) ? $query->orderByRaw($id.' desc') : $query;
    }

    /**
     * The total in each day, week, month or year of the dates chosen, in the viewer's time
     * zone (the boundaries are made here, so a zone with daylight saving is right too).
     *
     * @return array<int, array{label: string, value: float}>
     */
    private function overTime(string $sql): array
    {
        $zone = $this->scope->timezone;
        $date = $this->report->dateColumn();
        $edges = $this->filtered()->selectRaw("MIN({$date}) as first_one, MAX({$date}) as last_one")->first();
        $first = $this->input->from ?? CarbonImmutable::parse($edges->first_one, 'UTC')->setTimezone($zone)->startOfDay();
        $last = $this->input->to ?? CarbonImmutable::parse($edges->last_one, 'UTC')->setTimezone($zone)->startOfDay();
        $days = (int) $first->diffInDays($last) + 1;

        [$start, $step, $label] = match (true) {
            $days <= 45 => [$first, fn (CarbonImmutable $d) => $d->addDay(), 'j M'],
            $days <= 182 => [$first->startOfWeek(), fn (CarbonImmutable $d) => $d->addWeek(), 'j M'],
            $days <= 1100 => [$first->startOfMonth(), fn (CarbonImmutable $d) => $d->addMonthNoOverflow(), 'M Y'],
            default => [$first->startOfYear(), fn (CarbonImmutable $d) => $d->addYear(), 'Y'],
        };

        $labels = [];
        $case = '';
        $bindings = [];
        for ($at = $start, $i = 0; $at->lte($last) && $i < 100; $at = $step($at), $i++) {
            $labels[$i] = $at->format($label);
            $case .= " WHEN {$date} < ? THEN {$i}";
            $bindings[] = $step($at)->utc()->format('Y-m-d H:i:s');
        }

        $values = $this->filtered()
            ->selectRaw("CASE{$case} END as report_bucket", $bindings)
            ->selectRaw("{$sql} as report_value")
            ->groupBy('report_bucket')
            ->pluck('report_value', 'report_bucket');

        return collect($labels)->map(fn (string $text, int $i) => ['label' => $text, 'value' => (float) ($values[$i] ?? 0)])->values()->all();
    }

    /**
     * The total of each value of the chart's `by`. Bars: the biggest. A donut: in the order of
     * its options, each always with the same colour (`slot`), the smallest together as "Other".
     *
     * @param  array<string, mixed>  $chart
     * @return array<int, array{label: string, value: float, slot: int}>
     */
    private function grouped(array $chart, string $sql): array
    {
        $options = $chart['options'] ?? null;
        $values = $this->filtered()
            ->selectRaw("{$chart['by']} as report_label")
            ->selectRaw("{$sql} as report_value")
            ->groupBy('report_label')
            ->orderByDesc('report_value')
            ->limit($chart['type'] === 'bar' ? self::BARS : 100)
            ->get()
            ->filter(fn ($row) => (float) $row->report_value > 0);

        $order = array_flip(array_map('strval', array_keys($options ?? [])));
        $points = $values->values()->map(function ($row, int $i) use ($options, $order) {
            $value = (string) $row->report_label;
            $label = $options[$value] ?? $value;

            return [
                'label' => (is_array($label) ? $label[0] : $label) ?: 'Not given',
                'value' => (float) $row->report_value,
                'slot' => $order[$value] ?? count($order) + $i,
            ];
        });
        if ($chart['type'] === 'bar') {
            return $points->all();
        }
        if ($points->count() > self::PARTS) {
            $other = $points->slice(self::PARTS - 1);
            $points = $points->take(self::PARTS - 1)->values()
                ->map(fn (array $point, int $i) => ['slot' => $i] + $point)
                ->push(['label' => 'Other', 'value' => $other->sum('value'), 'slot' => self::PARTS - 1]);
        }

        return $points->sortBy('slot')->values()->all();
    }
}
