{{-- Daftar ringkas hasil coba dan kunci di bawah blok visual builder (Run 9c, K-19). Tidak pernah dirender di halaman siswa. --}}
@php
    $numberLabel = fn (?array $n) => \App\Services\Assessment\LayoutRenderer::numberLabel($n);
@endphp
<div class="rs-pv__layout-keys mt-3">
    @foreach ($bundle['items'] as $item)
        @php
            $num = $numberLabel($item['number'] ?? null);
            $key = $keys[$item['id']] ?? null;
        @endphp
        <div class="rs-pv__layout-key-row">
            <div class="rs-pv__result small" data-preview-result-for="{{ $item['id'] }}" data-preview-num="{{ $num }}" role="status" hidden></div>
            @if ($key)
                <div class="rs-pv__key small mt-1" data-preview-key hidden>
                    <strong>No. {{ $num }} - Kunci:</strong> {{ $key['text'] }}
                    @if (! empty($key['explanation']))
                        <div class="rs-rich text-muted mt-1">{!! $key['explanation'] !!}</div>
                    @endif
                </div>
            @endif
        </div>
    @endforeach
</div>
