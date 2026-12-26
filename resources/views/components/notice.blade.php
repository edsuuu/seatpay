@props(['message'])
<div role="alert">
    @if ($message !== '')
        <p class="notice">{{ $message }}</p>
    @endif
</div>
