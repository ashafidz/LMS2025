{{--
    Panel pratinjau instructor (Run 9b): toolbar (mode, nilai jawaban coba, tampilkan kunci) dan bundle dengan
    partial siswa. Dipakai modal daftar bundle, tab Pratinjau editor, Kelola Soal, dan halaman Pratinjau Assessment.
    $parts: list ['title' => ?string, 'bundles' => [BundleView]], $keys: item id => kunci, $gradeUrl, $mode, $draft.
--}}
<div class="rs-pv" data-preview data-grade-url="{{ $gradeUrl }}" data-draft="{{ $draft ? '1' : '0' }}" data-mode="{{ $mode }}">
    <div class="rs-pv__toolbar">
        <div class="btn-group btn-group-sm" role="group" aria-label="Mode tampilan">
            <button type="button" class="btn btn-outline-secondary" data-preview-mode="exam" aria-pressed="{{ $mode === 'exam' ? 'true' : 'false' }}">Ujian</button>
            <button type="button" class="btn btn-outline-secondary" data-preview-mode="practice" aria-pressed="{{ $mode === 'practice' ? 'true' : 'false' }}">Latihan</button>
        </div>
        <button type="button" class="btn btn-primary btn-sm" data-preview-grade>Nilai jawaban coba</button>
        <button type="button" class="btn btn-outline-primary btn-sm" data-preview-keys aria-pressed="false">Tampilkan kunci</button>
        <span class="rs-pv__score" data-preview-score role="status" aria-live="polite"></span>
    </div>
    <p class="small text-muted mb-2" data-preview-mode-hint>
        {{ $mode === 'exam'
            ? 'Mode Ujian: siswa memutar audio satu kali tanpa jeda. Di pratinjau audio selalu bisa diputar ulang.'
            : 'Mode Latihan: siswa bisa menjeda dan memutar ulang audio.' }}
    </p>
    <p class="small text-muted">Pratinjau: jawaban coba tidak disimpan dan tidak masuk nilai mana pun.</p>
    <div class="alert alert-danger" data-preview-error role="alert" hidden></div>

    @foreach ($parts as $part)
        @if ($part['title'])
            <h5 class="mt-3">{{ $part['title'] }}</h5>
        @endif
        @forelse ($part['bundles'] as $bundle)
            @include('student.assessments.partials._bundle', ['bundle' => $bundle, 'isExam' => $mode === 'exam', 'preview' => true, 'keys' => $keys])
        @empty
            <p class="text-muted">Part ini belum berisi bundle.</p>
        @endforelse
    @endforeach
</div>
