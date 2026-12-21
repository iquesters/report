@extends('userinterface::layouts.app')

@section('page-title', \Iquesters\Foundation\Helpers\MetaHelper::make([$report->title(), 'Reports']))
@section('breadcrumb', $report->title())

@section('content')
{{-- Nothing to read: a super-admin with no organisation chosen, or an admin looking at one they only belong to. --}}
<link rel="stylesheet" href="{{ \Iquesters\Report\Support\Assets::url('css/report.css') }}">
<div class="rp">
    @include('report::partials.tabs')
    <h1 class="rp-title">{{ $report->title() }}</h1>
    <div class="rp-empty">
        <div class="rp-empty-title">Choose an organisation first</div>
        Reports show one organisation's numbers. Choose one you manage at the top of the page, then come back here.
    </div>
</div>
@endsection
