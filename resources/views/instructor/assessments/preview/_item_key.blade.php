{{-- Slot hasil coba dan kunci satu butir di pratinjau instructor (Run 9b). Tidak pernah dirender di halaman siswa. --}}
<div class="rs-pv__result small mt-1" data-preview-result role="status" hidden></div>
@if ($key && (($key['text'] ?? '-') !== '-' || ! empty($key['explanation'])))
    <div class="rs-pv__key small mt-1" data-preview-key hidden>
        @if (($key['text'] ?? '-') !== '-')
            <strong>Kunci:</strong> {{ $key['text'] }}
            @if (! empty($key['explanation']))
                <div class="rs-rich text-muted mt-1">{!! $key['explanation'] !!}</div>
            @endif
        @elseif (! empty($key['explanation']))
            <strong>Catatan koreksi:</strong>
            <div class="rs-rich text-muted mt-1">{!! $key['explanation'] !!}</div>
        @endif
    </div>
@endif
