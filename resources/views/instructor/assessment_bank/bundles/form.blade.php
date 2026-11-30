@extends('layouts.app-layout')

@php
    use App\Services\Assessment\Catalog;

    $isEdit = $bundle !== null;
    $mechanism = $row['mechanism'];
    $settings = $bundle?->settings ?? $row['default_settings'];
    $hasImage = in_array($row['stimulus'], ['image', 'audio_image'], true);
    $hasAudio = in_array($row['stimulus'], ['audio', 'audio_image'], true);
    $typeLabel = Catalog::label($exam, $section, $row['key']);
@endphp

@section('content')
<div class="pcoded-content rs-page-form">
    <x-dash.page-head :crumbs="[
        ['__home', route('instructor.dashboard')],
        ['Bank Soal Assessment', route('instructor.assessment-bank.topics.index')],
        [$topic->name, route('instructor.assessment-bank.bundles.index', $topic)],
        [$isEdit ? 'Edit Bundle' : 'Buat Bundle', null],
    ]">
        <x-slot:title>{{ $isEdit ? 'Edit Bundle' : 'Buat Bundle' }}</x-slot:title>
        <x-slot:subtitle>{{ $typeLabel }}</x-slot:subtitle>
    </x-dash.page-head>

    <div class="pcoded-inner-content">
        <div class="main-body"><div class="page-wrapper"><div class="page-body"><div class="row">
            <div class="col-sm-12">
                @if ($locked)
                    <div class="alert alert-warning">
                        Bundle ini dipakai Assessment "{{ $locked }}" di kursus aktif, jadi tidak bisa diubah.
                        Gandakan bundle untuk membuat versi baru.
                    </div>
                @endif
                @if (session('error'))
                    <div class="alert alert-danger">{{ session('error') }}</div>
                @endif
                @if ($errors->any())
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form id="assessment-bundle-form" class="rs-form" method="POST" enctype="multipart/form-data"
                      action="{{ $isEdit ? route('instructor.assessment-bank.bundles.update', $bundle) : route('instructor.assessment-bank.bundles.store', $topic) }}"
                      data-locked="{{ $locked ? '1' : '0' }}"
                      data-image-upload-url="{{ route('instructor.question-bank.images.store') }}"
                      data-csrf="{{ csrf_token() }}">
                    @csrf
                    @if ($isEdit)
                        @method('PUT')
                    @else
                        <input type="hidden" name="exam" value="{{ $exam }}">
                        <input type="hidden" name="section" value="{{ $section }}">
                        <input type="hidden" name="catalog_key" value="{{ $row['key'] }}">
                    @endif

                    <div class="card">
                        <div class="card-header">
                            <h5>{{ $row['name'] }}</h5>
                            <span>{{ $row['description'] }}
                                <a href="{{ $row['source_url'] }}" target="_blank" rel="noopener">Sumber resmi</a></span>
                        </div>
                        <div class="card-block">
                            <div class="form-group">
                                <label for="title">Judul bundle</label>
                                <input type="text" name="title" id="title" class="form-control" maxlength="255" required
                                       value="{{ old('title', $bundle?->title ?? $row['name']) }}" @disabled($locked)>
                            </div>
                            <div class="form-group">
                                <label for="instructions">Instruksi untuk siswa</label>
                                <textarea name="instructions" id="instructions" class="form-control" rows="3" @disabled($locked)>{{ old('instructions', $isEdit ? $bundle->instructions : $row['default_instructions']) }}</textarea>
                                <small class="form-text text-muted">Terisi instruksi bawaan tipe ini. Ubah bila perlu.</small>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><h5>Stimulus</h5></div>
                        <div class="card-block">
                            @if ($row['stimulus'] === 'passage')
                                <div class="form-group">
                                    <label for="passage">Teks bacaan</label>
                                    <textarea name="passage" id="passage" data-assessment-rich="passage" class="form-control" rows="12" @disabled($locked)>{{ old('passage', $bundle?->passage) }}</textarea>
                                    <small class="form-text text-muted">Maksimal 1 MB. Gambar diunggah lewat tombol gambar di editor.</small>
                                </div>
                            @endif

                            @if ($hasAudio)
                                <div class="alert alert-info mb-3" data-audio-placeholder>
                                    Unggah audio belum tersedia di versi ini. Simpan soalnya dulu; audio bisa ditambahkan setelah fitur unggah audio aktif.
                                </div>
                            @endif

                            @if ($hasImage)
                                <div class="form-group">
                                    <label for="image">Gambar (denah, peta, atau diagram)</label>
                                    @if ($bundle?->image_path)
                                        <div class="mb-2">
                                            <img src="{{ Storage::disk('public')->url($bundle->image_path) }}" alt="Gambar stimulus" style="max-width: 100%; max-height: 320px;">
                                        </div>
                                        <div class="form-check mb-2">
                                            <input type="checkbox" name="remove_image" value="1" id="remove_image" class="form-check-input" @disabled($locked)>
                                            <label for="remove_image" class="form-check-label">Hapus gambar ini</label>
                                        </div>
                                    @endif
                                    <input type="file" name="image" id="image" class="form-control" accept="image/jpeg,image/png,image/gif" @disabled($locked)>
                                    <small class="form-text text-muted">JPG, PNG, atau GIF, maksimal 2 MB.</small>
                                </div>
                            @endif

                            @if ($row['stimulus'] === 'none')
                                <p class="text-muted mb-0">Tipe ini tidak memakai stimulus.</p>
                            @endif
                        </div>
                    </div>

                    @if ($mechanism === 'fill')
                        <div class="card">
                            <div class="card-header"><h5>Aturan isian</h5></div>
                            <div class="card-block">
                                <div class="form-group">
                                    <label for="settings_max_words">Batas kata per jawaban (opsional)</label>
                                    <input type="number" name="settings[max_words]" id="settings_max_words" class="form-control" style="max-width: 8rem" min="1" max="20"
                                           value="{{ old('settings.max_words', $settings['max_words'] ?? '') }}" @disabled($locked)>
                                    <small class="form-text text-muted">Kata berhubung strip (check-in) dihitung satu kata.</small>
                                </div>
                                <div class="form-group">
                                    <label for="settings_answer_format">Teks batas jawaban (opsional)</label>
                                    <input type="text" name="settings[answer_format]" id="settings_answer_format" class="form-control" maxlength="100"
                                           placeholder="contoh: NO MORE THAN TWO WORDS AND/OR A NUMBER"
                                           value="{{ old('settings.answer_format', $settings['answer_format'] ?? '') }}" @disabled($locked)>
                                </div>
                                <small class="text-muted">Jawaban dinilai tanpa membedakan huruf besar/kecil, spasi ganda, dan tanda baca di ujung. Ejaan British dan American ditulis sebagai kunci alternatif.</small>
                            </div>
                        </div>
                    @endif

                    @if ($mechanism === 'match')
                        <div class="card">
                            <div class="card-header">
                                <h5>Daftar pilihan bersama</h5>
                                <span>Semua butir memilih huruf dari daftar ini.</span>
                            </div>
                            <div class="card-block">
                                <div id="bundle-pool"></div>
                                <div class="form-check mt-3">
                                    <input type="hidden" name="settings[options_reusable]" value="0">
                                    <input type="checkbox" name="settings[options_reusable]" value="1" id="options_reusable" class="form-check-input"
                                           @checked(old('settings.options_reusable', $settings['options_reusable'] ?? false)) @disabled($locked)>
                                    <label for="options_reusable" class="form-check-label">Huruf boleh dipakai lebih dari sekali</label>
                                </div>
                                <div id="bundle-match-warning" class="alert alert-warning mt-3 mb-0" hidden>
                                    Daftar pilihan lebih sedikit dari jumlah butir, padahal huruf tidak boleh dipakai lebih dari sekali.
                                </div>
                            </div>
                        </div>
                    @endif

                    <div class="card">
                        <div class="card-header"><h5>Butir soal</h5></div>
                        <div class="card-block">
                            <div id="bundle-items"></div>
                            <button type="button" id="bundle-add-item" class="btn btn-outline-primary" @disabled($locked)>Tambah butir</button>
                        </div>
                    </div>

                    <div class="rs-form-actions">
                        <a href="{{ route('instructor.assessment-bank.bundles.index', $topic) }}" class="btn btn-secondary">Kembali</a>
                        @unless ($locked)
                            <button type="submit" class="btn btn-primary">Simpan Bundle</button>
                        @endunless
                    </div>
                </form>
            </div>
        </div></div></div></div>
    </div>
</div>

<script type="application/json" id="assessment-bundle-state">@json($formState)</script>
@endsection

@push('scripts')
@if ($row['stimulus'] === 'passage')
    <link href="{{ asset('vendor/jodit/jodit.min.css') }}" rel="stylesheet">
    <script src="{{ asset('vendor/jodit/jodit.min.js') }}"></script>
    <script src="{{ asset('js/rs-image-shrink.js') }}"></script>
@endif
<script src="{{ asset('js/assessment-bundle-editor.js') }}"></script>
@endpush
