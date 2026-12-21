{{-- The other reports, one tap away. $reports, $report (the one open). --}}
@if ($reports->count() > 1)
    <nav class="rp-tabs" aria-label="Reports">
        @foreach ($reports as $tab)
            <a class="rp-tab" href="{{ route('report.show', $tab->key()) }}" @if ($tab->key() === $report->key()) aria-current="page" @endif>{{ $tab->title() }}</a>
        @endforeach
    </nav>
@endif
