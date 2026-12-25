@props(['title', 'points', 'unit' => '', 'max' => null])
{{-- One series: $points is a list of [label, number]. --}}
@php
    $n = count($points);
    $values = array_column($points, 1);
    $top = $max ?? max(1, max($values));
    if (! $max) { $step = 10 ** floor(log10($top)); $top = collect([1, 2, 2.5, 5, 10])->map(fn ($f) => $f * $step)->first(fn ($t) => $t >= $top); }
    $x = fn ($i) => $n > 1 ? round($i / ($n - 1) * 600, 1) : 300;
    $y = fn ($v) => round(130 - $v / $top * 120, 1);
    $line = implode(' ', array_map(fn ($i) => $x($i).','.$y($values[$i]), array_keys($values)));
@endphp
<figure class="chart" x-data="{ i: null, p: @js($points), at(e) { const b = this.$refs.plot.getBoundingClientRect(); this.i = Math.max(0, Math.min(this.p.length - 1, Math.round((e.clientX - b.left) / b.width * (this.p.length - 1)))) } }">
    <figcaption><b>{{ $title }}</b> <span class="num" x-text="i === null ? '' : p[i][0] + ': ' + p[i][1].toLocaleString() + @js($unit)" aria-hidden="true"></span></figcaption>
    <div class="chart-body">
        <div class="chart-y num" aria-hidden="true"><span>{{ number_format($top) }}</span><span>{{ $top >= 2 ? number_format($top / 2) : '' }}</span><span>0</span></div>
        <div class="chart-plot" x-ref="plot" @pointermove="at($event)" @pointerdown="at($event)" @pointerleave="i = null">
            <svg viewBox="0 0 600 140" preserveAspectRatio="none" role="img" aria-label="{{ $title }}, from {{ $points[0][0] }} ({{ number_format($values[0]) }}{{ $unit }}) to {{ $points[$n - 1][0] }} ({{ number_format($values[$n - 1]) }}{{ $unit }})">
                @foreach ([10, 70, 130] as $g)<line x1="0" x2="600" y1="{{ $g }}" y2="{{ $g }}" stroke="var(--border)" vector-effect="non-scaling-stroke"/>@endforeach
                <polyline points="{{ $line }}" fill="none" stroke="var(--accent)" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
            </svg>
            <i class="chart-dot" x-show="i !== null" x-cloak :style="i === null ? '' : `left:${p.length > 1 ? i / (p.length - 1) * 100 : 50}%;top:${(130 - p[i][1] / {{ $top }} * 120) / 140 * 100}%`"></i>
        </div>
    </div>
    <div class="chart-x" aria-hidden="true"><span>{{ $points[0][0] }}</span><span>{{ $n > 1 ? $points[$n - 1][0] : '' }}</span></div>
    <details class="no-print"><summary class="meta">Show as a table</summary><div class="chart-table"><table class="data"><tbody>@foreach (array_reverse($points) as [$l, $v])<tr><td>{{ $l }}</td><td class="n num">{{ number_format($v) }}{{ $unit }}</td></tr>@endforeach</tbody></table></div></details>
</figure>
