@props(['user', 'size' => 32])
@php $h = ($user->id * 67) % 360; @endphp
<span {{ $attributes->merge(['class' => 'person']) }} style="width:{{ $size }}px;height:{{ $size }}px;background:hsl({{ $h }} 55% 92%);color:hsl({{ $h }} 45% 24%)" aria-hidden="true">{{ $user->initials() }}</span>
