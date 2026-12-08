@extends('layouts.app-layout')

@section('content')
<div class="pcoded-content">
    <x-dash.page-head :crumbs="[['__home', route('instructor.dashboard')], ['Bank Soal Assessment', null]]">
        <x-slot:title>Bank Soal Assessment</x-slot:title>
        <x-slot:subtitle>Topik soal untuk assessment IELTS, TOEFL dan TOEIC. Terpisah dari Bank Soal Kuis.</x-slot:subtitle>
    </x-dash.page-head>

    <div class="pcoded-inner-content">
        <div class="main-body">
            <div class="page-wrapper">
                <div class="page-body">
                    <div class="row">
                        <div class="col-sm-12">
                            <div class="card">
                                <div class="card-header">
                                    <h5>Daftar Topik</h5>
                                    <span>Topik di sini hanya milik Anda dan hanya dipakai di lesson Assessment.</span>
                                    <div class="card-header-right">
                                        <a href="{{ route('instructor.assessment-bank.topics.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg text-white"></i>Buat Topik Baru</a>
                                    </div>
                                </div>
                                <div class="card-block">
                                    @if (session('error'))
                                        <div class="alert alert-danger">{{ session('error') }}</div>
                                    @endif

                                    <x-dash.list-toolbar placeholder="Cari nama atau deskripsi topik..." label="Cari topik" />

                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Nama Topik</th>
                                                    <th>Jumlah Kelompok Soal</th>
                                                    <th>Status</th>
                                                    <th class="text-center">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @forelse ($topics as $topic)
                                                    <tr>
                                                        <td>
                                                            <a href="{{ route('instructor.assessment-bank.bundles.index', $topic) }}"><strong>{{ $topic->name }}</strong></a>
                                                            <p class="text-muted mb-0">{{ Str::limit($topic->description, 70) }}</p>
                                                        </td>
                                                        <td>{{ $topic->bundles_count }} kelompok</td>
                                                        <td>
                                                            @if ($topic->is_locked)
                                                                <span class="badge bg-danger"><i class="fa fa-lock"></i> Dipakai assessment aktif</span>
                                                            @else
                                                                <span class="badge bg-success"><i class="fa fa-unlock"></i> Dapat diedit</span>
                                                            @endif
                                                        </td>
                                                        <td class="text-center">
                                                            <a href="{{ route('instructor.assessment-bank.bundles.index', $topic) }}" class="btn btn-primary btn-sm" title="Kelola bundle soal"><i class="fa fa-list text-white"></i></a>
                                                            <a href="{{ route('instructor.assessment-bank.topics.edit', $topic) }}" class="btn btn-secondary btn-sm" title="Edit topik"><i class="fa fa-pencil"></i></a>
                                                            <form action="{{ route('instructor.assessment-bank.topics.destroy', $topic) }}" method="POST" class="d-inline" data-confirm="Apakah Anda yakin ingin menghapus topik ini?" data-confirm-danger data-confirm-ok="Ya, hapus">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit"
                                                                        class="btn btn-outline-danger btn-sm {{ $topic->is_locked ? 'disabled' : '' }}"
                                                                        {{ $topic->is_locked ? 'disabled' : '' }} title="Hapus topik">
                                                                    <i class="fa fa-trash"></i>
                                                                </button>
                                                            </form>
                                                        </td>
                                                    </tr>
                                                @empty
                                                    <tr>
                                                        <td colspan="4" class="text-center">{{ request()->filled('search') ? 'Tidak ada topik yang cocok dengan pencarian.' : 'Belum ada topik assessment.' }}</td>
                                                    </tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                    <x-dash.pagination :items="$topics" />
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
