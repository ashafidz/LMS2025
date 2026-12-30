{{--
    Panel pratinjau instructor (Run 9b): toolbar (mode, nilai jawaban coba, tampilkan kunci) dan bundle dengan
    partial siswa. Dipakai modal daftar bundle, tab Pratinjau editor, Kelola Soal, dan halaman Pratinjau Assessment.
    $parts: list ['title' => ?string, 'bundles' => [BundleView]], $keys: item id => kunci, $gradeUrl, $mode, $draft.
--}}
@php
    $hasAudio = false;
    $hasAutoGraded = false;
    $hasWriting = false;

    foreach ($parts as $p) {
        if (! empty($p['has_audio'])) {
            $hasAudio = true;
        }
        foreach ($p['bundles'] ?? [] as $b) {
            if (! empty($b['has_audio']) || ! empty($b['audio_note'])) {
                $hasAudio = true;
            }
            foreach ($b['items'] ?? [] as $it) {
                if (($it['mechanism'] ?? null) === \App\Models\AssessmentItem::MECHANISM_WRITING) {
                    $hasWriting = true;
                } else {
                    $hasAutoGraded = true;
                }
            }
        }
    }

    $isWritingOnly = $hasWriting && ! $hasAutoGraded;
@endphp
<div class="rs-pv" data-preview data-grade-url="{{ $gradeUrl }}" data-draft="{{ $draft ? '1' : '0' }}" data-mode="{{ $mode }}">
    @if ($hasAudio || $hasAutoGraded)
        <div class="rs-pv__toolbar">
            @if ($hasAudio)
                <div class="btn-group btn-group-sm" role="group" aria-label="Mode tampilan">
                    <button type="button" class="btn btn-outline-secondary" data-preview-mode="exam" aria-pressed="{{ $mode === 'exam' ? 'true' : 'false' }}">Ujian</button>
                    <button type="button" class="btn btn-outline-secondary" data-preview-mode="practice" aria-pressed="{{ $mode === 'practice' ? 'true' : 'false' }}">Latihan</button>
                </div>
            @endif
            @if ($hasAutoGraded)
                <button type="button" class="btn btn-primary btn-sm" data-preview-grade>Nilai jawaban coba</button>
                <button type="button" class="btn btn-outline-primary btn-sm" data-preview-keys aria-pressed="false">Tampilkan kunci</button>
                <span class="rs-pv__score" data-preview-score role="status" aria-live="polite"></span>
            @endif
        </div>
    @endif
    @if ($hasAudio)
        <p class="small text-muted mb-2" data-preview-mode-hint>
            {{ $mode === 'exam'
                ? 'Mode Ujian: siswa memutar audio satu kali tanpa jeda. Di pratinjau audio selalu bisa diputar ulang.'
                : 'Mode Latihan: siswa bisa menjeda dan memutar ulang audio.' }}
        </p>
    @endif
    @if ($isWritingOnly)
        <p class="small text-muted mb-2" data-preview-writing-hint>
            Soal Writing dinilai oleh instruktur / rubrik AI, sehingga tidak memiliki penilaian otomatis atau kunci jawaban di pratinjau.
        </p>
    @endif
    <p class="small text-muted">Pratinjau: jawaban coba tidak disimpan dan tidak masuk nilai mana pun.</p>
    <div class="alert alert-danger" data-preview-error role="alert" hidden></div>

    @foreach ($parts as $part)
        @if ($part['title'])
            <h5 class="mt-3">{{ $part['title'] }}</h5>
        @endif
        @if (! empty($part['has_audio']) && ! empty($part['audio_url']))
            <div class="card mb-3">
                <div class="card-body py-3">
                    <div class="small font-weight-bold text-muted mb-2">Audio Bersama Part</div>
                    <div class="rs-at__audio mb-0" data-part-preview-audio>
                        <audio controls preload="none" src="{{ $part['audio_url'] }}"></audio>
                    </div>
                </div>
            </div>
        @endif
        @forelse ($part['bundles'] as $bundle)
            @include('student.assessments.partials._bundle', ['bundle' => $bundle, 'isExam' => $mode === 'exam', 'preview' => true, 'keys' => $keys])
        @empty
            <p class="text-muted">Part ini belum berisi bundle.</p>
        @endforelse
    @endforeach
</div>
