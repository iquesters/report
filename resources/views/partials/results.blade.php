{{-- What changes with the filters: quick filters, totals, charts and the table. Sent alone with ?partial=1. --}}
@php
    use Iquesters\Foundation\Reporting\Format;
    use Iquesters\Report\Support\Cells;
    use Iquesters\Report\Support\ReportInput;
    use Iquesters\Report\Support\ReportRun;

    $key = $report->key();
    $link = fn (array $changes) => route('report.show', ['key' => $key] + $input->query($changes));
    $file = fn (array $more) => route('report.download', ['key' => $key] + $input->query() + $more);
    $show = fn ($value, $type) => Format::value($value, $type, $scope->currency);
    $numeric = fn (array $column) => in_array($column['type'] ?? 'text', ['money', 'number'], true);
    $custom = $input->range === ReportInput::CUSTOM;
    $rows = $run->rows();
    $count = $run->count();
    $charts = $run->charts();
    $canOpen = $report->rowId() !== null && $rows->isNotEmpty() && $report->detailUrl((string) $rows->first()->report_row_id) !== null;
@endphp
{{-- What is chosen now, for the form above. --}}
<div data-state hidden
     data-range="{{ $custom ? '' : $input->range }}" data-range-label="{{ $rangeLabel }}"
     data-from="{{ $custom ? $input->from?->format('Y-m-d') : '' }}" data-to="{{ $custom ? $input->to?->format('Y-m-d') : '' }}"
     data-filters="{{ json_encode((object) $input->filters) }}" data-shown="{{ json_encode($shown) }}"
     data-search="{{ $input->search }}" data-sort="{{ $input->sort }}" data-dir="{{ $input->sort ? $input->direction : '' }}"></div>

<div class="rp-bar">
    <div class="rp-quick">
        <span class="rp-quick-label">Quick filters:</span>
        @foreach ($report->quickFilters() as $quick)
            @php
                $on = collect($quick['set'])->every(fn ($value, $name) => ($input->filters[$name] ?? null) === $value);
            @endphp
            <a class="rp-chip" data-report-link href="{{ $link(['f' => $on ? array_map(fn () => null, $quick['set']) : $quick['set']]) }}" @if ($on) aria-current="true" @endif>{{ $quick['label'] }}</a>
        @endforeach
        @foreach (['this_month', 'this_year', 'last_year'] as $range)
            @php
                $on = $input->range === $range;
            @endphp
            <a class="rp-chip" data-report-link href="{{ $link(['range' => $on ? ReportInput::DEFAULT_RANGE : $range]) }}" @if ($on) aria-current="true" @endif>{{ ReportInput::RANGES[$range] }}</a>
        @endforeach
        @if ($input->isFiltered())
            <a class="rp-clear" data-report-link href="{{ route('report.show', $key) }}">Clear filters</a>
        @endif
    </div>
    <div class="rp-tools">
        <div class="dropdown">
            <button type="button" class="rp-tool" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">Columns <i class="fas fa-chevron-down" aria-hidden="true"></i></button>
            <div class="dropdown-menu dropdown-menu-end rp-panel" data-columns>
                <div class="rp-panel-title">Choose the columns and their order</div>
                <ul class="rp-columns">
                    @foreach ([...$shown, ...array_diff(array_keys($columns), $shown)] as $name)
                        <li>
                            <label><input type="checkbox" class="form-check-input" value="{{ $name }}" @checked(in_array($name, $shown, true))> {{ $columns[$name]['label'] }}</label>
                            <button type="button" data-move="-1" aria-label="Move {{ $columns[$name]['label'] }} up"><i class="fas fa-arrow-up" aria-hidden="true"></i></button>
                            <button type="button" data-move="1" aria-label="Move {{ $columns[$name]['label'] }} down"><i class="fas fa-arrow-down" aria-hidden="true"></i></button>
                        </li>
                    @endforeach
                </ul>
                <div class="rp-panel-foot">
                    <button type="button" class="btn btn-link btn-sm px-0" data-columns-reset>Use the default</button>
                    <button type="button" class="btn btn-primary btn-sm" data-columns-save>Save</button>
                </div>
            </div>
        </div>
        <div class="dropdown">
            <button type="button" class="rp-tool" data-bs-toggle="dropdown" aria-expanded="false" @disabled($count === 0)>Select download <i class="fas fa-chevron-down" aria-hidden="true"></i></button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ $file([]) }}">CSV: the columns shown</a></li>
                <li><a class="dropdown-item" href="{{ $file(['columns' => 'all']) }}">CSV: every column</a></li>
                <li><button type="button" class="dropdown-item" data-print>Print or save as PDF</button></li>
            </ul>
        </div>
    </div>
