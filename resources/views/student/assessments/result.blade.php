@extends('layouts.app-layout')

@section('title', $assessment->title)

{{--
    Hasil Assessment (Run 8b + Run 11): skor mentah per section, perkiraan band/skor (berlabel "perkiraan"),
    hasil Writing sesuai writing_visibility (immediate -> Draf AI lalu nilai instructor; after_review -> Sedang dinilai
    sampai disetujui), dan benar/salah per nomor. Kunci dan pembahasan hanya ada di $result bila reveal_answers.
--}}

@push('styles')
<style>
    .rs-wr-essay {
        white-space: normal;
        line-height: 1.7;
        font-size: 0.96rem;
        background: #fcfcfd;
        border: 1px solid #e5e7eb;
        border-radius: 0.375rem;
        padding: 0.9rem 1rem;
        overflow-wrap: anywhere;
    }
    .rs-wr-mark {
        background: #fef08a;
        color: inherit;
        padding: 0.05rem 0.2rem;
        border-radius: 0.2rem;
        border-bottom: 2px solid #ca8a04;
    }
</style>
@endpush

@section('content')
    @php
        $course = $assessment->lesson?->module?->course;
        $profile = \App\Services\Assessment\Profiles::find((string) $assessment->profile_key);
        $estimateLabel = ($profile['score']['type'] ?? null) === 'band' ? 'Perkiraan band' : 'Perkiraan skor';
        $sectionTitles = $assessment->parts->mapWithKeys(fn ($p) => [$p->section => $p->title])->all();
        $sectionTitle = fn (string $s) => $sectionTitles[$s] ?? ucfirst($s);
        $writingItems = collect($result['items'])->where('mechanism', 'writing')->values();
        $writingSections = $writingItems->pluck('section')->unique()->values();
        $writingPending = $result['writing_status'] === \App\Models\AssessmentAttempt::WRITING_PENDING;
        $writingIsDraft = ! empty($result['writing_is_draft']);
        $fmt = fn ($n) => $n === null ? '-' : rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
        $numberLabel = fn (?array $n) => $n === null ? '?' : ($n[0] === $n[1] ? (string) $n[0] : $n[0].'-'.$n[1]);
        $show = fn ($v) => $v === null || $v === '' || $v === [] ? null : (is_array($v) ? implode(', ', $v) : (string) $v);
        $keyText = function (array $row) {
            $answer = (array) ($row['answer'] ?? []);
            return match ($row['mechanism']) {
                'fill' => implode(' / ', (array) ($answer['keys'] ?? [])),
                'multi_pick' => implode(', ', (array) ($answer['correct'] ?? [])),
                'writing' => '-',
                default => is_array($answer['correct'] ?? null) ? implode(', ', $answer['correct']) : (string) ($answer['correct'] ?? '-'),
            };
        };
        $tz = auth()->user()->timezone ?: config('app.timezone');
    @endphp
    <div class="pcoded-content">
        <x-dash.page-head :crumbs="array_values(array_filter([['__home', route('student.dashboard')], ['Kursus Saya', route('student.my_courses')], $course ? [$course->title, route('student.courses.show', $course->slug)] : null, ['Hasil Assessment', null]]))">
            <x-slot:title>Hasil Assessment</x-slot:title>
            <x-slot:subtitle>{{ $assessment->title }}</x-slot:subtitle>
        </x-dash.page-head>

        <div class="pcoded-inner-content">
            <div class="main-body">
                <div class="page-wrapper">
                    <div class="page-body" id="assessment-result">
                        <div class="row d-flex justify-content-center">
                            <div class="col-lg-10">
                                <div class="card">
                                    <div class="card-body">
                                        <h2 class="card-title" style="font-size: 24px;">{{ $assessment->title }}</h2>
                                        <p class="text-muted mb-0">
                                            Dikirim {{ $attempt->submitted_at?->copy()->timezone($tz)->format('d M Y, H:i') ?? '-' }}
                                            @if ($attempt->submitted_by === \App\Models\AssessmentAttempt::SUBMITTED_BY_TIMER)
                                                (otomatis karena waktu habis)
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                @if ($writingPending)
                                    <div class="alert alert-info" role="status">
                                        Writing sedang dinilai. Perkiraan keseluruhan muncul setelah Writing selesai dinilai.
                                    </div>
                                @elseif ($writingIsDraft)
                                    <div class="alert alert-warning" role="status">
                                        Hasil Writing di bawah ini masih berstatus <strong>Draf AI, belum dicek instructor</strong> dan dapat berubah setelah diperiksa instructor.
                                    </div>
                                @endif

                                <div class="card">
                                    <div class="card-header"><h5 class="mb-0">Skor</h5></div>
                                    <div class="card-body p-0">
                                        <div class="table-responsive">
                                            <table class="table mb-0 rs-assess-scores">
                                                <thead>
                                                    <tr>
                                                        <th>Bagian</th>
                                                        <th>Skor mentah</th>
                                                        <th>{{ $estimateLabel }}</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($result['raw_scores'] ?? [] as $section => $raw)
                                                        <tr>
                                                            <td>{{ $sectionTitle($section) }}</td>
                                                            <td>{{ $fmt($raw['points']) }} / {{ $fmt($raw['max']) }}</td>
                                                            <td>{{ $result['estimated'][$section] ?? 'belum ada data' }}</td>
                                                        </tr>
                                                    @endforeach
                                                    @foreach ($writingSections as $section)
                                                        <tr>
                                                            <td>{{ $sectionTitle($section) }}</td>
                                                            <td>
                                                                @if ($writingPending)
                                                                    Sedang dinilai
                                                                @else
                                                                    Dinilai rubrik
                                                                @endif
                                                            </td>
                                                            <td>
                                                                @if ($writingPending)
                                                                    Sedang dinilai
                                                                @else
                                                                    {{ $result['estimated'][$section] ?? 'belum ada data' }}
                                                                    @if ($writingIsDraft)
                                                                        <span class="badge badge-warning ml-1">Draf AI, belum dicek instructor</span>
                                                                    @endif
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                                <tfoot>
                                                    <tr class="font-weight-bold">
                                                        <td>Total</td>
                                                        <td>
                                                            @if ($result['total_points'] === null)
                                                                belum ada data
                                                            @else
                                                                {{ $fmt($result['total_points']) }} / {{ $fmt($result['max_points']) }}
                                                            @endif
                                                        </td>
                                                        <td>
                                                            @if (isset($result['estimated']['overall']))
                                                                {{ $result['estimated']['overall'] }}
                                                                @if ($writingIsDraft)
                                                                    <span class="badge badge-warning ml-1">Draf AI</span>
                                                                @endif
                                                            @elseif ($writingPending && $result['estimated'] !== null)
                                                                Menunggu Writing
                                                            @else
                                                                belum ada data
                                                            @endif
                                                        </td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
                                    </div>
                                    <div class="card-footer small text-muted">
                                        {{ $estimateLabel }} dihitung dari tabel konversi instructor dan hanya perkiraan, bukan skor resmi.
                                    </div>
                                </div>

                                @if ($writingItems->isNotEmpty())
                                    <div class="card" id="assessment-writing-results">
                                        <div class="card-header"><h5 class="mb-0">Hasil Writing</h5></div>
                                        <div class="card-body">
                                            @foreach ($writingItems as $wRow)
                                                @php $w = $wRow['writing'] ?? ['state' => 'pending']; @endphp
                                                <div class="{{ ! $loop->last ? 'mb-4 pb-4 border-bottom' : '' }}">
                                                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2" style="gap: .5rem;">
                                                        <h6 class="mb-0">
                                                            Soal {{ $numberLabel($wRow['number']) }}: {{ $w['bundle_title'] ?? $sectionTitle($wRow['section']) }}
                                                        </h6>
                                                        <div>
                                                            @if (($w['state'] ?? 'pending') === 'approved')
                                                                <span class="badge badge-success">Disetujui instructor</span>
                                                                <strong class="ml-2">{{ ($w['is_ielts'] ?? true) ? 'Band' : 'Skor' }} {{ $w['task_score'] }}</strong>
                                                            @elseif (($w['state'] ?? 'pending') === 'ai_draft')
                                                                <span class="badge badge-warning">Draf AI, belum dicek instructor</span>
                                                                <strong class="ml-2">{{ ($w['is_ielts'] ?? true) ? 'Band' : 'Skor' }} {{ $w['task_score'] }}</strong>
                                                            @else
                                                                <span class="badge badge-info">Sedang dinilai</span>
                                                            @endif
                                                        </div>
                                                    </div>

                                                    @if (($w['state'] ?? 'pending') === 'pending')
                                                        <p class="text-muted mb-0">Jawaban Writing Anda sedang dinilai.</p>
                                                    @else
                                                        @if (! empty($w['criteria']))
                                                            <div class="row mb-3">
                                                                @foreach ($w['criteria'] as $crit)
                                                                    <div class="col-6 col-md-3 mb-2">
                                                                        <div class="p-2 border rounded bg-light text-center">
                                                                            <div class="small text-muted">{{ $crit['label'] }} ({{ $crit['code'] }})</div>
                                                                            <div class="font-weight-bold" style="font-size: 1.1rem;">{{ $crit['score'] ?? '-' }}</div>
                                                                        </div>
                                                                    </div>
                                                                @endforeach
                                                            </div>
                                                        @endif

                                                        @if (! empty($w['feedback']))
                                                            <div class="mb-3">
                                                                <div class="small font-weight-bold text-muted mb-1">Umpan Balik</div>
                                                                <p class="mb-0" style="white-space: pre-line;">{{ $w['feedback'] }}</p>
                                                            </div>
                                                        @endif

                                                        @if (! empty($w['highlighted_essay']))
                                                            <div class="mb-3">
                                                                <div class="small font-weight-bold text-muted mb-1">
                                                                    Jawaban Anda
                                                                    @if (isset($w['word_count']))
                                                                        ({{ $w['word_count'] }} kata)
                                                                    @endif
                                                                </div>
                                                                <div class="rs-wr-essay">{!! $w['highlighted_essay'] !!}</div>
                                                            </div>
                                                        @endif

                                                        @if (! empty($w['corrections']))
                                                            <div>
                                                                <div class="small font-weight-bold text-muted mb-1">Kutipan Koreksi</div>
                                                                <ul class="list-group list-group-flush">
                                                                    @foreach ($w['corrections'] as $idx => $corr)
                                                                        <li class="list-group-item px-0 py-2">
                                                                            <div class="small">
                                                                                <span class="badge badge-warning mr-1">#{{ $idx + 1 }}</span>
                                                                                <code>{{ $corr['quote'] ?? '' }}</code>
                                                                                @if (! empty($corr['suggestion']))
                                                                                    <span class="mx-1">-&gt;</span>
                                                                                    <strong class="text-success">{{ $corr['suggestion'] }}</strong>
                                                                                @endif
                                                                            </div>
                                                                            @if (! empty($corr['note']))
                                                                                <div class="small text-muted mt-1">{{ $corr['note'] }}</div>
                                                                            @endif
                                                                        </li>
                                                                    @endforeach
                                                                </ul>
                                                            </div>
                                                        @endif
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                <div class="card">
                                    <div class="card-header"><h5 class="mb-0">Jawaban per Nomor</h5></div>
                                    <div class="card-body p-0">
                                        <div class="table-responsive">
                                            <table class="table table-sm mb-0 rs-assess-items">
                                                <thead>
                                                    <tr>
                                                        <th>No.</th>
                                                        <th>Bagian</th>
                                                        <th>Jawaban Anda</th>
                                                        <th>Hasil</th>
                                                        @if ($result['reveal_answers'])
                                                            <th>Kunci</th>
                                                        @endif
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($result['items'] as $row)
                                                        @php $given = $show($row['response']); @endphp
                                                        <tr>
                                                            <td>{{ $numberLabel($row['number']) }}</td>
                                                            <td>{{ $sectionTitle($row['section']) }}</td>
                                                            <td>
                                                                @if ($given === null)
                                                                    <span class="text-muted">Tidak dijawab</span>
                                                                @elseif ($row['mechanism'] === 'writing')
                                                                    {{ \Illuminate\Support\Str::words($given, 25) }}
                                                                @else
                                                                    {{ $given }}
                                                                @endif
                                                            </td>
                                                            <td>
                                                                @if ($row['mechanism'] === 'writing')
                                                                    @php $wState = $row['writing']['state'] ?? 'pending'; @endphp
                                                                    @if ($wState === 'approved')
                                                                        <span class="badge badge-success">{{ $row['writing']['task_score'] }}</span>
                                                                    @elseif ($wState === 'ai_draft')
                                                                        <span class="badge badge-warning">{{ $row['writing']['task_score'] }} (Draf AI)</span>
                                                                    @else
                                                                        <span class="badge badge-info">Sedang dinilai</span>
                                                                    @endif
                                                                @elseif ($row['is_correct'])
                                                                    <span class="badge badge-success">Benar</span>
                                                                @elseif ($row['points'] !== null && $row['points'] > 0)
                                                                    <span class="badge badge-warning">Sebagian ({{ $fmt($row['points']) }}/{{ $fmt($row['max_points']) }})</span>
                                                                @else
                                                                    <span class="badge badge-danger">Salah</span>
                                                                @endif
                                                            </td>
                                                            @if ($result['reveal_answers'])
                                                                <td>
                                                                    {{ $keyText($row) }}
                                                                    @if (! empty($row['explanation']))
                                                                        <div class="rs-rich small text-muted mt-1">{!! $row['explanation'] !!}</div>
                                                                    @endif
                                                                </td>
                                                            @endif
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-center mb-4">
                                    @if ($assessment->lesson)
                                        <a href="{{ route('student.assessment.start', $assessment) }}" class="btn btn-outline-primary">Kembali ke Assessment</a>
                                    @endif
                                </div>

                                <script type="application/json" id="assessment-result-data">@json($result)</script>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
