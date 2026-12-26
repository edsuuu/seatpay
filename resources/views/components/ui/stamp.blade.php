@props(['size' => null])
<strong {{ $attributes->class(['stamp', 'stamp-small' => $size === 'small', 'stamp-big' => $size === 'big']) }}>{{ $slot }}</strong>
