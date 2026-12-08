@extends('layouts.app-layout')

@section('content')
    <div class="pcoded-content rs-page-form">
        <x-dash.page-head :crumbs="[['__home', route('instructor.dashboard')], ['Modul', route('instructor.courses.modules.index', $lesson->module->course)], [(Str::limit($lesson->module->title, 20)), route('instructor.modules.lessons.index', $lesson->module)], ['Edit Assessment', null]]">
            <x-slot:context>Kursus: {{ $lesson->module->course->title }}  >  Modul: {{ $lesson->module->title }}</x-slot:context>
            <x-slot:title>Edit Pelajaran</x-slot:title>
            <x-slot:subtitle>Tipe: Assessment</x-slot:subtitle>
        </x-dash.page-head>
        <div class="pcoded-inner-content">
            <div class="main-body">
                <div class="page-wrapper">
                    <div class="page-body">
                        <div class="row">
                            <div class="col-sm-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h5>Edit Detail Assessment</h5>
                                        <div class="card-header-right">
                                            <a href="{{ route('instructor.assessments.manage', $lesson->lessonable) }}" class="btn btn-outline-primary btn-sm">
                                                <i class="fa fa-pencil-square"></i> Kelola Soal
                                            </a>
                                        </div>
                                    </div>
                                    <div class="card-block">
                                        <form action="{{ route('instructor.lessons.update', $lesson) }}" method="POST" class="rs-form">
                                            @csrf
                                            @method('PUT')
                                            @include('instructor.lessons.partials._form-errors')

                                            @include('instructor.lessons.partials._assessment-fields', ['assessment' => $lesson->lessonable])

                                            <div class="rs-form-actions">
                                                <a href="{{ route('instructor.modules.lessons.index', $lesson->module) }}" class="btn btn-secondary">Batal</a>
                                                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                                            </div>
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
    <script src="{{ asset('js/assessment-lesson-form.js') }}"></script>
@endpush
