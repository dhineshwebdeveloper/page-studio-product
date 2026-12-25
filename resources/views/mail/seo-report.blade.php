<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>SEO report</title></head>
<body style="margin:0;padding:0;background:#f3f4f3;font-family:Arial,Helvetica,sans-serif;color:#1d1f20;font-size:15px;line-height:1.55">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:8px"><tr><td style="padding:28px 24px">
    <h1 style="margin:0;font-size:22px;line-height:1.3">SEO report for {{ $report['company'] }}</h1>
    <p style="margin:4px 0 20px;color:#5c6265">{{ $report['website'] }}, checked on {{ $report['checked'] }}</p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        @foreach ($report['numbers'] as [$label, $value, $change])
            <tr><td style="padding:8px 0;color:#5c6265">{{ $label }}</td><td align="right" style="padding:8px 0;font-size:18px;font-weight:bold;white-space:nowrap">{{ $value }}@if ($change) <span style="font-size:14px;font-weight:normal;color:#5c6265">{{ $change }}</span>@endif</td></tr>
        @endforeach
    </table>
    @if ($report['summary'])<p style="margin:20px 0 0">{{ $report['summary'] }}</p>@endif
    @foreach ($report['lists'] as $title => $lines)
        <h2 style="margin:24px 0 6px;font-size:16px">{{ $title }}</h2>
        <ul style="margin:0;padding-left:20px">@foreach ($lines as $line)<li style="margin:4px 0;word-break:break-word">{{ $line }}</li>@endforeach</ul>
    @endforeach
    <p style="margin:28px 0 0"><a href="{{ route('seo.report') }}" style="display:inline-block;padding:11px 18px;background:#cf2347;color:#ffffff;text-decoration:none;border-radius:6px">Open the full report</a></p>
    <p style="margin:12px 0 0;font-size:13px;color:#5c6265">The full report needs an account in {{ $report['company'] }}'s workspace. Website health is our own score; Google does not use it.</p>
</td></tr></table>
<p style="max-width:600px;margin:16px auto 0;font-size:13px;color:#5c6265">{{ $report['company'] }} chose to send you this once a month through {{ config('app.name') }}. <a href="{{ $stop }}" style="color:#5c6265">Stop these emails</a></p>
</td></tr></table>
</body>
</html>
