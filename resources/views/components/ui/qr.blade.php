@props(['svg', 'label', 'address' => null])
<figure class="qr">
    <div class="qr-code" role="img" aria-label="{{ $label }}">{!! $svg !!}</div>
    @if (! is_null($address))
        <figcaption>{{ $address }}</figcaption>
    @endif
</figure>
