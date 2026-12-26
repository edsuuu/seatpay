@props(['label', 'name', 'options', 'blank' => null])
<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <select id="{{ $name }}" {{ $attributes }} @error($name) aria-invalid="true" aria-describedby="{{ $name }}-problem" @enderror>
        @if (! is_null($blank))
            <option value="">{{ $blank }}</option>
        @endif
        @foreach ($options as $value => $text)
            <option value="{{ $value }}">{{ $text }}</option>
        @endforeach
    </select>
    @error($name)
        <p class="problem" id="{{ $name }}-problem" role="alert">{{ $message }}</p>
    @enderror
</div>
