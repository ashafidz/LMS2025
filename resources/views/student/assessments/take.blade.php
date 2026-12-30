@extends('layouts.app-layout')

@section('title', $assessment->title)

{{--
    Pengerjaan Assessment (Run 8b). Soal dirender di server dari $payload (tanpa kunci jawaban); prompt, opsi,
    bacaan, dan instruksi sudah disanitasi saat disimpan, jadi tampil dengan {!! !!} seperti kuis.
    Jawaban siswa hanya ditulis lewat value/textContent di public/js/assessment-take.js.
--}}

@push('styles')
    @include('student.assessments.partials._styles')
@endpush

@section('content')
    @php
        $isExam = $payload['kind'] === \App\Models\Assessment::KIND_EXAM;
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
                                    <strong class="rs-at__bar-heading">{{ $assessment->title }}</strong>
                                    <span class="rs-at__bar-sub text-muted" id="rs-at-part-title">Daftar part</span>
                                </div>
                                <div class="rs-at__bar-controls">
                                    <div class="rs-at__bar-status">
                                        <div class="rs-at__timer" id="rs-at-timer" title="Sisa waktu" hidden>--:--</div>
                                        <div class="rs-at__save" id="rs-at-save" role="status" aria-live="polite"></div>
                                    </div>
                                    <div class="rs-at__actions">
                                        @unless ($isExam)
                                            <button type="button" class="btn btn-outline-secondary btn-sm" id="rs-at-overview-btn" hidden>Daftar part</button>
                                        @endunless
                                        <button type="button" class="btn btn-outline-primary btn-sm" id="rs-at-finish-part" hidden>Selesai part</button>
                                        <button type="button" class="btn btn-primary btn-sm" id="rs-at-submit">Kirim</button>
                                    </div>
                                </div>
                            </header>

                            <div class="alert alert-warning" id="rs-at-message" role="alert" hidden></div>

                            <div class="rs-at__nav-backdrop" id="rs-at-nav-backdrop" hidden></div>
                            <div class="rs-at__nav-wrap" id="rs-at-nav-wrap" hidden>
                                <div class="rs-at__nav-drawer-head">
                                    <strong>Nomor Soal</strong>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" id="rs-at-nav-close" aria-label="Tutup navigasi soal">Tutup</button>
                                </div>
                                <nav class="rs-at__nav" id="rs-at-nav" aria-label="Nomor soal"></nav>
                                <div class="rs-at__legend" aria-hidden="true">
                                    <span><i class="is-answered"></i>Terjawab</span>
                                    <span><i></i>Belum dijawab</span>
                                    <span><i class="is-flagged"></i>Ditandai</span>
                                </div>
                            </div>
                            <div class="rs-at__nav-mobile-bar" id="rs-at-nav-mobile-bar" hidden>
                                <button type="button" class="btn btn-primary btn-sm rs-at__nav-toggle" id="rs-at-nav-toggle" aria-expanded="false" aria-controls="rs-at-nav-wrap">
                                    Nomor Soal <span class="badge badge-light ml-1" id="rs-at-nav-progress">0/0</span>
                                </button>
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
                                    @if (! empty($part['has_audio']))
                                        <div class="card mb-3">
                                            <div class="card-body py-3">
                                                <div class="small font-weight-bold text-muted mb-2">Audio Bersama {{ $part['title'] }}</div>
                                                <div class="rs-at__audio mb-0" data-audio-part="{{ $part['id'] }}" data-start-url="{{ $part['audio_start_url'] }}" data-played="{{ ! empty($part['audio_played']) ? '1' : '0' }}">
                                                    <button type="button" class="btn btn-primary btn-sm" data-audio-play>Putar audio</button>
                                                    <span class="small text-muted" data-audio-status>
                                                        {{ $isExam ? 'Audio hanya bisa diputar satu kali, tanpa jeda.' : '' }}
                                                    </span>
                                                    <audio preload="none" playsinline data-audio-el></audio>
                                                </div>
                                            </div>
                                        </div>
                                    @endif

                                    @foreach ($part['bundles'] as $bundle)
                                        @include('student.assessments.partials._bundle', ['bundle' => $bundle, 'isExam' => $isExam])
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
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js" integrity="sha384-eeLEhtwdMwD3X9y+8P3Cn7Idl/M+w8H4uZqkgD/2eJVkWIN1yKzEj6XegJ9dL3q0" crossorigin="anonymous"></script>
    <script src="{{ asset('js/assessment-mechanisms.js') }}"></script>
    <script src="{{ asset('js/assessment-take.js') }}"></script>
@endpush
