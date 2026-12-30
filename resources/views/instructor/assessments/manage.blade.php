@extends('layouts.app-layout')

@php
    use App\Services\Assessment\Catalog;

    $course = $assessment->lesson->module->course;
    $module = $assessment->lesson->module;
    $bundleNumbers = function ($bundle) use ($numbers) {
        $ranges = $bundle->items->map(fn ($item) => $numbers[$item->id] ?? null)->filter();
        if ($ranges->isEmpty()) {
            return null;
        }
        $start = $ranges->min(fn ($r) => $r[0]);
        $end = $ranges->max(fn ($r) => $r[1]);

        return $start === $end ? "Soal $start" : "Soal $start-$end";
    };
    $mismatch = function ($bundle, $part) use ($profileExam) {
        return $bundle->section !== $part->section
            || ($profileExam !== Catalog::EXAM_CUSTOM && $bundle->exam !== $profileExam);
    };
@endphp

@include('instructor.assessments.preview._assets')

@section('content')
    <div class="pcoded-content">
        <x-dash.page-head :crumbs="[['__home', route('instructor.dashboard')], ['Kursus Saya', route('instructor.courses.index')], [\Illuminate\Support\Str::limit($course->title, 30), route('instructor.courses.modules.index', $course)], ['Daftar Pelajaran', route('instructor.modules.lessons.index', $module)], ['Kelola Soal', null]]">
            <x-slot:title>Kelola Soal Assessment</x-slot:title>
            <x-slot:subtitle>{{ $assessment->title }} . Profil: <strong>{{ $profile['label'] ?? $assessment->profile_key }}</strong></x-slot:subtitle>
        </x-dash.page-head>

        <div class="pcoded-inner-content">
            <div class="main-body">
                <div class="page-wrapper">
                    <div class="page-body" id="assessment-manage"
                        data-reorder-url="{{ $isCustom ? route('instructor.assessments.parts.reorder', $assessment) : '' }}">
                        @include('instructor.lessons.partials._form-errors', ['title' => 'Perubahan belum tersimpan.'])
                        @if (! empty($placementWarning))
                            <div class="alert alert-warning" role="alert">{{ $placementWarning }}</div>
                        @endif

                        <div class="row">
                            {{-- Kolom part --}}
                            <div class="col-lg-7">
                                <div class="card">
                                    <div class="card-header">
                                        <h5>Part</h5>
                                        <span>Seret bundle dari Bank Soal ke part, seret di dalam part untuk mengurutkan.
                                            @unless ($isCustom) Judul dan section mengikuti profil; menit boleh diubah. @endunless</span>
                                        <div class="card-header-right">
                                            <a href="{{ route('instructor.assessments.results.index', $assessment) }}" class="btn btn-outline-secondary btn-sm">Hasil Siswa</a>
                                            <a href="{{ route('instructor.assessments.writing.index', $assessment) }}" class="btn btn-outline-secondary btn-sm">Koreksi Writing</a>
                                            <a href="{{ route('instructor.assessments.preview', $assessment) }}" class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener">Pratinjau Assessment</a>
                                        </div>
                                    </div>
                                    <div class="card-block">
                                        @if ($parts->isEmpty())
                                            <p class="text-muted">Belum ada part. Tambahkan part di bawah.</p>
                                        @endif

                                        <div id="assessment-part-list">
                                            @foreach ($parts as $part)
                                                <div class="card mb-3 rs-row-card" data-part-id="{{ $part->id }}">
                                                    <div class="card-body p-3">
                                                        <div class="d-flex align-items-start justify-content-between flex-wrap" style="gap: .5rem;">
                                                            <div class="d-flex align-items-center" style="min-width: 0;">
                                                                @if ($isCustom)
                                                                    <span class="rs-drag js-part-drag mr-2" title="Tahan dan geser untuk mengubah urutan part"><i class="fa fa-bars text-muted"></i></span>
                                                                @endif
                                                                <div>
                                                                    <strong>{{ $loop->iteration }}. {{ $part->title }}</strong>
                                                                    <span class="rs-chip">{{ Catalog::sectionLabel($part->section) }}</span>
                                                                    @if ($part->audio_path)
                                                                        <span class="rs-chip">Audio bersama</span>
                                                                    @endif
                                                                    <small class="text-muted d-block">{{ $part->time_limit_minutes ? $part->time_limit_minutes.' menit' : 'Tanpa batas waktu' }}</small>
                                                                </div>
                                                            </div>
                                                            <div class="d-flex" style="gap: .25rem;">
                                                                <button type="button" class="btn btn-outline-secondary btn-sm" data-toggle="collapse" data-target="#part-edit-{{ $part->id }}" aria-expanded="false">
                                                                    <i class="fa fa-pencil"></i> Ubah
                                                                </button>
                                                                @if ($isCustom)
                                                                    <form action="{{ route('instructor.assessments.parts.destroy', [$assessment, $part]) }}" method="POST"
                                                                        data-confirm="Hapus part {{ $part->title }}? Bundle di dalamnya tetap ada di Bank Soal Assessment." data-confirm-danger data-confirm-ok="Ya, hapus">
                                                                        @csrf @method('DELETE')
                                                                        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fa fa-trash"></i></button>
                                                                    </form>
                                                                @endif
                                                            </div>
                                                        </div>

                                                        <form id="part-edit-{{ $part->id }}" class="collapse mt-3 rs-form" method="POST"
                                                            action="{{ route('instructor.assessments.parts.update', [$assessment, $part]) }}">
                                                            @csrf @method('PUT')
                                                            <div class="form-row">
                                                                @if ($isCustom)
                                                                    <div class="col-md-5 mb-2">
                                                                        <label class="small" for="part-title-{{ $part->id }}">Judul</label>
                                                                        <input type="text" id="part-title-{{ $part->id }}" name="title" class="form-control form-control-sm" maxlength="100" required value="{{ $part->title }}">
                                                                    </div>
                                                                    <div class="col-md-3 mb-2">
                                                                        <label class="small" for="part-section-{{ $part->id }}">Section</label>
                                                                        <select id="part-section-{{ $part->id }}" name="section" class="form-control form-control-sm no-select2">
                                                                            @foreach ($sections as $section)
                                                                                <option value="{{ $section }}" @selected($part->section === $section)>{{ Catalog::sectionLabel($section) }}</option>
                                                                            @endforeach
                                                                        </select>
                                                                    </div>
                                                                @endif
                                                                <div class="col-md-2 mb-2">
                                                                    <label class="small" for="part-minutes-{{ $part->id }}">Menit</label>
                                                                    <input type="number" id="part-minutes-{{ $part->id }}" name="time_limit_minutes" class="form-control form-control-sm" min="1" max="600" value="{{ $part->time_limit_minutes }}" placeholder="Bebas">
                                                                </div>
                                                                <div class="col-md-2 mb-2 d-flex align-items-end">
                                                                    <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                                                                </div>
                                                            </div>
                                                            @if ($part->section === 'listening' || $part->audio_path)
                                                                <div class="border-top pt-2 mt-2" data-audio-upload
                                                                    data-start-url="{{ route('instructor.assessment-audio.uploads.store') }}"
                                                                    data-chunk-url="{{ route('instructor.assessment-audio.uploads.chunks.store', ['upload' => '00000000-0000-0000-0000-000000000000', 'index' => 0]) }}"
                                                                    data-complete-url="{{ route('instructor.assessment-audio.uploads.complete', ['upload' => '00000000-0000-0000-0000-000000000000']) }}"
                                                                    data-audio-done-text="Audio bersama selesai diunggah. Klik Simpan untuk memakainya.">
                                                                    <label class="small font-weight-bold mb-1" for="part-audio-file-{{ $part->id }}">Audio Bersama Part (opsional)</label>
                                                                    @if ($part->audio_path)
                                                                        <div class="mb-2">
                                                                            <audio controls preload="none" src="{{ route('instructor.assessments.parts.audio', [$assessment, $part]) }}" style="width: 100%"></audio>
                                                                            @if ($part->audio_duration_sec)
                                                                                <small class="form-text text-muted">Durasi: {{ intdiv($part->audio_duration_sec, 60) }}:{{ str_pad((string) ($part->audio_duration_sec % 60), 2, '0', STR_PAD_LEFT) }}</small>
                                                                            @endif
                                                                        </div>
                                                                        <div class="form-check mb-2">
                                                                            <input type="checkbox" name="remove_audio" value="1" id="part-remove-audio-{{ $part->id }}" class="form-check-input" data-audio-remove>
                                                                            <label for="part-remove-audio-{{ $part->id }}" class="form-check-label small">Hapus audio bersama</label>
                                                                        </div>
                                                                    @endif
                                                                    <input type="file" id="part-audio-file-{{ $part->id }}" class="form-control form-control-sm" accept=".mp3,.m4a,audio/mpeg,audio/mp4,audio/x-m4a" data-audio-file>
                                                                    <input type="hidden" name="audio_token" value="" data-audio-token>
                                                                    <input type="hidden" name="audio_duration_sec" value="" data-audio-duration>
                                                                    <div class="progress mt-2" style="height: 1rem" data-audio-progress hidden>
                                                                        <div class="progress-bar" role="progressbar" style="width: 0%" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">0%</div>
                                                                    </div>
                                                                    <div class="small mt-1" data-audio-status aria-live="polite"></div>
                                                                    <button type="button" class="btn btn-outline-secondary btn-sm mt-1" data-audio-cancel hidden>Batalkan unggahan</button>
                                                                    <audio controls preload="metadata" class="mt-2" style="width: 100%" data-audio-preview hidden></audio>
                                                                    <small class="form-text text-muted">Isi bila beberapa tipe soal dalam part ini berbagi 1 rekaman audio. Saat aktif, siswa memutar 1 audio di bagian atas part (1x putar di mode Ujian) dan audio per-bundle tidak ditampilkan.</small>
                                                                </div>
                                                            @endif
                                                        </form>

                                                        @if (! empty($partNumberCollisions[$part->id]))
                                                            <div class="alert alert-warning py-2 px-3 small mt-2 mb-2" role="alert">
                                                                Nomor soal ganda di part ini: {{ implode(', ', $partNumberCollisions[$part->id]) }}.
                                                                Periksa pengaturan 'Mulai nomor dari' pada bundle terkait bila tidak disengaja.
                                                            </div>
                                                        @endif

                                                        <ul class="list-group mt-3 js-part-bundles" data-part-id="{{ $part->id }}"
                                                            data-sync-url="{{ route('instructor.assessments.parts.bundles.sync', [$assessment, $part]) }}">
                                                            @foreach ($part->bundles as $bundle)
                                                                <li class="list-group-item d-flex align-items-center justify-content-between" data-id="{{ $bundle->id }}" style="gap: .5rem;">
                                                                    <div class="d-flex align-items-center" style="min-width: 0;">
                                                                        <span class="rs-drag js-bundle-drag mr-2" title="Tahan dan geser"><i class="fa fa-bars text-muted"></i></span>
                                                                        <div style="min-width: 0;">
                                                                            <strong class="d-block text-truncate">{{ $bundle->title }}</strong>
                                                                            <small class="text-muted">{{ Catalog::label($bundle->exam, $bundle->section, $bundle->catalog_key) }} . {{ $bundle->items_count }} butir @if ($label = $bundleNumbers($bundle)) . {{ $label }} @endif</small>
                                                                            @if ($mismatch($bundle, $part))
                                                                                <span class="badge bg-warning text-dark">Tidak sesuai ujian/section part ini</span>
                                                                            @endif
                                                                        </div>
                                                                    </div>
                                                                    <div class="text-nowrap">
                                                                        <button type="button" class="btn btn-outline-secondary btn-sm" title="Pratinjau bundle" data-preview-open="{{ route('instructor.assessment-bank.bundles.preview.show', $bundle) }}" data-preview-label="{{ $bundle->title }}"><i class="fa fa-search"></i></button>
                                                                        <button type="button" class="btn btn-outline-danger btn-sm js-remove-bundle" title="Lepas dari part"><i class="fa fa-times"></i></button>
                                                                    </div>
                                                                </li>
                                                            @endforeach
                                                        </ul>
                                                        @if ($part->bundles->isEmpty())
                                                            <p class="small text-muted mt-2 mb-0 js-part-empty">Seret bundle ke sini.</p>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>

                                        @if ($isCustom)
                                            <form action="{{ route('instructor.assessments.parts.store', $assessment) }}" method="POST" class="rs-form border-top pt-3">
                                                @csrf
                                                <h6>Tambah Part</h6>
                                                <div class="form-row">
                                                    <div class="col-md-5 mb-2">
                                                        <label class="small" for="new-part-title">Judul</label>
                                                        <input type="text" id="new-part-title" name="title" class="form-control form-control-sm" maxlength="100" required placeholder="Contoh: Reading">
                                                    </div>
                                                    <div class="col-md-3 mb-2">
                                                        <label class="small" for="new-part-section">Section</label>
                                                        <select id="new-part-section" name="section" class="form-control form-control-sm no-select2">
                                                            @foreach ($sections as $section)
                                                                <option value="{{ $section }}">{{ Catalog::sectionLabel($section) }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    <div class="col-md-2 mb-2">
                                                        <label class="small" for="new-part-minutes">Menit</label>
                                                        <input type="number" id="new-part-minutes" name="time_limit_minutes" class="form-control form-control-sm" min="1" max="600" placeholder="Bebas">
                                                    </div>
                                                    <div class="col-md-2 mb-2 d-flex align-items-end">
                                                        <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Tambah</button>
                                                    </div>
                                                </div>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            {{-- Kolom Bank Soal Assessment --}}
                            <div class="col-lg-5">
                                <div class="card">
                                    <div class="card-header">
                                        <h5>Bank Soal Assessment</h5>
                                        <span>Bundle milik Anda. Seret ke part, atau pilih part tujuan lalu tekan Pasang.</span>
                                    </div>
                                    <div class="card-block">
                                        @if ($parts->isEmpty())
                                            <p class="text-muted">Tambahkan part dulu.</p>
                                        @else
                                            <form method="GET" action="{{ route('instructor.assessments.manage', $assessment) }}" class="mb-3">
                                                <div class="form-group mb-2">
                                                    <label class="small" for="bank-part">Part tujuan</label>
                                                    <select id="bank-part" name="part" class="form-control form-control-sm no-select2" onchange="this.form.submit()">
                                                        @foreach ($parts as $part)
                                                            <option value="{{ $part->id }}" @selected($target && $target->id === $part->id)>{{ $part->title }} ({{ Catalog::sectionLabel($part->section) }})</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="d-flex flex-wrap align-items-center" style="gap: .5rem;">
                                                    <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" style="max-width: 14rem;" placeholder="Cari judul bundle">
                                                    <div class="form-check mb-0">
                                                        <input class="form-check-input" type="checkbox" name="all" value="1" id="bank-all" @checked($showAll) onchange="this.form.submit()">
                                                        <label class="form-check-label small" for="bank-all">Tampilkan semua</label>
                                                    </div>
                                                    <button type="submit" class="btn btn-secondary btn-sm">Cari</button>
                                                </div>
                                                <small class="form-text text-muted">
                                                    @if ($showAll)
                                                        Semua bundle ditampilkan. Bundle yang tidak sesuai ujian atau section part tujuan diberi tanda.
                                                    @else
                                                        Hanya bundle {{ $profileExam === Catalog::EXAM_CUSTOM ? '' : Catalog::examLabel($profileExam).' ' }}section {{ Catalog::sectionLabel($target->section) }}.
                                                    @endif
                                                </small>
                                            </form>

                                            <ul class="list-group" id="assessment-bank-list" data-target-part="{{ $target?->id }}">
                                                @forelse ($bank as $bundle)
                                                    @php $used = $usedIn[$bundle->id] ?? null; @endphp
                                                    <li class="list-group-item d-flex align-items-center justify-content-between {{ $used ? 'is-used' : '' }}" data-id="{{ $bundle->id }}" style="gap: .5rem;">
                                                        <div class="d-flex align-items-center" style="min-width: 0;">
                                                            @unless ($used)
                                                                <span class="rs-drag js-bundle-drag mr-2" title="Tahan dan geser ke part"><i class="fa fa-bars text-muted"></i></span>
                                                            @endunless
                                                            <div style="min-width: 0;">
                                                                <strong class="d-block text-truncate">{{ $bundle->title }}</strong>
                                                                <small class="text-muted">{{ Catalog::label($bundle->exam, $bundle->section, $bundle->catalog_key) }} . {{ $bundle->items_count }} butir . {{ $bundle->topic->name ?? '' }}</small>
                                                                @if ($used)
                                                                    <span class="badge bg-secondary">Sudah dipakai di {{ $used }}</span>
                                                                @elseif ($target && $mismatch($bundle, $target))
                                                                    <span class="badge bg-warning text-dark">Tidak sesuai ujian/section part tujuan</span>
                                                                @endif
                                                            </div>
                                                        </div>
                                                        <div class="text-nowrap">
                                                            <button type="button" class="btn btn-outline-secondary btn-sm" title="Pratinjau bundle" data-preview-open="{{ route('instructor.assessment-bank.bundles.preview.show', $bundle) }}" data-preview-label="{{ $bundle->title }}"><i class="fa fa-search"></i></button>
                                                            @unless ($used)
                                                                <button type="button" class="btn btn-outline-primary btn-sm js-attach-bundle">Pasang</button>
                                                            @endunless
                                                        </div>
                                                    </li>
                                                @empty
                                                    <li class="list-group-item text-muted">Tidak ada bundle yang cocok.
                                                        <a href="{{ route('instructor.assessment-bank.topics.index') }}">Buka Bank Soal Assessment</a>.</li>
                                                @endforelse
                                            </ul>
                                            @if ($bankTruncated)
                                                <small class="form-text text-muted">Menampilkan {{ $bank->count() }} bundle pertama. Persempit dengan pencarian.</small>
                                            @endif
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Tabel konversi: hanya profil dengan skala (custom tidak punya). --}}
                        @if ($conversionSections !== [])
                            @php
                                $scale = $profile['score'];
                                $isPercentConversion = $assessment->isPlacement();
                            @endphp
                            <div class="card">
                                <div class="card-header">
                                    <h5>Tabel Konversi{{ $isPercentConversion ? ' (Persentase Benar)' : '' }}</h5>
                                    <span>
                                        @if ($isPercentConversion)
                                            Persentase benar (0-100%) ke nilai {{ $scale['min'] }}-{{ $scale['max'] }}, langkah {{ $scale['step'] }}.
                                            Dipakai Tes Awal untuk perkiraan kasar dari jumlah soal sedikit; section tanpa tabel tampil "belum ada data".
                                        @else
                                            Skor mentah (min-max) ke nilai {{ $scale['min'] }}-{{ $scale['max'] }}, langkah {{ $scale['step'] }}.
                                            Tidak ada tabel bawaan resmi; section tanpa tabel tampil "belum ada tabel konversi".
                                        @endif
                                    </span>
                                </div>
                                <div class="card-block">
                                    <form action="{{ route('instructor.assessments.conversion.update', $assessment) }}" method="POST" class="rs-form">
                                        @csrf @method('PUT')
                                        <div class="row">
                                            @foreach ($conversionSections as $section)
                                                @php
                                                    $sectionScale = \App\Services\Assessment\Profiles::sectionScale($scale, $section);
                                                    $storedRows = \App\Services\Assessment\ScoreEstimator::extractRows((array) ($assessment->conversion[$section] ?? []));
                                                    $rows = old("conversion.$section", $storedRows);
                                                    $rows = array_values((array) $rows);
                                                    $rows[] = ['min' => '', 'max' => '', 'value' => ''];
                                                @endphp
                                                <div class="col-lg-6 mb-3">
                                                    <h6>{{ Catalog::sectionLabel($section) }}
                                                        @if ($isPercentConversion)
                                                            <small class="text-muted">(persentase 0-100%@if (isset($scale['section_ranges'][$section])), nilai {{ $sectionScale['min'] }}-{{ $sectionScale['max'] }}@endif)</small>
                                                        @else
                                                            <small class="text-muted">(skor maks {{ rtrim(rtrim(number_format($sectionMax[$section] ?? 0, 2, '.', ''), '0'), '.') }}@if (isset($scale['section_ranges'][$section])), nilai {{ $sectionScale['min'] }}-{{ $sectionScale['max'] }}@endif)</small>
                                                        @endif
                                                    </h6>
                                                    @error("conversion.$section")
                                                        <div class="alert alert-danger py-2">{{ $message }}</div>
                                                    @enderror
                                                    <table class="table table-sm">
                                                        <thead><tr><th>{{ $isPercentConversion ? 'Min (%)' : 'Min' }}</th><th>{{ $isPercentConversion ? 'Max (%)' : 'Max' }}</th><th>Nilai</th><th></th></tr></thead>
                                                        <tbody class="js-conversion-rows" data-section="{{ $section }}" data-next="{{ count($rows) }}">
                                                            @foreach ($rows as $i => $row)
                                                                <tr>
                                                                    <td><input type="number" step="any" min="0" @if ($isPercentConversion) max="100" @endif name="conversion[{{ $section }}][{{ $i }}][min]" value="{{ $row['min'] ?? '' }}" class="form-control form-control-sm" aria-label="Min"></td>
                                                                    <td><input type="number" step="any" min="0" @if ($isPercentConversion) max="100" @endif name="conversion[{{ $section }}][{{ $i }}][max]" value="{{ $row['max'] ?? '' }}" class="form-control form-control-sm" aria-label="Max"></td>
                                                                    <td><input type="number" step="{{ $sectionScale['step'] }}" min="{{ $sectionScale['min'] }}" max="{{ $sectionScale['max'] }}" name="conversion[{{ $section }}][{{ $i }}][value]" value="{{ $row['value'] ?? '' }}" class="form-control form-control-sm" aria-label="Nilai"></td>
                                                                    <td><button type="button" class="btn btn-outline-danger btn-sm js-remove-conversion-row" title="Hapus baris"><i class="fa fa-times"></i></button></td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                    <button type="button" class="btn btn-outline-secondary btn-sm js-add-conversion-row" data-section="{{ $section }}"><i class="bi bi-plus-lg"></i> Tambah baris</button>
                                                </div>
                                            @endforeach
                                        </div>
                                        <div class="rs-form-actions">
                                            <button type="submit" class="btn btn-primary">Simpan Tabel Konversi</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <style>
        .js-part-bundles { min-height: 3rem; border: 1px dashed var(--rs-border, #dee2e6); border-radius: .25rem; }
        .js-bundle-drag, .js-part-drag { cursor: grab; }
        .sortable-ghost { opacity: .4; }
        #assessment-bank-list .is-used { opacity: .6; }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js" integrity="sha384-eeLEhtwdMwD3X9y+8P3Cn7Idl/M+w8H4uZqkgD/2eJVkWIN1yKzEj6XegJ9dL3q0" crossorigin="anonymous"></script>
    <script src="{{ asset('js/assessment-audio-upload.js') }}"></script>
    <script src="{{ asset('js/assessment-manage.js') }}"></script>
@endpush