</div>

<div class="rp-totals">
    <div class="rp-totals-title">{{ $input->isFiltered() ? 'Filtered totals' : 'Totals' }}</div>
    <dl>
        @foreach ($run->totals() as $total)
            <div><dt>{{ $total['label'] }}</dt><dd>{{ $show($total['value'], $total['type']) }}</dd></div>
        @endforeach
    </dl>
</div>

@if ($charts)
    <div class="rp-charts">
        @foreach ($charts as $chart)
            @include('report::partials.chart')
        @endforeach
    </div>
@endif

@if ($count === 0)
    <div class="rp-empty">
        <div class="rp-empty-title">Nothing to show</div>
        {{ $input->isFiltered() ? 'Nothing matches these filters. Try other dates or clear the filters.' : 'There is nothing in these dates.' }}
        @if ($input->range !== 'all')
            <div class="mt-2"><a data-report-link href="{{ $link(['range' => 'all']) }}">Look at all time</a></div>
        @endif
    </div>
@else
    <div class="rp-table-wrap">
        <table class="rp-table">
            <thead>
                <tr>
                    @foreach ($shown as $name)
                        @php
                            $column = $columns[$name];
                            $sorted = $input->sort === $name;
                            $arrow = $sorted ? ($input->direction === 'asc' ? 'fa-arrow-up' : 'fa-arrow-down') : 'fa-sort rp-sortable';
                        @endphp
                        <th scope="col" @class(['rp-num' => $numeric($column)]) @if ($sorted) aria-sort="{{ $input->direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                            @if ($column['sortable'] ?? true)
                                <a data-report-link href="{{ $link(['sort' => $name, 'dir' => $sorted && $input->direction === 'desc' ? 'asc' : null]) }}">{{ $column['label'] }}<i class="fas {{ $arrow }}" aria-hidden="true"></i></a>
                            @else
                                {{ $column['label'] }}
                            @endif
                        </th>
                    @endforeach
                    @if ($canOpen)<th class="rp-open"><span class="visually-hidden">Details</span></th>@endif
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr @if ($canOpen) data-detail="{{ $report->detailUrl((string) $row->report_row_id) }}" @endif>
                        @foreach ($shown as $name)
                            @php
                                $column = $columns[$name];
                                $type = $column['type'] ?? 'text';
                                $value = $row->{'col_'.$name};
                                [$label, $tone] = $type === 'status' && $value !== null ? Cells::option($value, $column) : [Cells::text($value, $column, $scope->currency), 'plain'];
                            @endphp
                            <td @class(['rp-num' => $numeric($column), 'rp-nowrap' => in_array($type, ['date', 'datetime'], true)])>@if ($tone === 'plain'){{ $label }}@else<span class="rp-status rp-{{ $tone }}">{{ $label }}</span>@endif</td>
                        @endforeach
                        @if ($canOpen)
                            <td class="rp-open"><button type="button" aria-label="See the details"><i class="fas fa-chevron-right" aria-hidden="true"></i></button></td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @php
        $first = ($run->page() - 1) * ReportRun::PER_PAGE + 1;
    @endphp
    <div class="rp-pages">
        <span>{{ Format::number($first) }}–{{ Format::number($first + $rows->count() - 1) }} of {{ Format::number($count) }}</span>
        @if ($run->pages() > 1)
            <span class="rp-page-links">
                @if ($run->page() > 1)<a data-report-link data-top href="{{ $link(['page' => $run->page() - 1]) }}"><i class="fas fa-chevron-left" aria-hidden="true"></i> Previous</a>@endif
                @if ($run->page() < $run->pages())<a data-report-link data-top href="{{ $link(['page' => $run->page() + 1]) }}">Next <i class="fas fa-chevron-right" aria-hidden="true"></i></a>@endif
            </span>
        @endif
    </div>
@endif
