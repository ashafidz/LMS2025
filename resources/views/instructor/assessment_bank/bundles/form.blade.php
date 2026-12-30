@extends('layouts.app-layout')

@include('instructor.assessments.preview._assets')

@php
    use App\Services\Assessment\AudioUploads;
    use App\Services\Assessment\Catalog;
    use App\Services\Assessment\ImageUploads;

    $isEdit = $bundle !== null;
    $mechanism = $row['mechanism'];
    $builder = Catalog::builderOf($row);
    $hasPassage = in_array($row['stimulus'], ['passage', 'passage_image'], true);
    $needsJodit = $hasPassage || $builder === 'inline_gaps' || $mechanism === 'writing';
    $settings = $bundle?->settings ?? $row['default_settings'];
    $taskKind = $settings['task_kind'] ?? ($row['default_settings']['task_kind'] ?? null);
    $hasImage = in_array($row['stimulus'], ['image', 'audio_image', 'passage_image'], true);
    $hasAudio = in_array($row['stimulus'], ['audio', 'audio_image'], true);
    $typeLabel = Catalog::label($exam, $section, $row['key']);
    $stagedAudioToken = old('audio_token');
    $stagedAudioMeta = is_string($stagedAudioToken) && $stagedAudioToken !== ''
        ? AudioUploads::metaForToken((int) auth()->id(), $stagedAudioToken)
        : null;
    $stagedImageToken = old('image_token');
    $stagedImageMeta = is_string($stagedImageToken) && $stagedImageToken !== ''
        ? ImageUploads::metaForToken((int) auth()->id(), $stagedImageToken)
        : null;
@endphp

