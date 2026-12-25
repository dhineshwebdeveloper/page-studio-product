SEO report for {!! $report['company'] !!}
{!! $report['website'] !!}, checked on {!! $report['checked'] !!}

@foreach ($report['numbers'] as [$label, $value, $change])
{!! $label !!}: {!! $value !!}{!! $change ? " ($change)" : '' !!}
@endforeach

{!! $report['summary'] !!}
@foreach ($report['lists'] as $title => $lines)

{!! $title !!}
@foreach ($lines as $line)
- {!! $line !!}
@endforeach
@endforeach

Full report (needs an account): {!! route('seo.report') !!}

{!! $report['company'] !!} chose to send you this once a month through {!! config('app.name') !!}.
Stop these emails: {!! $stop !!}
