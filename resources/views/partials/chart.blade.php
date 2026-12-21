{{--
    One chart. $chart: title, type (line, bar, donut), points [label, value, slot], value_type,
    value_label. Bars and donuts are drawn here; a line needs the width, so report.js draws it.
    Each has its numbers as a table too ("Show as a table").
--}}
@php
    $points = $chart['points'];
    $sum = array_sum(array_column($points, 'value'));
    $top = max(array_column($points, 'value'));
    $money = $chart['value_type'] === 'money';
    $round = 2 * M_PI * 60;
    $gap = count($points) > 1 ? 2 : 0;
    $at = 0;
@endphp
<figure class="rp-chart rp-chart-{{ $chart['type'] }}">
    <figcaption>
        <span class="rp-chart-title">{{ $chart['title'] }}</span>
        <button type="button" class="rp-as-table" data-as-table aria-pressed="false">Show as a table</button>
    </figcaption>

    <div data-chart-body>
        @if ($chart['type'] === 'line')
            <div class="rp-line-chart" data-line
                 data-points="{{ json_encode(array_map(fn ($p) => [$p['label'], $p['value'], $show($p['value'], $chart['value_type'])], $points)) }}"
                 data-sign="{{ ! $money ? '' : ($scope->currency === 'INR' ? '₹' : $scope->currency.' ') }}"
                 role="img" aria-label="{{ $chart['title'] }}: {{ $show($sum, $chart['value_type']) }} in all"></div>
        @elseif ($chart['type'] === 'donut')
            <div class="rp-donut">
                <svg viewBox="0 0 160 160" role="img" aria-label="{{ $chart['title'] }}">
                    @foreach ($points as $point)
                        @php
                            $length = $point['value'] / $sum * $round;
                        @endphp
                        <circle class="rp-slot-{{ $point['slot'] % 8 }}" cx="80" cy="80" r="60" fill="none" stroke-width="20"
                                stroke-dasharray="{{ round(max($length - $gap, 1), 2) }} {{ round($round, 2) }}" stroke-dashoffset="{{ round(-$at, 2) }}" transform="rotate(-90 80 80)"
                                data-tip="{{ $point['label'] }}" data-tip-value="{{ $show($point['value'], $chart['value_type']) }} · {{ round($point['value'] / $sum * 100) }}%"></circle>
                        @php
                            $at += $length;
                        @endphp
                    @endforeach
                    <text x="80" y="82" text-anchor="middle" class="rp-donut-value">{{ $show($sum, $chart['value_type']) }}</text>
                    <text x="80" y="97" text-anchor="middle" class="rp-donut-note">in all</text>
                </svg>
                <ul class="rp-legend">
                    @foreach ($points as $point)
                        <li><span class="rp-key rp-slot-{{ $point['slot'] % 8 }}"></span><span class="rp-legend-name">{{ $point['label'] }}</span><span class="rp-legend-value">{{ $show($point['value'], $chart['value_type']) }}</span></li>
                    @endforeach
                </ul>
            </div>
        @else
            <ul class="rp-bars">
                @foreach ($points as $point)
                    <li data-tip="{{ $point['label'] }}" data-tip-value="{{ $show($point['value'], $chart['value_type']) }}">
                        <span class="rp-bar-name">{{ $point['label'] }}</span>
                        <span class="rp-bar-row"><span class="rp-bar-mark" style="width: {{ round($point['value'] / $top * 100, 1) }}%"></span><span class="rp-bar-value">{{ $show($point['value'], $chart['value_type']) }}</span></span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <div class="rp-chart-table" data-chart-table hidden>
        <table>
            <thead><tr><th scope="col">{{ $chart['type'] === 'line' ? 'When' : 'Name' }}</th><th scope="col" class="rp-num">{{ $chart['value_label'] }}</th></tr></thead>
            <tbody>
                @foreach ($points as $point)
                    <tr><td>{{ $point['label'] }}</td><td class="rp-num">{{ $show($point['value'], $chart['value_type']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</figure>
