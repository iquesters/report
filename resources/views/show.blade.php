@extends('userinterface::layouts.app')

@section('page-title', \Iquesters\Foundation\Helpers\MetaHelper::make([$report->title(), 'Reports']))
@section('breadcrumb', $report->title())

@section('content')
{{--
    One report, drawn the same way whatever module offers it. Every choice is in the address,
    so it works as plain links and a plain form; public/js/report.js only puts the new results
    in place without loading the page again.
--}}
@php
    $key = $report->key();
    $link = fn (array $changes) => route('report.show', ['key' => $key] + $input->query($changes));
    $show = fn ($value, $type) => \Iquesters\Foundation\Reporting\Format::value($value, $type, $scope->currency);
@endphp
<link rel="stylesheet" href="{{ \Iquesters\Report\Support\Assets::url('css/report.css') }}">

<div class="rp" id="report" data-url="{{ route('report.show', $key) }}" data-columns-url="{{ route('report.columns', $key) }}">
    @include('report::partials.tabs')
    <h1 class="rp-title">{{ $report->title() }}</h1>
    @if ($report->description())<p class="rp-lead">{{ $report->description() }}</p>@endif

    @if ($cards)
        <div class="rp-cards">
            @foreach ($cards as $card)
                <div class="rp-card {{ ($card['main'] ?? false) ? 'rp-card-main' : '' }}">
                    <div class="rp-card-head">
                        <span>{{ $card['label'] }}</span>
                        @if (! empty($card['icon']))<i class="{{ $card['icon'] }}" aria-hidden="true"></i>@endif
                    </div>
                    <div class="rp-card-value">{{ $show($card['value'], $card['type'] ?? 'number') }}</div>
                    @if (! empty($card['note']))<div class="rp-card-note">{{ $card['note'] }}</div>@endif
                    @if (! empty($card['url']))<a class="rp-card-link" href="{{ $card['url'] }}">{{ $card['action'] ?? 'Open' }}</a>@endif
                </div>
            @endforeach
        </div>
        <hr class="rp-line">
    @endif

    <form id="report-filters" class="rp-filters" method="get" action="{{ route('report.show', $key) }}">
        <div class="rp-field dropdown">
            <span class="rp-label" id="report-dates-label">{{ $report->dateLabel() }}</span>
            <button type="button" class="rp-input rp-dates" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-labelledby="report-dates-label report-dates">
                <span id="report-dates">{{ $rangeLabel }}</span>
                <i class="far fa-calendar" aria-hidden="true"></i>
            </button>
            <div class="dropdown-menu rp-panel">
                <div class="rp-ranges">
                    @foreach (\Iquesters\Report\Support\ReportInput::RANGES as $range => $label)
                        <button type="button" class="rp-range" data-range="{{ $range }}" @if ($input->range === $range) aria-current="true" @endif>{{ $label }}</button>
                    @endforeach
                </div>
                <div class="rp-own-dates">
                    <label>From <input type="date" name="from" class="form-control form-control-sm" value="{{ $input->range === 'custom' ? $input->from?->format('Y-m-d') : '' }}"></label>
                    <label>To <input type="date" name="to" class="form-control form-control-sm" value="{{ $input->range === 'custom' ? $input->to?->format('Y-m-d') : '' }}"></label>
                    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                </div>
            </div>
        </div>
        <input type="hidden" name="range" value="{{ $input->range === 'custom' ? '' : $input->range }}">
        <input type="hidden" name="sort" value="{{ $input->sort }}">
        <input type="hidden" name="dir" value="{{ $input->sort ? $input->direction : '' }}">

        @foreach ($filters as $name => $filter)
            {{-- One of a column to choose: there with the column, or while it filters. --}}
            @php $away = isset($filter['column']) && ! in_array($filter['column'], $shown, true) && ! isset($input->filters[$name]); @endphp
            <div class="rp-field" @if ($away) hidden @endif>
                <label class="rp-label" for="report-filter-{{ $name }}">{{ $filter['label'] }}</label>
                <select class="rp-input" id="report-filter-{{ $name }}" name="f[{{ $name }}]" data-filter="{{ $name }}" @isset($filter['column']) data-column="{{ $filter['column'] }}" @endisset>
                    <option value="">{{ $filter['all'] }}</option>
                    @foreach ($filter['options'] as $value => $label)
                        <option value="{{ $value }}" @selected(($input->filters[$name] ?? null) === (string) $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach

        @if (collect($columns)->contains(fn ($column) => $column['search'] ?? false))
            <div class="rp-field">
                <label class="rp-label" for="report-search">Search</label>
                <input type="search" class="rp-input" id="report-search" name="q" value="{{ $input->search }}" maxlength="100" placeholder="Name, order…" autocomplete="off">
            </div>
        @endif
        <noscript><button type="submit" class="btn btn-primary btn-sm align-self-end">Show</button></noscript>
    </form>

    <div id="report-results" aria-live="polite">
        @include('report::partials.results')
    </div>

    {{-- One row's details, from its module. --}}
    <div class="offcanvas offcanvas-end rp-detail" tabindex="-1" id="report-detail" aria-labelledby="report-detail-title">
        <div class="offcanvas-header">
            <h2 class="offcanvas-title fs-6" id="report-detail-title">Details</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body" id="report-detail-body"></div>
    </div>
    <div class="rp-tip" id="report-tip" hidden></div>
</div>
<script src="{{ \Iquesters\Report\Support\Assets::url('js/report.js') }}" defer></script>
@endsection
