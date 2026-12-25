{{-- The logo: a robot hand draws a page with a rising line. "tile" gives it a white ground on dark colours. --}}
@props(['tile' => false])
<img src="{{ asset('logo.svg') }}" alt="" width="40" height="40" {{ $attributes->class(['mark', 'tile' => $tile]) }}>
