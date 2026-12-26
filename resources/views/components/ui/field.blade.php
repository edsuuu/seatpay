@props(['label', 'name'])
<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <input id="{{ $name }}" {{ $attributes->merge(['type' => 'text']) }} @error($name) aria-invalid="true" aria-describedby="{{ $name }}-problem" @enderror>
    @error($name)
        <p class="problem" id="{{ $name }}-problem" role="alert">{{ $message }}</p>
    @enderror
</div>
