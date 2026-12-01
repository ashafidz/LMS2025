@extends('layouts.app-layout')

@section('content')
    <div class="pcoded-content rs-page-form">
        <x-dash.page-head :crumbs="[['__home', route('instructor.dashboard')], [\Illuminate\Support\Str::limit($module->course->title, 30), route('instructor.courses.modules.index', $module->course)], [(Str::limit($module->title, 20)), route('instructor.modules.lessons.index', $module)], ['Buat Assessment', null]]">
            <x-slot:context>Kursus: {{ $module->course->title }}  >  Modul: {{ $module->title }}</x-slot:context>
            <x-slot:title>Buat Pelajaran Baru</x-slot:title>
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
                                        <h5>Detail Assessment</h5>
                                        <span>Setelah Assessment dibuat, pasang bundle soal dari Bank Soal Assessment di halaman Kelola Soal.</span>
                                    </div>
                                    <div class="card-block">
                                        <form action="{{ route('instructor.modules.lessons.store', $module) }}" method="POST" data-lesson-submit="true" class="rs-form">
                                            @csrf
                                            @include('instructor.lessons.partials._form-errors')
                                            <input type="hidden" name="lesson_type" value="assessment">

                                            @include('instructor.lessons.partials._assessment-fields', ['assessment' => null])

                                            <div class="rs-form-actions">
                                                <a href="{{ route('instructor.modules.lessons.index', $module) }}" class="btn btn-secondary">Batal</a>
                                                <button type="submit" class="btn btn-primary js-lesson-submit-btn">
                                                    <span class="js-lesson-submit-text">Simpan & Lanjutkan</span>
                                                    <span class="spinner-border spinner-border-sm ms-2 d-none js-lesson-submit-spinner" role="status" aria-hidden="true"></span>
                                                </button>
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
