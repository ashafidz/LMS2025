@extends('layouts.app-layout')

@php
    use App\Services\Assessment\Catalog;
@endphp

@include('instructor.assessments.preview._assets')

@section('content')
<div class="pcoded-content">
    <x-dash.page-head :crumbs="[
        ['__home', route('instructor.dashboard')],
        ['Bank Soal Assessment', route('instructor.assessment-bank.topics.index')],
        [$topic->name, null],
    ]">
        <x-slot:title>{{ $topic->name }}</x-slot:title>
        <x-slot:subtitle>Bundle soal di topik ini. Satu bundle = satu stimulus (audio, bacaan, atau gambar) dengan butir-butirnya.</x-slot:subtitle>
    </x-dash.page-head>

    <div class="pcoded-inner-content">
        <div class="main-body">
            <div class="page-wrapper">
                <div class="page-body">
                    <div class="row">
                        <div class="col-sm-12">
                            <div class="card">
                                <div class="card-header">
                                    <h5>Daftar Bundle</h5>
                                    <div class="card-header-right">
                                        <a href="{{ route('instructor.assessment-bank.bundles.create', $topic) }}" class="btn btn-primary"><i class="bi bi-plus-lg text-white"></i>Buat Bundle</a>
                                    </div>
                                </div>
                                <div class="card-block">
                                    @if (session('error'))
                                        <div class="alert alert-danger">{{ session('error') }}</div>
                                    @endif

                                    <x-dash.list-toolbar placeholder="Cari judul bundle..." label="Cari bundle">
                                        @if ($exams->count() > 1 || $sections->count() > 1 || request()->filled('exam') || request()->filled('section'))
                                            <div class="d-flex flex-wrap align-items-center mt-2 p-2 rounded border bg-light" style="gap: .5rem .75rem;">
                                                <div class="d-flex align-items-center" style="gap: .375rem;">
                                                    <label for="bundle-filter-exam" class="mb-0 small text-muted text-nowrap">Ujian:</label>
                                                    <select id="bundle-filter-exam" name="exam" class="custom-select custom-select-sm no-select2" style="min-width: 10rem; width: auto;" aria-label="Filter ujian">
                                                        <option value="">Semua ujian</option>
                                                        @foreach ($exams as $option)
                                                            <option value="{{ $option }}" @selected(request('exam') === $option)>{{ Catalog::examLabel($option) }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="d-flex align-items-center" style="gap: .375rem;">
                                                    <label for="bundle-filter-section" class="mb-0 small text-muted text-nowrap">Section:</label>
                                                    <select id="bundle-filter-section" name="section" class="custom-select custom-select-sm no-select2" style="min-width: 10rem; width: auto;" aria-label="Filter section">
                                                        <option value="">Semua section</option>
                                                        @foreach ($sections as $option)
                                                            <option value="{{ $option }}" @selected(request('section') === $option)>{{ Catalog::sectionLabel($option) }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <button type="submit" class="btn btn-outline-primary btn-sm">Terapkan</button>
                                                @if (request()->filled('exam') || request()->filled('section'))
                                                    <a href="{{ route('instructor.assessment-bank.bundles.index', array_filter([$topic, 'search' => request('search')])) }}" class="btn btn-link btn-sm text-muted px-1">Reset filter</a>
                                                @endif
                                            </div>
                                        @endif
                                    </x-dash.list-toolbar>

                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Judul</th>
                                                    <th>Tipe</th>
                                                    <th>Butir</th>
                                                    <th>Status</th>
                                                    <th class="text-center">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @forelse ($bundles as $bundle)
                                                    <tr>
                                                        <td><strong>{{ $bundle->title }}</strong></td>
                                                        <td>{{ Catalog::label($bundle->exam, $bundle->section, $bundle->catalog_key) }}</td>
                                                        <td>{{ $bundle->items_count }}</td>
                                                        <td>
                                                            @if ($bundle->is_locked)
                                                                <span class="badge bg-danger"><i class="fa fa-lock"></i> Dipakai assessment aktif</span>
                                                            @else
                                                                <span class="badge bg-success"><i class="fa fa-unlock"></i> Dapat diedit</span>
                                                            @endif
                                                        </td>
                                                        <td class="text-center text-nowrap">
                                                            <button type="button" class="btn btn-outline-secondary btn-sm" title="Pratinjau bundle"
                                                                    data-preview-open="{{ route('instructor.assessment-bank.bundles.preview.show', $bundle) }}" data-preview-label="{{ $bundle->title }}"><i class="fa fa-search"></i> Pratinjau</button>
                                                            <a href="{{ route('instructor.assessment-bank.bundles.edit', $bundle) }}" class="btn btn-secondary btn-sm" title="{{ $bundle->is_locked ? 'Lihat bundle' : 'Edit bundle' }}"><i class="fa {{ $bundle->is_locked ? 'fa-eye' : 'fa-pencil' }}"></i></a>
                                                            <form action="{{ route('instructor.assessment-bank.bundles.duplicate', $bundle) }}" method="POST" class="d-inline">
                                                                @csrf
                                                                <button type="submit" class="btn btn-outline-primary btn-sm" title="Gandakan bundle"><i class="fa fa-copy"></i></button>
                                                            </form>
                                                            <form action="{{ route('instructor.assessment-bank.bundles.destroy', $bundle) }}" method="POST" class="d-inline" data-confirm="Apakah Anda yakin ingin menghapus bundle ini?" data-confirm-danger data-confirm-ok="Ya, hapus">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit"
                                                                        class="btn btn-outline-danger btn-sm {{ $bundle->is_locked ? 'disabled' : '' }}"
                                                                        {{ $bundle->is_locked ? 'disabled' : '' }} title="Hapus bundle">
                                                                    <i class="fa fa-trash"></i>
                                                                </button>
                                                            </form>
                                                        </td>
                                                    </tr>
                                                @empty
                                                    <tr>
                                                        <td colspan="5" class="text-center">{{ request()->hasAny(['search', 'exam', 'section']) ? 'Tidak ada bundle yang cocok.' : 'Belum ada bundle di topik ini.' }}</td>
                                                    </tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                    <x-dash.pagination :items="$bundles" />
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
