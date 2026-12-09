{{-- Field Assessment, dipakai create-assessment dan edit-assessment. $assessment null saat membuat. --}}
@php
    $formMeta = $assessmentForm ?? [];
    $profiles = $formMeta['profiles'] ?? \App\Services\Assessment\Profiles::profiles();
    $hasAttempts = (bool) ($formMeta['hasAttempts'] ?? false);
    $kind = old('kind', $assessment->kind ?? \App\Models\Assessment::KIND_PRACTICE);
    $profileKey = old('profile_key', $assessment->profile_key ?? array_key_first($profiles));
    $writingVisibility = old('writing_visibility', $assessment->writing_visibility ?? \App\Models\Assessment::defaultWritingVisibility($kind));
    $reveal = old('reveal_answers', $assessment ? (int) $assessment->reveal_answers : 0);
    $tabDetection = old('tab_detection', $assessment ? (int) $assessment->tab_detection : 0);
    $partMinutes = old('part_minutes', $formMeta['existingPartMinutes'] ?? []);
    $profilePartsMeta = $formMeta['profilePartsMeta'] ?? [];
    $placementMinMinutes = (int) ($formMeta['placementMinMinutes'] ?? \App\Models\Assessment::PLACEMENT_MIN_MINUTES);
    $placementMaxMinutes = (int) ($formMeta['placementMaxMinutes'] ?? \App\Models\Assessment::PLACEMENT_MAX_MINUTES);
    $profilesMetaPayload = [
        'profiles' => $profilePartsMeta,
        'minutes' => $partMinutes,
        'minMinutes' => $placementMinMinutes,
        'maxMinutes' => $placementMaxMinutes,
    ];
@endphp

<div class="form-group row">
    <label class="col-sm-3 col-form-label" for="assessment_title">Judul Assessment</label>
    <div class="col-sm-9">
        <input type="text" name="title" id="assessment_title" class="form-control" maxlength="255" required
            value="{{ old('title', $assessment->title ?? '') }}" placeholder="Contoh: IELTS Academic Mock Test 1">
    </div>
</div>
<div class="form-group row">
    <label class="col-sm-3 col-form-label" for="assessment_description">Deskripsi (Opsional)</label>
    <div class="col-sm-9">
        <textarea rows="3" name="description" id="assessment_description" class="form-control" maxlength="5000"
            placeholder="Petunjuk umum untuk siswa...">{{ old('description', $assessment->description ?? '') }}</textarea>
    </div>
</div>

<div class="rs-form-section"><h3>Profil dan Jenis</h3></div>
<div class="form-group row">
    <label class="col-sm-3 col-form-label" for="profile_key">Profil Ujian</label>
    <div class="col-sm-9">
        @if ($hasAttempts)
            <input type="hidden" name="profile_key" value="{{ $assessment->profile_key }}">
        @endif
        <select name="profile_key" id="profile_key" class="form-control" required @disabled($hasAttempts)>
            @foreach ($profiles as $key => $profile)
                <option value="{{ $key }}" @selected($profileKey === $key)>{{ $profile['label'] }}</option>
            @endforeach
        </select>
        @if ($hasAttempts)
            <small class="form-text text-muted">Profil terkunci karena Assessment ini sudah dikerjakan siswa.</small>
        @elseif ($assessment)
            <small class="form-text text-warning">Mengganti profil menghapus part, susunan bundle, dan tabel konversi Assessment ini.</small>
        @else
            <small class="form-text text-muted">Part (Listening, Reading, Writing) dibuat otomatis dari profil. Profil Custom dimulai tanpa part.</small>
        @endif
    </div>
</div>
<div class="form-group row">
    <label class="col-sm-3 col-form-label">Jenis</label>
    <div class="col-sm-9">
        <div class="form-radio">
            <div class="radio radio-inline">
                <label><input type="radio" name="kind" value="practice" class="js-assessment-kind" @checked($kind === 'practice')><i class="helper"></i>Latihan</label>
            </div>
            <div class="radio radio-inline">
                <label><input type="radio" name="kind" value="exam" class="js-assessment-kind" @checked($kind === 'exam')><i class="helper"></i>Ujian</label>
            </div>
            <div class="radio radio-inline">
                <label><input type="radio" name="kind" value="placement" class="js-assessment-kind" @checked($kind === 'placement')><i class="helper"></i>Tes Awal</label>
            </div>
        </div>
        <small class="form-text text-muted">Tes Awal dipakai mengukur perkiraan awal (disarankan total {{ $placementMinMinutes }}-{{ $placementMaxMinutes }} menit, percobaan tanpa batas, tabel konversi berbasis persentase).</small>
    </div>
