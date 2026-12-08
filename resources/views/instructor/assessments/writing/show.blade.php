@extends('layouts.app-layout')

@php
    use App\Http\Controllers\Instructor\WritingReviewController;
    use App\Models\WritingEvaluation;

    $course = $assessment->lesson->module->course;
    $module = $assessment->lesson->module;
    $tz = auth()->user()->timezone ?: config('app.timezone');
    $isIelts = ($rubric['exam'] ?? '') === 'ielts';
    $scaleMin = (int) ($rubric['scale']['min'] ?? 0);
    $scaleMax = (int) ($rubric['scale']['max'] ?? 9);
    $belowMinWords = $minWords !== null && $minWords > 0 && $wordCount < $minWords;
    $scoreUnit = $isIelts ? 'Band task' : 'Skor task';
    $refScore = $referenceEval?->task_score !== null ? number_format((float) $referenceEval->task_score, 1, '.', '') : null;
    $liveScoreText = $liveScore !== null ? number_format((float) $liveScore, 1, '.', '') : 'belum ada data';
@endphp

@push('styles')
<style>
    .rs-wr-essay {
        white-space: normal;
        line-height: 1.7;
        font-size: 0.98rem;
        background: #fcfcfd;
        border: 1px solid #e5e7eb;
        border-radius: 0.375rem;
        padding: 1rem;
        overflow-wrap: anywhere;
    }
    .rs-wr-mark {
        background: #fef08a;
        color: inherit;
        padding: 0.05rem 0.2rem;
        border-radius: 0.2rem;
        border-bottom: 2px solid #ca8a04;
        cursor: pointer;
    }
    .rs-wr-corr-item.is-active {
        background: #fefce8;
        border-color: #eab308;
    }
    .rs-wr-changed {
        color: #b45309;
        font-weight: 600;
    }
</style>
@endpush

