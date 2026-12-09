@extends('layouts.app-layout')

@php
    $course = $assessment->lesson->module->course;
    $module = $assessment->lesson->module;
    $fmt = fn ($n) => \App\Services\Assessment\AssessmentResultService::formatPoints($n);
    $numberLabel = fn (?array $n) => $n === null ? '?' : ($n[0] === $n[1] ? (string) $n[0] : $n[0].'-'.$n[1]);
    $showResponse = fn ($v, string $mech = '') => \App\Services\Assessment\BundleView::responseText($v, $mech);
    $raw = is_array($attempt->raw_scores) ? $attempt->raw_scores : [];
    $est = is_array($attempt->estimated) ? $attempt->estimated : [];
@endphp

@section('content')
    <div class="pcoded-content">
        <x-dash.page-head :crumbs="[
            ['__home', route('instructor.dashboard')],
            ['Kursus Saya', route('instructor.courses.index')],
            [\Illuminate\Support\Str::limit($course->title, 30), route('instructor.courses.modules.index', $course)],
            ['Daftar Pelajaran', route('instructor.modules.lessons.index', $module)],
            ['Hasil Assessment', route('instructor.assessments.results.index', $assessment)],
            ['Detail Attempt', null],
        ]">
            <x-slot:title>Detail Hasil: {{ $attempt->student?->name ?? '-' }}</x-slot:title>
            <x-slot:subtitle>{{ $assessment->title }}</x-slot:subtitle>
        </x-dash.page-head>

        <div class="pcoded-inner-content">
            <div class="main-body">
                <div class="page-wrapper">
                    <div class="page-body">
                        @if ($errors->any())
                            <div class="alert alert-danger" role="alert">
                                <ul class="mb-0 pl-3">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div class="mb-3 d-flex flex-wrap justify-content-between align-items-center" style="gap: .5rem;">
                            <a href="{{ route('instructor.assessments.results.index', $assessment) }}" class="btn btn-outline-secondary btn-sm">
                                Kembali ke Rekap Hasil
                            </a>
                            @if ($studentAttempts->count() > 1)
                                <div class="d-flex flex-wrap align-items-center" style="gap: .35rem;">
                                    <span class="small text-muted">Attempt siswa:</span>
                                    @foreach ($studentAttempts as $other)
                                        <a href="{{ route('instructor.assessments.results.show', [$assessment, $other]) }}"
                                           class="btn btn-sm {{ $other->id === $attempt->id ? 'btn-primary' : 'btn-outline-secondary' }}">
                                            {{ $other->submitted_at?->format('d M H:i') ?? '#'.$other->id }}
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div class="card mb-3">
                            <div class="card-header">
                                <h5 class="mb-0">Ringkasan Attempt</h5>
                            </div>
                            <div class="card-block">
                                <div class="row mb-3">
                                    <div class="col-md-4">
                                        <div class="small text-muted">Siswa</div>
                                        <strong>{{ $attempt->student?->name ?? '-' }}</strong>
                                        <div class="small text-muted">{{ $attempt->student?->email ?? '-' }}</div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="small text-muted">Waktu Kirim</div>
                                        <div>{{ $attempt->submitted_at?->format('d M Y, H:i') ?? '-' }}</div>
                                        @if ($attempt->submitted_by === \App\Models\AssessmentAttempt::SUBMITTED_BY_TIMER)
                                            <small class="text-muted">Otomatis karena waktu habis</small>
                                        @endif
                                    </div>
                                    <div class="col-md-4">
                                        <div class="small text-muted">Overall / Writing</div>
                                        <div>
                                            <strong>{{ isset($est['overall']) && $est['overall'] !== '' ? $est['overall'] : 'belum ada data' }}</strong>
                                            <span class="badge badge-secondary ml-1">
                                                {{ $writingLabels[$attempt->writing_status] ?? $attempt->writing_status }}
                                            </span>
                                        </div>
                                        @if ($assessment->tab_detection)
                                            <small class="text-muted">Pindah tab: {{ (int) $attempt->tab_violations }} kali</small>
                                        @endif
                                    </div>
                                </div>

                                <div class="table-responsive">
                                    <table class="table table-sm mb-0">
                                        <thead>
                                            <tr>
                                                <th>Bagian</th>
                                                <th>Skor Mentah</th>
                                                <th>{{ $estimateLabel }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($sections as $section)
                                                @php $code = $section['code']; @endphp
                                                <tr>
                                                    <td>{{ $section['label'] }}</td>
                                                    <td>
                                                        @if ($section['is_writing'])
                                                            Dinilai rubrik
                                                        @elseif (isset($raw[$code]))
                                                            {{ $fmt($raw[$code]['points'] ?? null) }} / {{ $fmt($raw[$code]['max'] ?? null) }}
                                                        @else
                                                            belum ada data
                                                        @endif
                                                    </td>
                                                    <td>{{ isset($est[$code]) && $est[$code] !== '' ? $est[$code] : 'belum ada data' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Detail per Nomor Soal</h5>
                            </div>
                            <div class="card-block p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>No</th>
                                                <th>Bagian</th>
                                                <th>Jawaban Siswa</th>
                                                <th>Kunci</th>
                                                <th>Skor</th>
                                                <th>Status</th>
                                                <th>Koreksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($items as $row)
                                                @php
                                                    $num = $numberLabel($row['number']);
                                                    $resp = $showResponse($row['response'], (string) ($row['mechanism'] ?? ''));
                                                    $isWriting = $row['mechanism'] === \App\Models\AssessmentItem::MECHANISM_WRITING;
                                                @endphp
                                                <tr>
                                                    <td class="font-weight-bold text-nowrap">{{ $num }}</td>
                                                    <td>{{ $row['section_label'] }}</td>
                                                    <td>
                                                        @if ($resp === null)
                                                            <span class="text-muted">Tidak dijawab</span>
                                                        @elseif ($isWriting)
                                                            <div class="small" style="max-width: 320px; white-space: pre-wrap;">{{ \Illuminate\Support\Str::limit($resp, 180) }}</div>
                                                        @else
                                                            <span>{{ $resp }}</span>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        <span class="small">{{ $row['keys_text'] }}</span>
                                                    </td>
                                                    <td class="text-nowrap">
                                                        @if ($isWriting)
                                                            <span class="text-muted small">Rubrik</span>
                                                        @else
                                                            {{ $fmt($row['points']) }} / {{ $fmt($row['max_points']) }}
                                                            @if ($row['is_overridden'])
                                                                <div class="small text-info">
                                                                    Override{{ $row['override_note'] ? ': '.$row['override_note'] : '' }}
                                                                </div>
                                                            @endif
                                                        @endif
                                                    </td>
                                                    <td class="text-nowrap">
                                                        @if ($isWriting)
                                                            <span class="badge badge-info">Writing</span>
                                                        @elseif ($row['is_correct'] === true)
                                                            <span class="badge badge-success">Benar</span>
                                                        @elseif ($row['points'] !== null && $row['points'] > 0)
                                                            <span class="badge badge-warning">Sebagian</span>
                                                        @else
                                                            <span class="badge badge-danger">Salah</span>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        @if ($row['writing_review_url'])
                                                            <a href="{{ $row['writing_review_url'] }}" class="btn btn-outline-primary btn-sm">
                                                                Koreksi Writing
                                                            </a>
                                                        @elseif ($row['can_accept_fill'])
                                                            <button type="button" class="btn btn-outline-primary btn-sm"
                                                                    data-toggle="collapse" data-target="#accept-fill-{{ $row['answer']->id }}"
                                                                    aria-expanded="false">
                                                                {{ $row['is_overridden'] ? 'Jadikan kunci baru' : 'Terima jawaban ini' }}
                                                            </button>
                                                            <form id="accept-fill-{{ $row['answer']->id }}" class="collapse mt-2 p-2 border rounded bg-light"
                                                                  method="POST"
                                                                  action="{{ route('instructor.assessments.results.accept_fill', [$assessment, $attempt, $row['answer']]) }}">
                                                                @csrf
                                                                <div class="form-check mb-1">
                                                                    <input class="form-check-input" type="radio" name="scope"
                                                                           id="scope-student-{{ $row['answer']->id }}" value="student"
                                                                           @checked(! $row['is_overridden'])>
                                                                    <label class="form-check-label small" for="scope-student-{{ $row['answer']->id }}">
                                                                        Untuk siswa ini saja
                                                                    </label>
                                                                </div>
                                                                <div class="form-check mb-2">
                                                                    <input class="form-check-input" type="radio" name="scope"
                                                                           id="scope-key-{{ $row['answer']->id }}" value="key"
                                                                           @checked($row['is_overridden'])>
                                                                    <label class="form-check-label small" for="scope-key-{{ $row['answer']->id }}">
                                                                        Sebagai kunci baru (nilai ulang semua attempt)
                                                                    </label>
                                                                </div>
                                                                <div class="form-group mb-2">
                                                                    <input type="text" name="note" class="form-control form-control-sm"
                                                                           maxlength="255" placeholder="Catatan (opsional, untuk siswa ini)">
                                                                </div>
                                                                <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                                                            </form>
                                                        @else
                                                            <span class="text-muted small">-</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
