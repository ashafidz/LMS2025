<x-mail::layout>
    {{-- Header --}}
    <x-slot:header>
        <x-mail::header :url="config('app.url')">
            Ruang Studi
        </x-mail::header>
    </x-slot:header>

    {{-- Body --}}
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Footer --}}
    <x-slot:footer>
        <x-mail::footer>
            (c) {{ date('Y') }} Ruang Studi. Seluruh hak cipta dilindungi.
            Email ini dikirim secara otomatis oleh sistem Ruang Studi ({{ config('app.url') }}).
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
