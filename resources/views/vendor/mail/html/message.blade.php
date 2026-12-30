<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
Ruang Studi
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
&copy; {{ date('Y') }} Ruang Studi. Seluruh hak cipta dilindungi.<br>
Email ini dikirim secara otomatis oleh sistem <a href="{{ config('app.url') }}">Ruang Studi</a>.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
