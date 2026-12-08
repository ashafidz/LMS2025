{{-- Pratinjau ringkas lesson Assessment untuk instructor: profil, part, jumlah soal. --}}
@php
    $assessment = $lesson->lessonable;
    $assessment->loadMissing('parts.bundles.items');
    $profile = \App\Services\Assessment\Profiles::find((string) $assessment->profile_key);
    $numbers = \App\Services\Assessment\Numbering::forAssessment($assessment);
    $kindLabels = ['practice' => 'Latihan', 'exam' => 'Ujian', 'placement' => 'Tes Awal'];
@endphp

<h4 class="font-weight-bold rs-lesson-heading">{{ $assessment->title }}</h4>
@if ($assessment->description)
    <p>{!! nl2br(e($assessment->description)) !!}</p>
@endif

<ul class="list-group list-group-flush mb-3">
    <li class="list-group-item"><strong>Profil:</strong> {{ $profile['label'] ?? $assessment->profile_key }}</li>
    <li class="list-group-item"><strong>Jenis:</strong> {{ $kindLabels[$assessment->kind] ?? $assessment->kind }}</li>
    <li class="list-group-item"><strong>Jumlah soal:</strong> {{ $numbers === [] ? 'Belum ada soal' : max(array_column($numbers, 1)).' soal' }}</li>
</ul>

@if ($assessment->parts->isEmpty())
    <p class="text-muted">Belum ada part.</p>
@else
    <div class="table-responsive">
        <table class="table table-sm">
            <thead>
                <tr><th>Part</th><th>Waktu</th><th>Bundle</th><th>Soal</th></tr>
            </thead>
            <tbody>
                @foreach ($assessment->parts as $part)
                    @php
                        $count = $part->bundles->flatMap->items->sum(fn ($item) => \App\Services\Assessment\Numbering::span($item));
                    @endphp
                    <tr>
                        <td>{{ $part->title }}</td>
                        <td>{{ $part->time_limit_minutes ? $part->time_limit_minutes.' menit' : 'Tanpa batas' }}</td>
                        <td>{{ $part->bundles->count() }}</td>
                        <td>{{ $count }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

<div class="text-center mt-3">
    <a href="{{ route('instructor.assessments.results.index', $assessment) }}" class="btn btn-outline-secondary mr-2">Hasil Siswa</a>
    <a href="{{ route('instructor.assessments.writing.index', $assessment) }}" class="btn btn-outline-secondary mr-2">Koreksi Writing</a>
    <a href="{{ route('instructor.assessments.manage', $assessment) }}" class="btn btn-primary">Kelola Soal</a>
</div>
