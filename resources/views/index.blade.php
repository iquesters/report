@extends('userinterface::layouts.app')

@section('page-title', \Iquesters\Foundation\Helpers\MetaHelper::make(['Reports']))

@section('content')
{{-- Every report the installed modules offer, by group. Also the module's dashboard. --}}
@php
    $groups = app(\Iquesters\Report\Support\Reports::class)->for(auth()->user())->groupBy(fn ($report) => $report->group(), true);
@endphp
<link rel="stylesheet" href="{{ \Iquesters\Report\Support\Assets::url('css/report.css') }}">
<div class="rp">
    <h1 class="rp-title">Reports</h1>
    <p class="rp-lead">Your numbers in one place. Open a report to filter it, see its charts and download it.</p>

    @forelse ($groups as $group => $reports)
        <h2 class="rp-group">{{ $group }}</h2>
        <div class="rp-list">
            @foreach ($reports as $report)
                <a class="rp-item" href="{{ route('report.show', $report->key()) }}">
                    <span class="rp-item-icon"><i class="{{ $report->icon() }}" aria-hidden="true"></i></span>
                    <span class="rp-item-text">
                        <span class="rp-item-name">{{ $report->title() }}</span>
                        <span class="rp-item-note">{{ $report->description() }}</span>
                    </span>
                    <i class="fas fa-chevron-right rp-chevron" aria-hidden="true"></i>
                </a>
            @endforeach
        </div>
    @empty
        <div class="rp-empty">No reports yet. They come with the modules that have numbers to show, such as events, orders and payments.</div>
    @endforelse
</div>
@endsection
