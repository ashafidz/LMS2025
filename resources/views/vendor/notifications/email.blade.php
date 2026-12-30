<x-mail::message>
{{-- Sapaan --}}
@if (! empty($greeting))
# {{ $greeting }}
@else
@if ($level === 'error')
# Perhatian
@else
# Halo,
@endif
@endif

{{-- Paragraf pembuka --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Tombol aksi --}}
@isset($actionText)
<?php
    $color = match ($level) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Paragraf penutup --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Salam penutup --}}
@if (! empty($salutation))
{{ $salutation }}
@else
Salam hangat,<br>
Tim Ruang Studi
@endif

{{-- Tautan cadangan --}}
@isset($actionText)
<x-slot:subcopy>
Jika tombol "{{ $actionText }}" tidak berfungsi, salin dan tempel tautan berikut ke peramban Anda:
<span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
