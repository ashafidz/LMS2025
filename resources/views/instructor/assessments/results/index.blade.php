@extends('layouts.app-layout')

@php
    $course = $assessment->lesson->module->course;
    $module = $assessment->lesson->module;
    $fmt = fn ($n) => \App\Services\Assessment\AssessmentResultService::formatPoints($n);
@endphp

@section('content')
    <div class="pcoded-content">
        <x-dash.page-head :crumbs="[
            ['__home', route('instructor.dashboard')],
            ['Kursus Saya', route('instructor.courses.index')],
            [\Illuminate\Support\Str::limit($course->title, 30), route('instructor.courses.modules.index', $course)],
            ['Daftar Pelajaran', route('instructor.modules.lessons.index', $module)],
            ['Hasil Assessment', null],
        ]">
            <x-slot:title>Hasil Assessment</x-slot:title>
            <x-slot:subtitle>{{ $assessment->title }} ({{ count($rows) }} siswa)</x-slot:subtitle>
        </x-dash.page-head>

        <div class="pcoded-inner-content">
            <div class="main-body">
                <div class="page-wrapper">
                    <div class="page-body">
                        <div class="card">
                            <div class="card-header d-flex flex-wrap justify-content-between align-items-center" style="gap: .5rem;">
                                <div class="d-flex flex-wrap align-items-center" style="gap: .4rem;">
                                    <span class="text-muted small mr-1">Tampilkan:</span>
                                    <a href="{{ route('instructor.assessments.results.index', ['assessment' => $assessment, 'mode' => 'best']) }}"
                                       class="btn btn-sm {{ $mode === 'best' ? 'btn-primary' : 'btn-outline-secondary' }}">
                                        Attempt Terbaik
                                    </a>
                                    <a href="{{ route('instructor.assessments.results.index', ['assessment' => $assessment, 'mode' => 'latest']) }}"
                                       class="btn btn-sm {{ $mode === 'latest' ? 'btn-primary' : 'btn-outline-secondary' }}">
                                        Attempt Terakhir
                                    </a>
                                </div>
                                <div class="d-flex flex-wrap align-items-center" style="gap: .4rem;">
                                    <a href="{{ route('instructor.assessments.results.export', ['assessment' => $assessment, 'mode' => $mode]) }}"
                                       class="btn btn-success btn-sm">
                                        <i class="fa fa-file-excel-o mr-1"></i> Ekspor Excel
                                    </a>
                                    @if ($hasWriting)
                                        <a href="{{ route('instructor.assessments.writing.index', $assessment) }}"
                                           class="btn btn-outline-secondary btn-sm">
                                            Koreksi Writing
                                        </a>
                                    @endif
                                    <a href="{{ route('instructor.assessments.manage', $assessment) }}"
                                       class="btn btn-outline-secondary btn-sm">
                                        Kelola Soal
                                    </a>
                                </div>
                            </div>
                            <div class="card-block p-0">
                                @if ($rows === [])
                                    <div class="p-4 text-center text-muted">
                                        Belum ada siswa yang mengirim Assessment ini.
                                    </div>
                                @else
                                    <div class="table-responsive">
                                        <table class="table table-hover mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Siswa</th>
                                                    <th>Attempt</th>
                                                    <th>Waktu Kirim</th>
                                                    @if ($assessment->isPlacement())
                                                        <th>Skor Awal</th>
                                                        <th>Skor Terakhir</th>
                                                    @endif
                                                    @foreach ($sections as $section)
                                                        <th>{{ $section['label'] }}</th>
                                                    @endforeach
                                                    <th>{{ $estimateLabel }} (Overall)</th>
                                                    <th>Status Writing</th>
                                                    @if ($assessment->tab_detection)
                                                        <th>Pindah Tab</th>
                                                    @endif
                                                    <th class="text-right">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($rows as $entry)
                                                    @php
                                                        $attempt = $entry['attempt'];
                                                        $raw = is_array($attempt->raw_scores) ? $attempt->raw_scores : [];
                                                        $est = is_array($attempt->estimated) ? $attempt->estimated : [];
                                                        $writingBadge = match ($attempt->writing_status) {
                                                            \App\Models\AssessmentAttempt::WRITING_REVIEWED => 'badge-success',
                                                            \App\Models\AssessmentAttempt::WRITING_AI_DONE => 'badge-primary',
                                                            \App\Models\AssessmentAttempt::WRITING_FAILED => 'badge-danger',
                                                            \App\Models\AssessmentAttempt::WRITING_PENDING => 'badge-warning',
                                                            default => 'badge-secondary',
                                                        };
                                                    @endphp
                                                    <tr>
                                                        <td>
                                                            <strong>{{ $attempt->student?->name ?? '-' }}</strong>
                                                            <div class="small text-muted">{{ $attempt->student?->email ?? '-' }}</div>
                                                        </td>
                                                        <td>{{ $entry['attempt_count'] }}</td>
                                                        <td class="text-nowrap">
                                                            {{ $attempt->submitted_at?->format('d M Y, H:i') ?? '-' }}
                                                        </td>
                                                        @if ($assessment->isPlacement())
                                                            <td><strong>{{ $entry['first_score'] }}</strong></td>
                                                            <td><strong>{{ $entry['latest_score'] }}</strong></td>
                                                        @endif
                                                        @foreach ($sections as $section)
                                                            @php $code = $section['code']; @endphp
                                                            <td>
                                                                @if ($section['is_writing'])
                                                                    <div class="small text-muted">Rubrik</div>
                                                                @elseif (isset($raw[$code]))
                                                                    <div><strong>{{ $fmt($raw[$code]['points'] ?? null) }} / {{ $fmt($raw[$code]['max'] ?? null) }}</strong></div>
                                                                @else
                                                                    <div class="text-muted small">belum ada data</div>
                                                                @endif
                                                                <div class="small text-muted">
                                                                    {{ isset($est[$code]) && $est[$code] !== '' ? $est[$code] : 'belum ada data' }}
                                                                </div>
                                                            </td>
                                                        @endforeach
                                                        <td>
                                                            <strong>{{ isset($est['overall']) && $est['overall'] !== '' ? $est['overall'] : 'belum ada data' }}</strong>
                                                        </td>
                                                        <td>
                                                            <span class="badge {{ $writingBadge }}">
                                                                {{ $writingLabels[$attempt->writing_status] ?? $attempt->writing_status }}
                                                            </span>
                                                        </td>
                                                        @if ($assessment->tab_detection)
                                                            <td>{{ (int) $attempt->tab_violations }}</td>
                                                        @endif
                                                        <td class="text-right text-nowrap">
                                                            <a href="{{ route('instructor.assessments.results.show', [$assessment, $attempt]) }}"
                                                               class="btn btn-outline-primary btn-sm">
                                                                Detail
                                                            </a>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
