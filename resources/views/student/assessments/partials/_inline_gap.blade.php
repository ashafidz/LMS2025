{{-- Komponen satu celah isian inline (K-19, Run 9c): dipakai di dalam layout inline_gaps, table, flowchart. --}}
<span class="rs-at__gap" id="rs-at-item-{{ $item['id'] }}" data-item-id="{{ $item['id'] }}" data-mechanism="fill" data-number="{{ $num }}" @if ($item['max_words']) data-max-words="{{ $item['max_words'] }}" @endif>
    <span class="rs-at__gap-num">[{{ $num }}]</span>
    <input type="text" class="rs-at__gap-input" data-answer maxlength="255" autocomplete="off" spellcheck="false" aria-label="Jawaban nomor {{ $num }}">
    <button type="button" class="rs-at__gap-flag" data-flag data-flag-compact="1" aria-pressed="false" aria-label="Tandai nomor {{ $num }}" title="Tandai">&#9873;</button>
    @if ($item['max_words'])
        <small class="rs-at__gap-words text-danger" data-word-count hidden></small>
    @endif
</span>
