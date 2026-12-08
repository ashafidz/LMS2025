@extends('layouts.app-layout')

@section('title', $assessment->title)

@section('content')
    @php
        $course = $lesson->module->course;
        $hasListening = $assessment->parts->contains('section', 'listening');
        $isAvailable = (! $assessment->available_from || now()->gte($assessment->available_from))
            && (! $assessment->available_to || now()->lte($assessment->available_to));
        $kind = $assessment->kind;
    @endphp
    <div class="pcoded-content">
        <x-dash.page-head :crumbs="[['__home', route('student.dashboard')], ['Kursus Saya', route('student.my_courses')], [$course->title, route('student.courses.show', $course->slug)], ['Assessment', null]]">
            <x-slot:title>Persiapan Assessment</x-slot:title>
            <x-slot:subtitle>Kursus: {{ $course->title }}</x-slot:subtitle>
        </x-dash.page-head>

        <div class="pcoded-inner-content">
            <div class="main-body">
                <div class="page-wrapper">
                    <div class="page-body">
                        <div class="row d-flex justify-content-center">
                            <div class="col-md-8">
                                @if (session('error'))
                                    <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
                                @endif

                                <div class="card">
                                    <div class="card-body">
                                        <h2 class="card-title" style="font-size: 25px;">{{ $assessment->title }}</h2>
                                        @if ($assessment->description)
                                            <p class="text-muted">{!! nl2br(e($assessment->description)) !!}</p>
                                        @endif
                                        @include('student.assessments.partials._summary')
                                    </div>
                                </div>

                                <div class="card">
                                    <div class="card-header"><h5 class="mb-0">Aturan</h5></div>
                                    <div class="card-body">
                                        <ul class="mb-0 rs-assess-rules">
                                            @if ($kind === \App\Models\Assessment::KIND_EXAM)
                                                <li>Waktu tiap part berjalan terus, juga saat halaman ditutup.</li>
                                                <li>Tidak ada jeda antar part: bila Anda keluar, part berikutnya tetap dihitung mulai saat waktu part sebelumnya habis.</li>
                                                <li>Part yang sudah selesai ditutup dan tidak bisa dibuka lagi.</li>
                                                <li>Audio listening hanya bisa diputar satu kali, tanpa jeda dan tanpa putar ulang.</li>
                                            @else
                                                <li>Anda bebas berpindah part. Waktu tiap part berjalan sejak part itu pertama kali dibuka.</li>
                                                <li>Audio listening bisa dijeda dan diputar ulang.</li>
                                                @if ($kind === \App\Models\Assessment::KIND_PLACEMENT)
                                                    <li>Kerjakan sendiri tanpa bantuan agar hasil penempatan sesuai kemampuan Anda.</li>
                                                @endif
                                            @endif
                                            <li>Jawaban tersimpan otomatis. Saat waktu habis, jawaban yang ada dikirim otomatis.</li>
                                            <li>Gunakan koneksi internet yang stabil dan jangan membuka Assessment ini di dua tab.</li>
                                            @if ($assessment->tab_detection)
                                                <li>Setiap kali Anda berpindah tab atau jendela selama pengerjaan, perpindahan itu dicatat dan bisa dilihat pengajar.</li>
                                            @endif
                                        </ul>
                                    </div>
                                </div>

                                @if ($hasListening)
                                    <div class="card" id="rs-sound-test">
                                        <div class="card-header"><h5 class="mb-0">Tes Suara</h5></div>
                                        <div class="card-body">
                                            <p>Assessment ini memiliki bagian listening. Putar suara tes dan atur volume perangkat Anda.</p>
                                            <audio id="rs-sound-test-audio" controls preload="none" playsinline src="{{ asset('audio/test-tone.mp3') }}"></audio>
                                            <div class="form-check mt-3">
                                                <input class="form-check-input" type="checkbox" id="rs-sound-test-ok">
                                                <label class="form-check-label" for="rs-sound-test-ok">Saya mendengar suara tes dengan jelas.</label>
                                            </div>
                                        </div>
                                    </div>
                                @endif

                                <div class="text-center mt-3 mb-4">
                                    @if ($ongoing)
                                        <a href="{{ route('student.assessment.take', $ongoing) }}" class="btn btn-primary btn-lg">Lanjutkan</a>
                                    @elseif (! $isAvailable)
                                        <button type="button" class="btn btn-danger btn-lg" disabled>Tidak Tersedia</button>
                                    @elseif ($attemptsLeft === 0)
                                        <button type="button" class="btn btn-danger btn-lg" disabled>Kesempatan Habis</button>
                                    @else
                                        <form method="POST" action="{{ route('student.assessment.begin', $assessment) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-primary btn-lg" id="rs-assess-begin"
                                                @if ($hasListening) data-needs-sound-test="1" @endif>Mulai</button>
                                        </form>
                                        @if ($hasListening)
                                            <p class="text-muted small mt-2" id="rs-assess-begin-hint">Tombol Mulai aktif setelah Anda mencentang tes suara.</p>
                                        @endif
                                    @endif
                                </div>

                                @if ($attempts->isNotEmpty())
                                    @include('student.assessments.partials._attempt_history')
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/assessment-start.js') }}"></script>
@endpush
