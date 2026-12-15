@props(['name', 'label', 'type' => 'text', 'hint' => null, 'value' => null, 'model' => null])
@php $id = 'f-'.$name; $err = $errors->first($name); @endphp
<div class="field">
    <label for="{{ $id }}">{{ $label }}</label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" class="input"
        @if($model) wire:model="{{ $model }}" @elseif($type !== 'password') value="{{ old($name, $value) }}" @endif
        @if($err) aria-invalid="true" @endif
        @if($hint || $err) aria-describedby="{{ $id }}-d" @endif
        {{ $attributes }}>
    @if ($err)<p class="error" id="{{ $id }}-d">{{ $err }}</p>@elseif ($hint)<p class="hint" id="{{ $id }}-d">{{ $hint }}</p>@endif
</div>
