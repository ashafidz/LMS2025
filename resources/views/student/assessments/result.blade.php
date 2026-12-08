@extends('layouts.app-layout')

@section('title', $assessment->title)

{{--
    Hasil Assessment (Run 8b): skor mentah per section, perkiraan band/skor (berlabel "perkiraan"), benar/salah per
    nomor. Kunci dan pembahasan hanya ada di $result bila reveal_answers. Writing tampil "sedang dinilai" (Run 10-11).
--}}

@section('content')
    @php
        $course = $assessment->lesson?->module?->course;
        $profile = \App\Services\Assessment\Profiles::find((string) $assessment->profile_key);
        $estimateLabel = ($profile['score']['type'] ?? null) === 'band' ? 'Perkiraan band' : 'Perkiraan skor';
        $sectionTitles = $assessment->parts->mapWithKeys(fn ($p) => [$p->section => $p->title])->all();
        $sectionTitle = fn (string $s) => $sectionTitles[$s] ?? ucfirst($s);
        $writingPending = $result['writing_status'] === \App\Models\AssessmentAttempt::WRITING_PENDING;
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
                                                    @if ($writingPending)
                                                        @foreach (collect($result['items'])->where('mechanism', 'writing')->pluck('section')->unique() as $section)
                                                            <tr>
                                                                <td>{{ $sectionTitle($section) }}</td>
                                                                <td>Sedang dinilai</td>
                                                                <td>Sedang dinilai</td>
                                                            </tr>
                                                        @endforeach
                                                    @endif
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
                                                                    <span class="badge badge-info">Sedang dinilai</span>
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
