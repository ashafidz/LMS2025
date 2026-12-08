@extends('layouts.app-layout')

@php
    $course = $assessment->lesson->module->course;
    $module = $assessment->lesson->module;
    $tz = auth()->user()->timezone ?: config('app.timezone');
@endphp

@section('content')
    <div class="pcoded-content">
        <x-dash.page-head :crumbs="[
            ['__home', route('instructor.dashboard')],
            ['Kursus Saya', route('instructor.courses.index')],
            [\Illuminate\Support\Str::limit($course->title, 30), route('instructor.courses.modules.index', $course)],
            ['Daftar Pelajaran', route('instructor.modules.lessons.index', $module)],
            ['Koreksi Writing', null],
        ]">
            <x-slot:title>Koreksi Writing</x-slot:title>
            <x-slot:subtitle>{{ $assessment->title }} ({{ $waitingCount }} menunggu persetujuan)</x-slot:subtitle>
        </x-dash.page-head>

        <div class="pcoded-inner-content">
            <div class="main-body">
                <div class="page-wrapper">
                    <div class="page-body">
                        <div class="card">
                            <div class="card-header d-flex flex-wrap justify-content-between align-items-center" style="gap: .5rem;">
                                <div class="d-flex flex-wrap align-items-center" style="gap: .4rem;">
                                    <a href="{{ route('instructor.assessments.writing.index', $assessment) }}"
                                       class="btn btn-sm {{ $status === '' ? 'btn-primary' : 'btn-outline-secondary' }}">
                                        Semua ({{ $counts['all'] }})
                                    </a>
                                    @foreach ($statusLabels as $key => $label)
                                        <a href="{{ route('instructor.assessments.writing.index', ['assessment' => $assessment, 'status' => $key]) }}"
                                           class="btn btn-sm {{ $status === $key ? 'btn-primary' : 'btn-outline-secondary' }}">
                                            {{ $label }} ({{ $counts[$key] ?? 0 }})
                                        </a>
                                    @endforeach
                                </div>
                                <div class="d-flex flex-wrap align-items-center" style="gap: .4rem;">
                                    <a href="{{ route('instructor.assessments.results.index', $assessment) }}" class="btn btn-outline-secondary btn-sm">
                                        Hasil Siswa
                                    </a>
                                    <a href="{{ route('instructor.assessments.manage', $assessment) }}" class="btn btn-outline-secondary btn-sm">
                                        Kembali ke Kelola Soal
                                    </a>
                                </div>
                            </div>
                            <div class="card-block p-0">
                                @if ($answers->isEmpty())
                                    <div class="p-4 text-center text-muted">
                                        Belum ada jawaban Writing pada filter ini.
                                    </div>
                                @else
                                    <div class="table-responsive">
                                        <table class="table table-hover mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Siswa</th>
                                                    <th>Tugas</th>
                                                    <th>Dikirim</th>
                                                    <th>Status</th>
                                                    <th>Nilai AI / Aturan</th>
                                                    <th>Nilai Instructor</th>
                                                    <th class="text-right">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($answers as $answer)
                                                    @php($row = $rowSummaries[$answer->id])
                                                    <tr>
                                                        <td>
                                                            <div class="font-weight-bold">{{ $answer->attempt?->student?->name ?? 'Siswa' }}</div>
                                                            <div class="small text-muted">{{ $answer->attempt?->student?->email ?? '' }}</div>
                                                        </td>
                                                        <td>{{ $answer->item?->bundle?->title ?? 'Writing' }}</td>
                                                        <td class="text-nowrap">
                                                            {{ $answer->attempt?->submitted_at?->copy()->timezone($tz)->format('d M Y, H:i') ?? '-' }}
                                                        </td>
                                                        <td>
                                                            <span class="badge {{ $row['badge_class'] }}">
                                                                {{ $row['status_label'] }}
                                                            </span>
                                                        </td>
                                                        <td>
                                                            @if ($row['ref_score'] !== null)
                                                                {{ $row['ref_score'] }}
                                                                @if ($row['ref_is_rule'])
                                                                    <span class="small text-muted">(aturan)</span>
                                                                @endif
                                                            @elseif ($row['is_failed'])
                                                                <span class="text-danger small">Gagal AI</span>
                                                            @else
                                                                <span class="text-muted">belum ada data</span>
                                                            @endif
                                                        </td>
                                                        <td>
                                                            @if ($row['instructor_score'] !== null)
                                                                <strong>{{ $row['instructor_score'] }}</strong>
                                                            @else
                                                                <span class="text-muted">belum ada data</span>
                                                            @endif
                                                        </td>
                                                        <td class="text-right text-nowrap">
                                                            <a href="{{ route('instructor.assessments.writing.show', [$assessment, $answer]) }}" class="btn btn-primary btn-sm">
                                                                {{ $row['action_label'] }}
                                                            </a>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                    @if ($answers->hasPages())
                                        <div class="p-3">
                                            {{ $answers->links() }}
                                        </div>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
