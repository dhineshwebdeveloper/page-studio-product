@props(['workspace'])
@php $h = ($workspace->id * 97 + 40) % 360; @endphp
<span class="mono-avatar" style="background:hsl({{ $h }} 40% 90%);color:hsl({{ $h }} 45% 22%)" aria-hidden="true">{{ mb_strtoupper(mb_substr($workspace->name, 0, 1)) }}</span>
