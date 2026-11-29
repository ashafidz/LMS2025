@extends('layouts.app-layout')

@section('content')
<div class="pcoded-content rs-page-form">
    <x-dash.page-head :crumbs="[['__home', route('instructor.dashboard')], ['Bank Soal Assessment', route('instructor.assessment-bank.topics.index')], ['Edit Topik', null]]">
        <x-slot:title>Edit Topik Assessment</x-slot:title>
        <x-slot:subtitle>Ubah nama atau deskripsi topik.</x-slot:subtitle>
    </x-dash.page-head>

    <div class="pcoded-inner-content">
        <div class="main-body"><div class="page-wrapper"><div class="page-body"><div class="row">
            <div class="col-sm-12">
                <div class="card">
                    <div class="card-header"><h5>Detail Topik</h5></div>
                    <div class="card-block">
                        @if ($errors->any())
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        <form action="{{ route('instructor.assessment-bank.topics.update', $topic) }}" method="POST" class="rs-form">
                            @csrf
                            @method('PUT')
                            <div class="form-group row">
                                <label class="col-sm-2 col-form-label" for="name">Nama Topik</label>
                                <div class="col-sm-10">
                                    <input type="text" name="name" id="name" class="form-control" value="{{ old('name', $topic->name) }}" required maxlength="255">
                                </div>
                            </div>
                            <div class="form-group row">
                                <label class="col-sm-2 col-form-label" for="description">Deskripsi (Opsional)</label>
                                <div class="col-sm-10">
                                    <textarea name="description" id="description" class="form-control" rows="3">{{ old('description', $topic->description) }}</textarea>
                                </div>
                            </div>
                            <div class="rs-form-actions">
                                <a href="{{ route('instructor.assessment-bank.topics.index') }}" class="btn btn-secondary">Batal</a>
                                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div></div></div></div>
    </div>
</div>
@endsection