@section('content')
    <div class="pcoded-content">
        <x-dash.page-head :crumbs="[
            ['__home', route('instructor.dashboard')],
            ['Kursus Saya', route('instructor.courses.index')],
            [\Illuminate\Support\Str::limit($course->title, 30), route('instructor.courses.modules.index', $course)],
            ['Koreksi Writing', route('instructor.assessments.writing.index', $assessment)],
            [$answer->attempt?->student?->name ?? 'Jawaban', null],
        ]">
            <x-slot:title>Koreksi Writing: {{ $answer->attempt?->student?->name ?? 'Siswa' }}</x-slot:title>
            <x-slot:subtitle>{{ $bundle->title }} | {{ $rubric['label'] ?? $rubricKey }} | Status: {{ $statusLabels[$answerStatus] ?? $answerStatus }}</x-slot:subtitle>
        </x-dash.page-head>

        <div class="pcoded-inner-content">
            <div class="main-body">
                <div class="page-wrapper">
                    <div class="page-body" id="writing-review-root" data-exam="{{ $rubric['exam'] ?? 'ielts' }}">
                        @include('instructor.lessons.partials._form-errors', ['title' => 'Nilai belum tersimpan.'])

                        <div class="mb-3 d-flex flex-wrap justify-content-between align-items-center" style="gap: .5rem;">
                            <a href="{{ route('instructor.assessments.writing.index', $assessment) }}" class="btn btn-outline-secondary btn-sm">
                                Kembali ke Daftar Writing
                            </a>
                            <div class="small text-muted">
                                Dikirim: {{ $answer->attempt?->submitted_at?->copy()->timezone($tz)->format('d M Y, H:i') ?? '-' }}
                                @if ($instructorEval?->approved_at)
                                    | Disetujui oleh {{ $instructorEval->approvedBy?->name ?? 'Instructor' }}
                                    pada {{ $instructorEval->approved_at->copy()->timezone($tz)->format('d M Y, H:i') }}
                                @endif
                            </div>
                        </div>

                        @if ($answerStatus === WritingReviewController::STATUS_FAILED)
                            <div class="alert alert-warning" role="alert">
                                <strong>Penilaian AI gagal.</strong>
                                Anda tetap dapat memberi nilai secara manual pada panel sebelah kanan, atau klik "Nilai ulang AI".
                            </div>
                        @elseif ($answerStatus === WritingReviewController::STATUS_PENDING)
                            <div class="alert alert-info" role="status">
                                Penilaian AI masih dalam antrean. Anda dapat menunggu atau langsung memberi nilai manual di panel sebelah kanan.
                            </div>
                        @endif

                        <div class="row">
                            {{-- Kolom kiri: Esai siswa + kutipan koreksi disorot --}}
                            <div class="col-lg-7">
                                <div class="card">
                                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center" style="gap: .5rem;">
                                        <h5 class="mb-0">Jawaban Siswa</h5>
                                        <div>
                                            <span class="badge {{ $belowMinWords ? 'badge-warning' : 'badge-light' }}">
                                                {{ $wordCount }} kata
                                                @if ($belowMinWords)
                                                    (peringatan: kurang dari {{ $minWords }} kata)
                                                @elseif ($minWords)
                                                    (min. {{ $minWords }})
                                                @endif
                                            </span>
                                        </div>
                                    </div>
                                    <div class="card-block">
                                        @if (! empty($answer->item->prompt))
                                            <details class="mb-3">
                                                <summary class="small font-weight-bold text-muted" style="cursor: pointer;">Lihat soal / prompt</summary>
                                                <div class="mt-2 p-2 border rounded bg-light small rs-rich">
                                                    {!! $answer->item->prompt !!}
                                                </div>
                                            </details>
                                        @endif

                                        @if (trim($essay) === '')
                                            <p class="text-muted mb-0">Siswa tidak menuliskan jawaban.</p>
                                        @else
                                            <div class="rs-wr-essay" id="writing-essay-view">{!! $highlightedEssay !!}</div>
                                        @endif

                                        @if ($corrections !== [])
                                            <hr>
                                            <h6 class="mb-2">Kutipan Koreksi ({{ count($corrections) }})</h6>
                                            <ul class="list-group list-group-flush" id="writing-corrections-list">
                                                @foreach ($corrections as $idx => $corr)
                                                    <li class="list-group-item px-2 py-2 rs-wr-corr-item" data-correction-item="{{ $idx }}">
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
                                        @endif
                                    </div>
                                </div>
                            </div>

                            {{-- Kolom kanan: Nilai AI -> Dropdown Instructor, Band langsung, Feedback, Info model, Tombol --}}
                            <div class="col-lg-5">
                                <div class="card">
                                    <div class="card-header">
                                        <h5 class="mb-0">Nilai &amp; Persetujuan</h5>
                                    </div>
                                    <div class="card-block">
                                        <form method="POST" action="{{ route('instructor.assessments.writing.approve', [$assessment, $answer]) }}" id="writing-approve-form">
                                            @csrf

                                            <div class="table-responsive">
                                                <table class="table table-sm mb-3">
                                                    <thead>
                                                        <tr>
                                                            <th>Kriteria</th>
                                                            <th class="text-center">AI</th>
                                                            <th style="width: 115px;">Instructor</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @foreach ($rubric['criteria'] as $code => $criterion)
                                                            @php
                                                                $refVal = isset($referenceEval?->criteria[$code]) ? (int) $referenceEval->criteria[$code] : null;
                                                                $curVal = $selectedCriteria[$code] ?? null;
                                                                $changed = $refVal !== null && $curVal !== null && $refVal !== $curVal;
                                                            @endphp
                                                            <tr>
                                                                <td class="align-middle">
                                                                    <div class="font-weight-bold small">{{ $criterion['label'] ?? $code }}</div>
                                                                    <div class="small text-muted">{{ $code }}</div>
                                                                </td>
                                                                <td class="text-center align-middle">
                                                                    @if ($refVal !== null)
                                                                        <span class="badge badge-light">{{ $refVal }}</span>
                                                                    @else
                                                                        <span class="text-muted">-</span>
                                                                    @endif
                                                                </td>
                                                                <td class="align-middle">
                                                                    <div class="d-flex align-items-center" style="gap: .35rem;">
                                                                        <select name="criteria[{{ $code }}]"
                                                                                class="form-control form-control-sm no-select2 js-writing-criterion"
                                                                                data-criterion="{{ $code }}"
                                                                                data-ai-value="{{ $refVal !== null ? $refVal : '' }}"
                                                                                aria-label="Nilai {{ $criterion['label'] ?? $code }}"
                                                                                required>
                                                                            <option value="">--</option>
                                                                            @for ($v = $scaleMin; $v <= $scaleMax; $v++)
                                                                                <option value="{{ $v }}" @selected($curVal === $v)>{{ $v }}</option>
                                                                            @endfor
                                                                        </select>
                                                                        <span class="small rs-wr-changed js-writing-diff"
                                                                              data-diff-for="{{ $code }}"
                                                                              title="Diubah dari nilai AI"
                                                                              @if (! $changed) hidden @endif>*</span>
                                                                    </div>
                                                                </td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>

                                            <div class="p-2 mb-3 rounded bg-light border d-flex justify-content-between align-items-center">
                                                <span class="font-weight-bold">{{ $scoreUnit }}</span>
                                                <span>
                                                    @if ($refScore !== null)
                                                        <span class="text-muted mr-1">AI {{ $refScore }} -&gt;</span>
                                                    @endif
                                                    <strong id="writing-live-score" style="font-size: 1.15rem;">{{ $liveScoreText }}</strong>
                                                </span>
                                            </div>

                                            <div class="form-group">
                                                <label for="writing-feedback" class="font-weight-bold small">Feedback untuk siswa</label>
                                                <textarea id="writing-feedback"
                                                          name="feedback"
                                                          rows="5"
                                                          maxlength="5000"
                                                          class="form-control form-control-sm"
                                                          placeholder="Tulis umpan balik untuk siswa...">{{ $feedbackText }}</textarea>
                                            </div>

                                            <div class="small text-muted mb-3">
                                                @if ($aiDoneEval)
                                                    model: {{ $aiDoneEval->model ?: ($aiDoneEval->provider ?: '-') }}
                                                    | rubrik {{ $aiDoneEval->rubric_version ?: $rubric['version'] }}
                                                    | prompt {{ $aiDoneEval->prompt_version ?: '-' }}
                                                @elseif ($ruleEval)
                                                    sumber: aturan server | rubrik {{ $ruleEval->rubric_version ?: $rubric['version'] }}
                                                @else
                                                    rubrik {{ $rubric['version'] ?? 'v1' }} (belum ada hasil AI)
                                                @endif
                                            </div>

                                            <div class="d-flex flex-wrap justify-content-between align-items-center" style="gap: .5rem;">
                                                <button type="submit" form="writing-retry-ai-form" class="btn btn-outline-secondary btn-sm">
                                                    Nilai ulang AI
                                                </button>
                                                <button type="submit" class="btn btn-primary btn-sm">
                                                    Setujui
                                                </button>
                                            </div>
                                        </form>

                                        <form id="writing-retry-ai-form" method="POST" action="{{ route('instructor.assessments.writing.retry_ai', [$assessment, $answer]) }}">
                                            @csrf
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/assessment-writing-review.js') }}"></script>
@endpush
