{{-- Ringkasan Assessment: profil, jenis, part + menit, kesempatan, jadwal. Dipakai kartu lesson dan halaman persiapan. --}}
@php
    $tz = auth()->user()->timezone ?: config('app.timezone');
@endphp
<ul class="list-group list-group-flush rs-assess-summary">
    <li class="list-group-item d-flex justify-content-between">
        <span>Profil</span>
        <strong>{{ $profile['label'] ?? $assessment->profile_key }}</strong>
    </li>
    <li class="list-group-item d-flex justify-content-between">
        <span>Jenis</span>
        <strong>{{ \App\Models\Assessment::KIND_LABELS[$assessment->kind] ?? $assessment->kind }}</strong>
    </li>
    @foreach ($assessment->parts as $part)
        <li class="list-group-item d-flex justify-content-between rs-assess-summary__part">
            <span>Part {{ $loop->iteration }}: {{ $part->title }}</span>
            <strong>{{ $part->time_limit_minutes ? $part->time_limit_minutes.' menit' : 'Tanpa batas waktu' }}</strong>
        </li>
    @endforeach
    <li class="list-group-item d-flex justify-content-between">
        <span>Kesempatan tersisa</span>
        <strong>{{ $attemptsLeft === null ? 'Tanpa batas' : $attemptsLeft.' dari '.$assessment->max_attempts }}</strong>
    </li>
    <li class="list-group-item d-flex justify-content-between">
        <span>Tersedia mulai</span>
        <strong>{{ $assessment->available_from ? $assessment->available_from->copy()->timezone($tz)->format('d M Y, H:i') : '-' }}</strong>
    </li>
    <li class="list-group-item d-flex justify-content-between">
        <span>Tutup pada</span>
        <strong>{{ $assessment->available_to ? $assessment->available_to->copy()->timezone($tz)->format('d M Y, H:i') : '-' }}</strong>
    </li>
</ul>
