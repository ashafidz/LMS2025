@extends('layouts.app-layout')

@section('title', 'Pratinjau: '.$assessment->title)

{{-- Pratinjau seluruh Assessment (Run 9b): urutan part dan nomor akhir, tampilan siswa, tanpa menyimpan. --}}

@include('instructor.assessments.preview._assets')

@section('content')
    @php $course = $assessment->lesson?->module?->course; @endphp
    <div class="pcoded-content">
        <x-dash.page-head :crumbs="[
            ['__home', route('instructor.dashboard')],
            ['Kursus', route('instructor.courses.index')],
            [$course?->title ?? 'Kursus', null],
            ['Kelola Soal', route('instructor.assessments.manage', $assessment)],
            ['Pratinjau', null],
        ]">
            <x-slot:title>Pratinjau Assessment</x-slot:title>
            <x-slot:subtitle>{{ $assessment->title }} . Profil: {{ $profile['label'] ?? $assessment->profile_key }} . {{ \App\Models\Assessment::KIND_LABELS[$assessment->kind] ?? $assessment->kind }}</x-slot:subtitle>
        </x-dash.page-head>

        <div class="pcoded-inner-content">
            <div class="main-body">
                <div class="page-wrapper">
                    <div class="page-body">
                        <div class="card">
                            <div class="card-body">
                                {!! $panel !!}
                            </div>
                        </div>
                        <a href="{{ route('instructor.assessments.manage', $assessment) }}" class="btn btn-secondary mb-4">Kembali ke Kelola Soal</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
