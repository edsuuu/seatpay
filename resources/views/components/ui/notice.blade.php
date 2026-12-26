@props(['message'])
<div role="alert">
    @if ($message !== '')
        <p class="notice"><x-icon.triangle-alert /> <span>{{ $message }}</span></p>
    @endif
</div>