@if ($builder !== null)
    @push('styles')
        <style>
            .rs-gap-chip { display: inline-block; padding: 1px 8px; margin: 0 2px; border-radius: 4px; background: #e0f2fe; border: 1px solid #0284c7; color: #0369a1; font-weight: 700; font-size: .88em; user-select: none; }
            .rs-builder-table th, .rs-builder-table td { vertical-align: top; min-width: 150px; }
            .rs-builder-table .rs-builder-row-ctrl { min-width: 118px; width: 118px; background: #f8fafc; }
            .rs-builder-table .rs-builder-header-row td { background: #eef2f7; }
            .rs-builder-cell { min-height: 58px; resize: vertical; font-size: .9rem; }
            .rs-builder-flow-arrow { display: flex; justify-content: center; padding: 4px 0; color: #64748b; }
            .rs-pin-editor { text-align: center; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 6px; padding: 12px; }
            .rs-pin-canvas { position: relative; display: inline-block; max-width: 100%; line-height: 0; user-select: none; touch-action: none; cursor: crosshair; }
            .rs-pin-canvas.is-locked { cursor: default; }
            .rs-pin-canvas img { display: block; max-width: 100%; max-height: 460px; height: auto; pointer-events: none; }
            .rs-pin-marker { position: absolute; transform: translate(-50%, -50%); min-width: 28px; height: 28px; padding: 0 6px; border-radius: 999px; border: 2px solid #fff; background: #2563eb; color: #fff; font-weight: 700; font-size: .82rem; line-height: 24px; text-align: center; box-shadow: 0 2px 6px rgba(15, 23, 42, .35); cursor: grab; z-index: 2; }
            .rs-pin-marker.is-dragging { cursor: grabbing; background: #1d4ed8; transform: translate(-50%, -50%) scale(1.12); z-index: 4; }
            .rs-pin-canvas.is-locked .rs-pin-marker { cursor: default; }
        </style>
    @endpush
@endif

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
                            @foreach (array_unique($errors->all()) as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item"><a href="#" class="nav-link active" role="tab" aria-selected="true" data-editor-tab="edit">Edit</a></li>
                    <li class="nav-item"><a href="#" class="nav-link" role="tab" aria-selected="false" data-editor-tab="preview">Pratinjau</a></li>
                </ul>
                <div id="bundle-preview-pane" class="card card-body mb-3" hidden></div>

                <form id="assessment-bundle-form" class="rs-form" method="POST" enctype="multipart/form-data"
                      action="{{ $isEdit ? route('instructor.assessment-bank.bundles.update', $bundle) : route('instructor.assessment-bank.bundles.store', $topic) }}"
                      data-preview-url="{{ route('instructor.assessment-bank.bundles.preview', $topic) }}"
                      @if ($isEdit)
                          data-preview-show-url="{{ route('instructor.assessment-bank.bundles.preview.show', $bundle) }}"
                          data-bundle-id="{{ $bundle->id }}" data-exam="{{ $exam }}" data-section="{{ $section }}" data-catalog-key="{{ $row['key'] }}"
                      @endif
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
                            <div class="form-group mb-0">
                                <label for="settings_start_number">Mulai nomor dari (opsional)</label>
                                <input type="number" name="settings[start_number]" id="settings_start_number" class="form-control" style="max-width: 12rem" min="1" max="999"
                                       placeholder="Otomatis (lanjut)"
                                       value="{{ old('settings.start_number', $settings['start_number'] ?? '') }}" @disabled($locked)>
                                <small class="form-text text-muted">Kosongkan agar nomor otomatis melanjutkan paket sebelumnya (atau mulai dari 1). Isi mis. 6 untuk potongan soal nomor 6-10, atau 1 untuk mengulang penomoran di section baru.</small>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><h5>Stimulus</h5></div>
                        <div class="card-block">
                            @if ($hasPassage)
                                <div class="form-group">
                                    <label for="passage">Teks bacaan</label>
                                    <textarea name="passage" id="passage" data-assessment-rich="passage" class="form-control" rows="12" @disabled($locked)>{{ old('passage', $bundle?->passage) }}</textarea>
                                    <small class="form-text text-muted">Maksimal 1 MB. Gambar diunggah lewat tombol gambar di editor.</small>
                                </div>
                            @endif

                            @if ($hasAudio)
                                <div class="form-group" data-audio-upload
                                     data-start-url="{{ route('instructor.assessment-audio.uploads.store') }}"
                                     data-chunk-url="{{ route('instructor.assessment-audio.uploads.chunks.store', ['upload' => '00000000-0000-0000-0000-000000000000', 'index' => 0]) }}"
                                     data-complete-url="{{ route('instructor.assessment-audio.uploads.complete', ['upload' => '00000000-0000-0000-0000-000000000000']) }}">
                                    <label for="audio_file">Audio</label>
                                    @if ($bundle?->audio_path)
                                        <div class="mb-2">
                                            <audio controls preload="none" src="{{ route('instructor.assessment-bank.bundles.audio', $bundle) }}" style="width: 100%"></audio>
                                            @if ($bundle->audio_duration_sec)
                                                <small class="form-text text-muted">Durasi: {{ intdiv($bundle->audio_duration_sec, 60) }}:{{ str_pad((string) ($bundle->audio_duration_sec % 60), 2, '0', STR_PAD_LEFT) }}</small>
                                            @endif
                                        </div>
                                        @unless ($locked)
                                            <div class="form-check mb-2">
                                                <input type="checkbox" name="remove_audio" value="1" id="remove_audio" class="form-check-input">
                                                <label for="remove_audio" class="form-check-label">Hapus audio ini</label>
                                            </div>
                                        @endunless
                                    @endif

                                    @if ($locked)
                                        @unless ($bundle?->audio_path)
                                            <p class="text-muted mb-0">Bundle ini belum punya audio.</p>
                                        @endunless
                                    @else
                                        <input type="file" id="audio_file" class="form-control" accept=".mp3,.m4a,audio/mpeg,audio/mp4,audio/x-m4a">
                                        <input type="hidden" name="audio_token" value="{{ $stagedAudioMeta ? $stagedAudioToken : '' }}" data-audio-token>
                                        <input type="hidden" name="audio_duration_sec" value="{{ old('audio_duration_sec') }}" data-audio-duration>
                                        <div class="progress mt-2" style="height: 1.25rem" data-audio-progress hidden>
                                            <div class="progress-bar" role="progressbar" style="width: 0%" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">0%</div>
                                        </div>
                                        <div class="small mt-1 {{ $stagedAudioMeta ? 'text-success' : '' }}" data-audio-status aria-live="polite">
                                            @if ($stagedAudioMeta)
                                                Audio baru sudah diunggah{{ $stagedAudioMeta['name'] ? ' ('.$stagedAudioMeta['name'].')' : '' }} dan tetap tersimpan. Simpan bundle untuk memakainya.
                                            @endif
                                        </div>
                                        <button type="button" class="btn btn-outline-secondary btn-sm mt-2" data-audio-cancel hidden>Batalkan unggahan</button>
                                        <audio controls preload="metadata" class="mt-2" style="width: 100%" data-audio-preview @if ($stagedAudioMeta) src="{{ route('instructor.assessment-audio.uploads.staged', ['token' => $stagedAudioToken]) }}" @else hidden @endif></audio>
                                        <small class="form-text text-muted">MP3 atau M4A, maksimal 50 MB. File diunggah bertahap; tunggu sampai selesai sebelum menyimpan.{{ $bundle?->audio_path ? ' File baru menggantikan audio yang ada.' : '' }}</small>
                                    @endif
                                </div>
                            @endif

                            @if ($hasImage)
                                <div class="form-group" @unless ($locked) data-image-upload data-upload-url="{{ route('instructor.assessment-images.uploads.store') }}" @endunless>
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
                                    <input type="hidden" name="image_token" value="{{ $stagedImageMeta ? $stagedImageToken : '' }}" data-image-token>
                                    <div class="small mt-1 {{ $stagedImageMeta ? 'text-success' : '' }}" data-image-status aria-live="polite">
                                        @if ($stagedImageMeta)
                                            Gambar baru sudah diunggah{{ $stagedImageMeta['name'] ? ' ('.$stagedImageMeta['name'].')' : '' }} dan tetap tersimpan. Simpan bundle untuk memakainya.
                                        @endif
                                    </div>
                                    <div class="mt-2" data-image-preview-wrap @unless ($stagedImageMeta) hidden @endunless>
                                        <img data-image-preview alt="Pratinjau gambar baru" style="max-width: 100%; max-height: 320px;"
                                             @if ($stagedImageMeta) src="{{ route('instructor.assessment-images.uploads.staged', ['token' => $stagedImageToken]) }}" @endif>
                                    </div>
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
                        @php
                            $poolMode = old('settings.pool_mode', $settings['pool_mode'] ?? 'text');
                            $poolCount = (int) old('pool_count', count($bundle?->pool ?? []) ?: ($poolMode === 'letters' ? 8 : 3));
                            $poolCount = max(2, min(26, $poolCount));
                            $poolLabel = old('settings.pool_label', $settings['pool_label'] ?? '');
                        @endphp
                        <div class="card">
                            <div class="card-header">
                                <h5>Daftar pilihan bersama</h5>
                                <span>Semua butir memilih huruf dari daftar ini.</span>
                            </div>
                            <div class="card-block">
                                <div class="form-group">
                                    <label class="d-block">Mode pilihan</label>
                                    <div class="form-check">
                                        <input type="radio" name="settings[pool_mode]" value="text" id="pool_mode_text" class="form-check-input"
                                               @checked($poolMode !== 'letters') @disabled($locked)>
                                        <label for="pool_mode_text" class="form-check-label">Daftar pilihan dengan teks (mis. List of Terms / List of Headings)</label>
                                    </div>
                                    <div class="form-check">
                                        <input type="radio" name="settings[pool_mode]" value="letters" id="pool_mode_letters" class="form-check-input"
                                               @checked($poolMode === 'letters') @disabled($locked)>
                                        <label for="pool_mode_letters" class="form-check-label">Huruf saja (A-H, tanpa daftar teks - cocok untuk peta berhuruf atau paragraf bacaan A-G)</label>
                                    </div>
                                </div>

                                <div id="bundle-pool-letters-wrap" class="form-group" @if ($poolMode !== 'letters') hidden @endif>
                                    <label for="bundle-pool-count">Rentang huruf pilihan</label>
                                    <select name="pool_count" id="bundle-pool-count" class="form-control no-select2" style="max-width: 14rem" @disabled($locked || $poolMode !== 'letters')>
                                        @for ($n = 2; $n <= 26; $n++)
                                            <option value="{{ $n }}" @selected($poolCount === $n)>A - {{ chr(64 + $n) }} ({{ $n }} huruf)</option>
                                        @endfor
                                    </select>
                                    <small class="form-text text-muted">Kotak daftar teks tidak akan ditampilkan ke siswa; siswa langsung memilih huruf dari dropdown.</small>
                                </div>

                                <div id="bundle-pool-text-wrap" @if ($poolMode === 'letters') hidden @endif>
                                    <div class="form-group">
                                        <label for="settings_pool_label">Judul daftar pilihan (opsional)</label>
                                        <input type="text" name="settings[pool_label]" id="settings_pool_label" class="form-control" style="max-width: 22rem" maxlength="100"
                                               placeholder="List of Terms"
                                               value="{{ $poolLabel }}" @disabled($locked || $poolMode === 'letters')>
                                        <small class="form-text text-muted">Kosongkan untuk memakai judul bawaan "List of Terms". Bisa diubah mis. "List of Headings" atau "List of People".</small>
                                    </div>
                                    <div id="bundle-pool"></div>
                                </div>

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

                    @if ($mechanism === 'writing')
                        @php
                            $writingItem = old('items.0', $bundle?->items->first()?->only(['prompt', 'explanation']) ?? ['prompt' => '', 'explanation' => '']);
                            $requiredPointsList = is_array($settings['required_points'] ?? null) ? $settings['required_points'] : [];
                            $requiredPointsText = old('settings.required_points_text', implode("\n", $requiredPointsList));
                        @endphp
                        <div class="card">
                            <div class="card-header"><h5>Pengaturan Writing</h5></div>
                            <div class="card-block">
                                <div class="form-group">
                                    <label for="settings_min_words">Minimal kata</label>
                                    <input type="number" name="settings[min_words]" id="settings_min_words" class="form-control" style="max-width: 10rem" min="1" max="5000"
                                           value="{{ old('settings.min_words', $settings['min_words'] ?? '') }}" @disabled($locked)>
                                    <small class="form-text text-muted">Bawaan katalog: {{ $row['default_settings']['min_words'] ?? '-' }} kata. Ditampilkan ke siswa dan dikirim ke AI.</small>
                                </div>

                                @if ($taskKind === 'task1_academic')
                                    <div class="form-group">
                                        <label for="settings_key_points">Poin kunci gambar <span class="text-danger">*</span></label>
                                        <textarea name="settings[key_points]" id="settings_key_points" class="form-control" rows="6" maxlength="5000" required
                                                  placeholder="Jelaskan isi grafik, tabel, atau diagram secara ringkas dalam kata-kata (tren utama, angka penting, perbandingan)." @disabled($locked)>{{ old('settings.key_points', $settings['key_points'] ?? '') }}</textarea>
                                        <small class="form-text text-muted">Wajib untuk Task 1 Academic. Teks ini dikirim ke AI sebagai pengganti gambar agar AI dapat menilai ketepatan data.</small>
                                    </div>
                                @endif

                                @if ($taskKind === 'toefl_email')
                                    <div class="form-group">
                                        <label for="settings_required_points_text">Butir wajib Email (satu per baris)</label>
                                        <textarea name="settings[required_points_text]" id="settings_required_points_text" class="form-control" rows="4" maxlength="5000"
                                                  placeholder="Contoh:&#10;Explain why you are writing&#10;Ask for an extension&#10;Suggest a new deadline" @disabled($locked)>{{ $requiredPointsText }}</textarea>
                                        <small class="form-text text-muted">Dikirim ke AI sebagai daftar periksa cakupan isi email siswa.</small>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif

                    @if ($builder === 'inline_gaps')
                        @php
                            $layoutState = old('layout', $bundle?->layout);
                            $layoutTitle = is_array($layoutState) ? ($layoutState['title'] ?? '') : '';
                            $layoutBody = is_array($layoutState) ? ($layoutState['body'] ?? '') : '';
                        @endphp
                        <div class="card" id="bundle-inline-gaps-card">
                            <div class="card-header">
                                <h5>Susunan Kotak / Catatan &amp; Kunci Jawaban</h5>
                                <span>Sisipkan kotak kosong langsung di dalam teks catatan atau ringkasan.</span>
                            </div>
                            <div class="card-block">
                                <input type="hidden" name="layout[type]" value="inline_gaps">
                                <div class="form-group">
                                    <label for="layout_title">Judul kotak/catatan (opsional)</label>
                                    <input type="text" name="layout[title]" id="layout_title" class="form-control" maxlength="255"
                                           placeholder="contoh: Hotel Booking Form"
                                           value="{{ $layoutTitle }}" @disabled($locked)>
                                </div>
                                <div class="form-group">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between mb-2" style="gap: .5rem">
                                        <label for="layout_body" class="mb-0">Teks kotak/catatan</label>
                                        <button type="button" id="builder-insert-gap" class="btn btn-outline-primary btn-sm" @disabled($locked)>+ Sisip Kotak Kosong</button>
                                    </div>
                                    <textarea name="layout[body]" id="layout_body" class="form-control" rows="10" @disabled($locked)>{{ $layoutBody }}</textarea>
                                    <small class="form-text text-muted">Letakkan kursor di posisi celah lalu klik "+ Sisip Kotak Kosong". Nomor celah diperbarui otomatis sesuai urutan baca.</small>
                                </div>
                                <hr>
                                <h6 class="mb-3">Kunci Jawaban &amp; Pembahasan</h6>
                                <div id="builder-gap-keys"></div>
                            </div>
                        </div>
                    @elseif ($builder === 'table')
                        @php
                            $layoutState = old('layout', $bundle?->layout);
                            $layoutTitle = is_array($layoutState) ? ($layoutState['title'] ?? '') : '';
                            $layoutHasHeader = is_array($layoutState) && array_key_exists('has_header', $layoutState)
                                ? (bool) $layoutState['has_header']
                                : true;
                        @endphp
                        <div class="card" id="bundle-table-card">
                            <div class="card-header">
                                <h5>Susunan Tabel &amp; Kunci Jawaban</h5>
                                <span>Isi teks sel tabel lalu sisipkan kotak kosong di posisi jawaban siswa.</span>
                            </div>
                            <div class="card-block">
                                <input type="hidden" name="layout[type]" value="table">
                                <div class="form-group">
                                    <label for="layout_title">Judul tabel (opsional)</label>
                                    <input type="text" name="layout[title]" id="layout_title" class="form-control" maxlength="255"
                                           placeholder="contoh: Community Centre Schedule"
                                           value="{{ $layoutTitle }}" @disabled($locked)>
                                </div>
                                <div class="form-check mb-3">
                                    <input type="hidden" name="layout[has_header]" value="0" @disabled($locked)>
                                    <input type="checkbox" name="layout[has_header]" value="1" id="layout_has_header" class="form-check-input"
                                           @checked($layoutHasHeader) @disabled($locked)>
                                    <label for="layout_has_header" class="form-check-label">Baris pertama adalah header kolom</label>
                                </div>
                                <div class="d-flex flex-wrap align-items-center mb-2" style="gap: .5rem">
                                    <button type="button" id="builder-table-add-row" class="btn btn-outline-secondary btn-sm" @disabled($locked)>+ Baris</button>
                                    <button type="button" id="builder-table-add-col" class="btn btn-outline-secondary btn-sm" @disabled($locked)>+ Kolom</button>
                                    <button type="button" id="builder-table-insert-gap" class="btn btn-outline-primary btn-sm" @disabled($locked)>+ Sisip Kotak Kosong</button>
                                </div>
                                <div id="builder-table-grid" class="table-responsive"></div>
                                <small class="form-text text-muted">Klik sel yang diinginkan lalu tekan "+ Sisip Kotak Kosong". Maksimal 15 baris dan 8 kolom.</small>
                                <div id="builder-serialized-inputs"></div>
                                <hr>
                                <h6 class="mb-3">Kunci Jawaban &amp; Pembahasan</h6>
                                <div id="builder-gap-keys"></div>
                            </div>
                        </div>
                    @elseif ($builder === 'flowchart')
                        @php
                            $layoutState = old('layout', $bundle?->layout);
                            $layoutTitle = is_array($layoutState) ? ($layoutState['title'] ?? '') : '';
                        @endphp
                        <div class="card" id="bundle-flowchart-card">
                            <div class="card-header">
                                <h5>Susunan Diagram Alur &amp; Kunci Jawaban</h5>
                                <span>Susun tahapan proses secara berurutan dari atas ke bawah, lalu sisipkan kotak kosong di dalam isi tahap.</span>
                            </div>
                            <div class="card-block">
                                <input type="hidden" name="layout[type]" value="flowchart">
                                <div class="form-group">
                                    <label for="layout_title">Judul diagram alur (opsional)</label>
                                    <input type="text" name="layout[title]" id="layout_title" class="form-control" maxlength="255"
                                           placeholder="contoh: Paper Recycling Process"
                                           value="{{ $layoutTitle }}" @disabled($locked)>
                                </div>
                                <div id="builder-flowchart-steps"></div>
                                <button type="button" id="builder-flow-add-step" class="btn btn-outline-secondary btn-sm mt-2" @disabled($locked)>+ Tambah langkah</button>
                                <small class="form-text text-muted">Maksimal 15 langkah. Nomor celah diperbarui otomatis mengikuti urutan dari atas ke bawah.</small>
                                <div id="builder-serialized-inputs"></div>
                                <hr>
                                <h6 class="mb-3">Kunci Jawaban &amp; Pembahasan</h6>
                                <div id="builder-gap-keys"></div>
                            </div>
                        </div>
                    @elseif ($builder === 'diagram_pins')
                        <div class="card" id="bundle-diagram-pins-card">
                            <div class="card-header">
                                <h5>Pin Koordinat di Atas Gambar &amp; Kunci Jawaban</h5>
                                <span>Klik pada gambar untuk menambah pin bernomor; seret pin untuk menggeser posisinya.</span>
                            </div>
                            <div class="card-block">
                                <input type="hidden" name="layout[type]" value="diagram_pins">
                                <div class="rs-pin-editor mb-3">
                                    <p id="builder-pin-empty" class="text-muted mb-0 py-4">
                                        Pilih atau unggah gambar di bagian Stimulus di atas untuk mulai menempatkan pin soal.
                                    </p>
                                    <div id="builder-pin-canvas" class="rs-pin-canvas {{ $locked ? 'is-locked' : '' }}" hidden>
                                        <img id="builder-pin-img" src="" alt="Kanvas pin gambar diagram" draggable="false">
                                        <div id="builder-pin-layer"></div>
                                    </div>
                                </div>
                                <small class="form-text text-muted mb-3">
                                    {{ $locked
                                        ? 'Bundle terkunci: posisi pin hanya bisa dilihat.'
                                        : 'Klik di atas gambar untuk menambah pin baru (maksimal 50). Seret pin yang sudah ada untuk mengatur posisinya.' }}
                                </small>
                                <div id="builder-serialized-inputs"></div>
                                <hr>
                                <h6 class="mb-3">Daftar Pin &amp; Kunci Jawaban</h6>
                                <div id="builder-pin-list"></div>
                            </div>
                        </div>
                    @elseif ($mechanism === 'writing')
                        <div class="card">
                            <div class="card-header"><h5>Soal Writing</h5></div>
                            <div class="card-block">
                                <div class="form-group">
                                    <label for="writing_prompt">Teks soal / prompt <span class="text-danger">*</span></label>
                                    <textarea name="items[0][prompt]" id="writing_prompt" data-assessment-rich="writing_prompt" class="form-control" rows="10"
                                              placeholder="Ketik soal atau skenario writing di sini..." @disabled($locked)>{{ $writingItem['prompt'] ?? '' }}</textarea>
                                    <small class="form-text text-muted">Format HTML aman. Kalimat siswa yang menyalin persis dari soal tidak dihitung oleh server.</small>
                                </div>
                                <div class="form-group mb-0">
                                    <label for="writing_explanation">Catatan koreksi untuk instructor (opsional)</label>
                                    <textarea name="items[0][explanation]" id="writing_explanation" class="form-control" rows="3" maxlength="2000" @disabled($locked)>{{ $writingItem['explanation'] ?? '' }}</textarea>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="card">
                            <div class="card-header"><h5>Butir soal</h5></div>
                            <div class="card-block">
                                <div id="bundle-options-warning" class="alert alert-warning mb-3" hidden>
                                    {{ $formState['expectedOptionsWarning'] ?? '' }}
                                </div>
                                <div id="bundle-items"></div>
                                <button type="button" id="bundle-add-item" class="btn btn-outline-primary" @disabled($locked)>Tambah butir</button>
                            </div>
                        </div>
                    @endif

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
@if ($needsJodit)
    <link href="{{ asset('vendor/jodit/jodit.min.css') }}" rel="stylesheet">
    <script src="{{ asset('vendor/jodit/jodit.min.js') }}"></script>
    <script src="{{ asset('js/rs-image-shrink.js') }}"></script>
@endif
@if ($builder !== null)
    <script src="{{ asset('js/assessment-bundle-builders.js') }}"></script>
@endif
<script src="{{ asset('js/assessment-bundle-editor.js') }}"></script>
@if ($hasAudio && ! $locked)
    <script src="{{ asset('js/assessment-audio-upload.js') }}"></script>
@endif
@if ($hasImage && ! $locked)
    <script src="{{ asset('js/assessment-image-upload.js') }}"></script>
@endif
@endpush
