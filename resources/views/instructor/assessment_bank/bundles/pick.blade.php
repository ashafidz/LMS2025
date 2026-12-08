@extends('layouts.app-layout')

@php
    use App\Services\Assessment\Catalog;

    $step = $exam === null ? 1 : ($section === null ? 2 : 3);
@endphp

@push('styles')
    @include('student.assessments.partials._styles')
@endpush

@section('content')
<div class="pcoded-content">
    <x-dash.page-head :crumbs="[
        ['__home', route('instructor.dashboard')],
        ['Bank Soal Assessment', route('instructor.assessment-bank.topics.index')],
        [$topic->name, route('instructor.assessment-bank.bundles.index', $topic)],
        ['Buat Bundle', null],
    ]">
        <x-slot:title>Buat Bundle</x-slot:title>
        <x-slot:subtitle>Langkah {{ $step }} dari 3: {{ ['', 'pilih ujian', 'pilih section', 'pilih tipe soal'][$step] }}</x-slot:subtitle>
    </x-dash.page-head>

    <div class="pcoded-inner-content">
        <div class="main-body"><div class="page-wrapper"><div class="page-body"><div class="row">
            <div class="col-sm-12">
                <div class="card">
                    <div class="card-header">
                        <h5>
                            @if ($step === 1)
                                Pilih ujian
                            @elseif ($step === 2)
                                {{ Catalog::examLabel($exam) }}: pilih section
                            @else
                                {{ Catalog::examLabel($exam) }} . {{ Catalog::sectionLabel($section) }}: pilih tipe soal
                            @endif
                        </h5>
                        @if ($step > 1)
                            <div class="card-header-right">
                                <a href="{{ route('instructor.assessment-bank.bundles.create', $step === 2 ? [$topic] : [$topic, 'exam' => $exam]) }}" class="btn btn-secondary btn-sm">Kembali</a>
                            </div>
                        @endif
                    </div>
                    <div class="card-block">
                        @php
                            $wizardSteps = [
                                1 => [
                                    'label' => 'Pilih Ujian',
                                    'value' => $exam !== null ? Catalog::examLabel($exam) : null,
                                    'url' => route('instructor.assessment-bank.bundles.create', [$topic]),
                                ],
                                2 => [
                                    'label' => 'Pilih Section',
                                    'value' => $section !== null ? Catalog::sectionLabel($section) : null,
                                    'url' => $exam !== null ? route('instructor.assessment-bank.bundles.create', [$topic, 'exam' => $exam]) : null,
                                ],
                                3 => [
                                    'label' => 'Pilih Tipe Soal',
                                    'value' => null,
                                    'url' => null,
                                ],
                            ];
                        @endphp
                        <nav aria-label="Tahapan buat bundle" class="mb-4">
                            <ol class="list-unstyled d-flex flex-wrap align-items-center mb-0 p-2 rounded border bg-light" style="gap: .5rem .75rem;">
                                @foreach ($wizardSteps as $num => $meta)
                                    @php
                                        $isDone = $num < $step;
                                        $isCurrent = $num === $step;
                                    @endphp
                                    <li class="d-flex align-items-center" style="gap: .4rem;" @if ($isCurrent) aria-current="step" @endif>
                                        <span class="badge rounded-pill {{ $isCurrent ? 'badge-primary' : ($isDone ? 'badge-success' : 'badge-secondary') }}" style="min-width: 1.5rem;">
                                            @if ($isDone)
                                                <i class="fa fa-check" aria-hidden="true"></i>
                                            @else
                                                {{ $num }}
                                            @endif
                                        </span>
                                        @if ($isDone && $meta['url'])
                                            <a href="{{ $meta['url'] }}" class="small font-weight-bold text-dark">
                                                {{ $meta['label'] }}@if ($meta['value']): <span class="text-primary">{{ $meta['value'] }}</span>@endif
                                            </a>
                                        @elseif ($isCurrent)
                                            <span class="small font-weight-bold text-primary">{{ $meta['label'] }}</span>
                                        @else
                                            <span class="small text-muted">{{ $meta['label'] }}</span>
                                        @endif
                                    </li>
                                    @if (! $loop->last)
                                        <li class="text-muted small" aria-hidden="true">/</li>
                                    @endif
                                @endforeach
                            </ol>
                        </nav>

                        @if ($step === 1)
                            <div class="list-group">
                                @foreach (Catalog::editorExams() as $option)
                                    <a href="{{ route('instructor.assessment-bank.bundles.create', [$topic, 'exam' => $option]) }}" class="list-group-item list-group-item-action">
                                        <strong>{{ Catalog::examLabel($option) }}</strong>
                                        @if ($option === Catalog::EXAM_CUSTOM)
                                            <small class="d-block text-muted">Susunan bebas; semua tipe soal bisa dipakai.</small>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        @elseif ($step === 2)
                            <div class="list-group">
                                @foreach (Catalog::editorSections($exam) as $option)
                                    <a href="{{ route('instructor.assessment-bank.bundles.create', [$topic, 'exam' => $exam, 'section' => $option]) }}" class="list-group-item list-group-item-action">
                                        <strong>{{ Catalog::sectionLabel($option) }}</strong>
                                    </a>
                                @endforeach
                            </div>
                        @else
                            <div class="list-group">
                                @foreach ($types as $key => $type)
                                    <div class="list-group-item">
                                        <div class="d-flex justify-content-between align-items-start" style="gap: 1rem">
                                            <div>
                                                <strong>{{ $type['name'] }}</strong>
                                                <p class="mb-1 text-muted">{{ $type['description'] }}</p>
                                                <a href="{{ $type['source_url'] }}" target="_blank" rel="noopener"><small>Sumber resmi</small></a>
                                            </div>
                                            <a href="{{ route('instructor.assessment-bank.bundles.create', [$topic, 'exam' => $exam, 'section' => $section, 'type' => $key]) }}" class="btn btn-primary btn-sm">Pilih</a>
                                        </div>
                                        <details class="mt-2">
                                            <summary class="small">Lihat contoh tampilan siswa</summary>
                                            <div class="mt-2">
                                                @include('student.assessments.partials._bundle', ['bundle' => \App\Services\Assessment\BundleView::sample($type), 'isExam' => false])
                                            </div>
                                        </details>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div></div></div></div>
    </div>
</div>
@endsection
