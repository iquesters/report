<?php

namespace Iquesters\Report\Support;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Iquesters\Foundation\Reporting\Report;

/** The reports the installed modules offer (tag Report::TAG), by key. */
class Reports
{
    /** @var Collection<string, Report>|null */
    private ?Collection $all = null;

    /** @param Closure(): iterable<Report> $source */
    public function __construct(private readonly Closure $source) {}

    /** @return Collection<string, Report> */
    public function all(): Collection
    {
        return $this->all ??= collect(($this->source)())
            ->filter(fn ($report) => $report instanceof Report)
            ->keyBy(fn (Report $report) => $report->key());
    }

    /** @return Collection<string, Report> */
    public function for(?Authenticatable $user): Collection
    {
        return $this->all()->filter(fn (Report $report) => $report->visibleTo($user));
    }

    public function find(string $key, ?Authenticatable $user): ?Report
    {
        return $this->for($user)->get($key);
    }
}
