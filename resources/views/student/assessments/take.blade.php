@extends('layouts.app-layout')

@section('title', $assessment->title)

{{--
    Pengerjaan Assessment (Run 8b). Soal dirender di server dari $payload (tanpa kunci jawaban); prompt, opsi,
    bacaan, dan instruksi sudah disanitasi saat disimpan, jadi tampil dengan {!! !!} seperti kuis.
    Jawaban siswa hanya ditulis lewat value/textContent di public/js/assessment-take.js.
--}}

@push('styles')
    <style>
        .rs-at__bar { position: sticky; top: 0; z-index: 20; display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 12px 16px; margin-bottom: 12px; }
        .rs-at__bar-title { flex: 1 1 240px; min-width: 0; }
        .rs-at__bar-title strong { display: block; }
        .rs-at__timer { font-variant-numeric: tabular-nums; font-size: 1.35rem; font-weight: 700; }
        .rs-at__timer.is-low { color: #c0392b; }
        .rs-at__save { font-size: .85rem; color: #6c757d; min-width: 140px; }
        .rs-at__save.is-error { color: #c0392b; }
        .rs-at__actions { display: flex; flex-wrap: wrap; gap: 8px; }
        .rs-at__nav-wrap { margin-bottom: 12px; }
        .rs-at__nav { display: flex; flex-wrap: wrap; gap: 6px; }
        .rs-at__nav button { min-width: 2.6rem; padding: 4px 6px; border: 1px solid #c8ccd4; border-radius: 4px; background: #fff; font-variant-numeric: tabular-nums; }
        .rs-at__nav button.is-answered { background: #2e7d32; border-color: #2e7d32; color: #fff; }
        .rs-at__nav button.is-flagged { box-shadow: inset 0 -4px 0 #f39c12; }
        .rs-at__legend { display: flex; flex-wrap: wrap; gap: 12px; font-size: .8rem; color: #6c757d; margin-top: 6px; }
        .rs-at__legend i { display: inline-block; width: 12px; height: 12px; border: 1px solid #c8ccd4; border-radius: 2px; vertical-align: -1px; margin-right: 4px; }
        .rs-at__legend .is-answered { background: #2e7d32; border-color: #2e7d32; }
        .rs-at__legend .is-flagged { box-shadow: inset 0 -4px 0 #f39c12; }
        .rs-at__split { display: grid; grid-template-columns: minmax(0, 1fr); gap: 20px; }
        .rs-at__bundle--split .rs-at__split { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
        .rs-at__bundle--split .rs-at__passage,
        .rs-at__bundle--split .rs-at__questions { max-height: 70vh; overflow-y: auto; padding-right: 8px; }
        .rs-at__instructions { margin-bottom: 12px; }
        .rs-at__pool { margin-bottom: 12px; }
        .rs-at__item { padding: 14px 0; border-top: 1px solid #eceef1; }
        .rs-at__item:first-child { border-top: 0; }
        .rs-at__item.is-rejected { opacity: .7; }
        .rs-at__item-head { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
        .rs-at__num { font-weight: 700; }
        .rs-at__flag[aria-pressed="true"] { color: #b9770e; font-weight: 600; }
        .rs-at__fill { max-width: 360px; }
        .rs-at__select { width: auto; min-width: 120px; }
        .rs-at__audio { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 12px; }
        .rs-at__audio audio { max-width: 100%; }
        @media (max-width: 767px) {
            .rs-at__bundle--split .rs-at__split { grid-template-columns: minmax(0, 1fr); }
            .rs-at__bundle--split .rs-at__passage,
            .rs-at__bundle--split .rs-at__questions { max-height: none; overflow: visible; }
        }
    </style>
@endpush

@section('content')
    @php
        $isExam = $payload['kind'] === \App\Models\Assessment::KIND_EXAM;
        $numberLabel = fn (?array $n) => $n === null ? '?' : ($n[0] === $n[1] ? (string) $n[0] : $n[0].'-'.$n[1]);
    @endphp
    <div class="pcoded-content">
        <div class="pcoded-inner-content">
            <div class="main-body">
                <div class="page-wrapper">
                    <div class="page-body">
                        <div id="assessment-take" class="rs-at" data-kind="{{ $payload['kind'] }}">
                            <noscript>
                                <div class="alert alert-danger">Halaman ini membutuhkan JavaScript. Aktifkan JavaScript lalu muat ulang.</div>
                            </noscript>

                            <header class="card rs-at__bar">
                                <div class="rs-at__bar-title">
                                    <strong>{{ $assessment->title }}</strong>
                                    <span class="text-muted" id="rs-at-part-title">Daftar part</span>
                                </div>
                                <div class="rs-at__timer" id="rs-at-timer" title="Sisa waktu" hidden>--:--</div>
                                <div class="rs-at__save" id="rs-at-save" role="status" aria-live="polite"></div>
                                <div class="rs-at__actions">
                                    @unless ($isExam)
                                        <button type="button" class="btn btn-outline-secondary btn-sm" id="rs-at-overview-btn" hidden>Daftar part</button>
                                    @endunless
                                    <button type="button" class="btn btn-outline-primary btn-sm" id="rs-at-finish-part" hidden>Selesai part</button>
                                    <button type="button" class="btn btn-primary btn-sm" id="rs-at-submit">Kirim</button>
                                </div>
                            </header>

                            <div class="alert alert-warning" id="rs-at-message" role="alert" hidden></div>

                            <div class="rs-at__nav-wrap" id="rs-at-nav-wrap" hidden>
                                <nav class="rs-at__nav" id="rs-at-nav" aria-label="Nomor soal"></nav>
                                <div class="rs-at__legend" aria-hidden="true">
                                    <span><i class="is-answered"></i>Terjawab</span>
                                    <span><i></i>Belum dijawab</span>
                                    <span><i class="is-flagged"></i>Ditandai</span>
                                </div>
                            </div>

                            <section class="card" id="rs-at-overview">
                                <div class="card-body">
                                    <h5 class="card-title">Daftar Part</h5>
                                    @if ($isExam)
                                        <p class="text-muted small">Kerjakan part secara berurutan. Part yang sudah selesai tidak bisa dibuka lagi.</p>
                                    @endif
                                    <ul class="list-group">
                                        @foreach ($payload['parts'] as $part)
                                            <li class="list-group-item d-flex justify-content-between align-items-center" data-overview-part="{{ $part['id'] }}">
                                                <div>
                                                    <strong>Part {{ $loop->iteration }}: {{ $part['title'] }}</strong><br>
                                                    <small class="text-muted">{{ $part['time_limit_minutes'] ? $part['time_limit_minutes'].' menit' : 'Tanpa batas waktu' }}</small>
                                                    <small class="ml-2" data-part-status></small>
                                                </div>
                                                <button type="button" class="btn btn-primary btn-sm" data-enter-part="{{ $part['id'] }}">Mulai</button>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </section>

                            @foreach ($payload['parts'] as $part)
                                <section class="rs-at__part" data-part-id="{{ $part['id'] }}" data-part-title="Part {{ $loop->iteration }}: {{ $part['title'] }}" hidden>
                                    @foreach ($part['bundles'] as $bundle)
                                        @php $split = $bundle['passage'] !== null && $bundle['passage'] !== ''; @endphp
                                        <article class="card rs-at__bundle {{ $split ? 'rs-at__bundle--split' : '' }}" data-bundle-id="{{ $bundle['id'] }}">
                                            <div class="card-body">
                                                <h6 class="font-weight-bold">{{ $bundle['title'] }}</h6>
                                                @if ($bundle['instructions'])
                                                    <div class="rs-rich rs-at__instructions">{!! $bundle['instructions'] !!}</div>
                                                @endif

                                                <div class="rs-at__split">
                                                    @if ($split)
                                                        <div class="rs-rich rs-at__passage" tabindex="0" aria-label="Bacaan">{!! $bundle['passage'] !!}</div>
                                                    @endif

                                                    <div class="rs-at__questions">
                                                        @if ($bundle['has_audio'])
                                                            <div class="rs-at__audio" data-audio-bundle="{{ $bundle['id'] }}" data-start-url="{{ $bundle['audio_start_url'] }}" data-played="{{ $bundle['audio_played'] ? '1' : '0' }}">
                                                                <button type="button" class="btn btn-primary btn-sm" data-audio-play>Putar audio</button>
                                                                <span class="small text-muted" data-audio-status>
                                                                    {{ $isExam ? 'Audio hanya bisa diputar satu kali, tanpa jeda.' : '' }}
                                                                </span>
                                                                <audio preload="auto" data-audio-el></audio>
                                                            </div>
                                                        @endif

                                                        @if ($bundle['image_url'])
                                                            <img src="{{ $bundle['image_url'] }}" alt="Gambar soal {{ $bundle['title'] }}" class="img-fluid mb-3">
                                                        @endif

                                                        @if (! empty($bundle['pool']))
                                                            <div class="rs-at__pool">
                                                                <strong>Pilihan:</strong>
                                                                <ul class="list-unstyled mb-1">
                                                                    @foreach ($bundle['pool'] as $opt)
                                                                        <li><strong>{{ $opt['letter'] }}.</strong> <span class="rs-rich">{!! $opt['text'] !!}</span></li>
                                                                    @endforeach
                                                                </ul>
                                                                @if (! empty($bundle['settings']['options_reusable']))
                                                                    <small class="text-muted">Satu huruf boleh dipakai lebih dari sekali.</small>
                                                                @endif
                                                            </div>
                                                        @endif

                                                        @if (! empty($bundle['settings']['answer_format']))
                                                            <p class="small text-muted">Format jawaban: {{ $bundle['settings']['answer_format'] }}</p>
                                                        @endif

                                                        @foreach ($bundle['items'] as $item)
                                                            @php $num = $numberLabel($item['number']); @endphp
                                                            <div class="rs-at__item" id="rs-at-item-{{ $item['id'] }}" data-item-id="{{ $item['id'] }}"
                                                                data-mechanism="{{ $item['mechanism'] }}" data-number="{{ $num }}"
                                                                @if ($item['choose']) data-choose="{{ $item['choose'] }}" @endif
                                                                @if ($item['max_words']) data-max-words="{{ $item['max_words'] }}" @endif>
                                                                <div class="rs-at__item-head">
                                                                    <span class="rs-at__num">{{ $num }}.</span>
                                                                    <button type="button" class="btn btn-link btn-sm rs-at__flag" data-flag aria-pressed="false">Tandai</button>
                                                                </div>
                                                                @if ($item['prompt'])
                                                                    <div class="rs-rich rs-at__prompt">{!! $item['prompt'] !!}</div>
                                                                @endif

                                                                @switch ($item['mechanism'])
                                                                    @case ('choice')
                                                                    @case ('multi_pick')
                                                                        @php $type = $item['mechanism'] === 'choice' ? 'radio' : 'checkbox'; @endphp
                                                                        @if ($type === 'checkbox')
                                                                            <p class="small text-muted mb-1">Pilih {{ $item['choose'] }} jawaban.</p>
                                                                        @endif
                                                                        @foreach ($item['options'] ?? [] as $opt)
                                                                            <div class="form-check">
                                                                                <input class="form-check-input" type="{{ $type }}" name="rs-at-{{ $item['id'] }}" id="rs-at-{{ $item['id'] }}-{{ $opt['letter'] }}" value="{{ $opt['letter'] }}" data-answer>
                                                                                <label class="form-check-label" for="rs-at-{{ $item['id'] }}-{{ $opt['letter'] }}"><strong>{{ $opt['letter'] }}.</strong> <span class="rs-rich">{!! $opt['text'] !!}</span></label>
                                                                            </div>
                                                                        @endforeach
                                                                        @break

                                                                    @case ('match')
                                                                        <select class="form-control rs-at__select" data-answer aria-label="Jawaban nomor {{ $num }}">
                                                                            <option value="">Pilih</option>
                                                                            @foreach ($bundle['pool'] ?? [] as $opt)
                                                                                <option value="{{ $opt['letter'] }}">{{ $opt['letter'] }}</option>
                                                                            @endforeach
                                                                        </select>
                                                                        @break

                                                                    @case ('fill')
                                                                        <input type="text" class="form-control rs-at__fill" data-answer maxlength="255" autocomplete="off" spellcheck="false" aria-label="Jawaban nomor {{ $num }}">
                                                                        @if ($item['max_words'])
                                                                            <small class="text-muted" data-word-count>0/{{ $item['max_words'] }} kata</small>
                                                                        @endif
                                                                        @break

                                                                    @default
                                                                        {{-- writing dan mechanism lain: teks bebas. Halaman writing lengkap di Run 10. --}}
                                                                        <textarea class="form-control" rows="8" maxlength="20000" data-answer aria-label="Jawaban nomor {{ $num }}"></textarea>
                                                                @endswitch
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>
                                        </article>
                                    @endforeach

                                    <div class="text-right mb-4">
                                        <button type="button" class="btn btn-outline-primary" data-finish-part-bottom>Selesai part</button>
                                    </div>
                                </section>
                            @endforeach

                            <script type="application/json" id="assessment-data">@json($payload)</script>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/assessment-take.js') }}"></script>
@endpush
