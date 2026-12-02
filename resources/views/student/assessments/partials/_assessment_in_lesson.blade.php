{{-- Kartu lesson Assessment untuk siswa (getContent). Tombol Mulai ke halaman persiapan, Lanjutkan ke pengerjaan. --}}
<div class="card rs-assess-card">
    <div class="card-body">
        <h5 class="card-title">{{ $assessment->title }}</h5>
        @if ($assessment->description)
            <p class="card-text">{!! nl2br(e($assessment->description)) !!}</p>
        @endif

        @include('student.assessments.partials._summary')

        <div class="text-center mt-4">
            @if ($ongoing)
                <a href="{{ route('student.assessment.take', $ongoing) }}" class="btn btn-primary btn-md">Lanjutkan</a>
            @elseif (! $isAvailable)
                <p class="text-danger mt-2">Assessment ini tidak tersedia saat ini.</p>
            @elseif ($attemptsLeft === 0)
                <p class="text-danger mt-2">Anda telah mencapai batas maksimal pengerjaan.</p>
            @else
                <a href="{{ route('student.assessment.start', $assessment) }}" class="btn btn-primary btn-md">
                    {{ $attempts->isEmpty() ? 'Mulai' : 'Coba Lagi' }}
                </a>
            @endif
        </div>
    </div>
</div>

@if ($attempts->isNotEmpty())
    @include('student.assessments.partials._attempt_history')
@endif