</div>
<div class="form-group row" id="placement-minutes-group" @if ($kind !== 'placement') style="display: none;" @endif>
    <label class="col-sm-3 col-form-label">Durasi Part Tes Awal (Menit)</label>
    <div class="col-sm-9">
        <div class="row" id="placement-minutes-fields">
            @foreach ($profilePartsMeta[$profileKey] ?? [] as $pPart)
                <div class="col-md-4 mb-2">
                    <label class="small" for="part_minutes_{{ $pPart['section'] }}">{{ $pPart['title'] }}</label>
                    <input type="number" name="part_minutes[{{ $pPart['section'] }}]" id="part_minutes_{{ $pPart['section'] }}"
                        class="form-control form-control-sm js-placement-minute" min="1" max="600"
                        value="{{ $partMinutes[$pPart['section']] ?? '' }}" placeholder="Menit">
                </div>
            @endforeach
        </div>
        <small class="form-text text-muted" id="placement-minutes-summary">Disarankan total durasi semua part antara {{ $placementMinMinutes }}-{{ $placementMaxMinutes }} menit (peringatan saja, tidak memblokir).</small>
        <script type="application/json" id="assessment-profiles-meta">@json($profilesMetaPayload)</script>
    </div>
</div>
<div class="form-group row">
    <label class="col-sm-3 col-form-label">Hasil Writing Tampil</label>
    <div class="col-sm-9">
        <div class="form-radio">
            <div class="radio radio-inline">
                <label><input type="radio" name="writing_visibility" value="immediate" class="js-writing-visibility" @checked($writingVisibility === 'immediate')><i class="helper"></i>Langsung</label>
            </div>
            <div class="radio radio-inline">
                <label><input type="radio" name="writing_visibility" value="after_review" class="js-writing-visibility" @checked($writingVisibility === 'after_review')><i class="helper"></i>Setelah dikoreksi instructor</label>
            </div>
        </div>
        <small class="form-text text-muted">Bawaan: Latihan & Tes Awal langsung, Ujian setelah dikoreksi.</small>
    </div>
</div>

<div class="rs-form-section"><h3>Percobaan dan Jadwal</h3></div>
<div class="form-group row">
    <label class="col-sm-3 col-form-label" for="max_attempts">Batas Pengerjaan</label>
    <div class="col-sm-9">
        <input type="number" name="max_attempts" id="max_attempts" class="form-control" min="1" max="1000"
            value="{{ $kind === 'placement' ? '' : old('max_attempts', $assessment->max_attempts ?? '') }}"
            placeholder="Kosongkan jika tanpa batas" @disabled($kind === 'placement')>
        <small class="form-text text-muted" id="max_attempts_placement_note" @if ($kind !== 'placement') style="display: none;" @endif>
            Tes Awal selalu tanpa batas percobaan agar siswa dapat melihat perkembangan skornya.
        </small>
    </div>
</div>
<div class="form-group row">
    <label class="col-sm-3 col-form-label">Jadwal Ketersediaan (Opsional)</label>
    <div class="col-sm-9">
        <div class="row">
            <div class="col-md-6">
                <label for="available_from">Mulai Tersedia Pada</label>
                <input type="datetime-local" name="available_from" id="available_from" class="form-control"
                    value="{{ old('available_from', $assessment?->available_from?->format('Y-m-d\TH:i')) }}">
            </div>
            <div class="col-md-6">
                <label for="available_to">Tersedia Hingga</label>
                <input type="datetime-local" name="available_to" id="available_to" class="form-control"
                    value="{{ old('available_to', $assessment?->available_to?->format('Y-m-d\TH:i')) }}">
            </div>
        </div>
        <small class="form-text text-muted">Kosongkan jika Assessment bisa dikerjakan kapan saja.</small>
    </div>
</div>

<div class="rs-form-section"><h3>Hasil dan Keamanan</h3></div>
<div class="form-group row">
    <label class="col-sm-3 col-form-label">Opsi</label>
    <div class="col-sm-9">
        <div class="form-check form-switch">
            <input type="hidden" name="reveal_answers" value="0">
            <input class="form-check-input" type="checkbox" name="reveal_answers" value="1" id="revealAnswers" @checked($reveal)>
            <label class="form-check-label" for="revealAnswers">Tampilkan kunci jawaban kepada siswa di halaman hasil.</label>
        </div>
        <div class="form-check form-switch">
            <input type="hidden" name="tab_detection" value="0">
            <input class="form-check-input" type="checkbox" name="tab_detection" value="1" id="tabDetection" @checked($tabDetection)>
            <label class="form-check-label" for="tabDetection">Catat saat siswa pindah tab atau jendela.</label>
        </div>
    </div>
</div>
