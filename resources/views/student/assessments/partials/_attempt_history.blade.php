{{-- Riwayat attempt Assessment siswa. Butuh $attempts (terbaru dulu). Skor mentah dan perkiraan; tanpa data = "-". --}}
@php
    $tz = auth()->user()->timezone ?: config('app.timezone');
@endphp
<div class="card mt-4 rs-assess-history">
    <div class="card-header">
        <h5 class="mb-0">Riwayat Pengerjaan Anda</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Mulai</th>
                        <th>Status</th>
                        <th>Skor</th>
                        <th>Perkiraan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($attempts as $row)
                        <tr>
                            <td>{{ $attempts->count() - $loop->index }}</td>
                            <td>{{ $row->started_at?->copy()->timezone($tz)->format('d M Y, H:i') ?? '-' }}</td>
                            <td>
                                @if ($row->status === \App\Models\AssessmentAttempt::STATUS_IN_PROGRESS)
                                    <span class="badge badge-warning">Sedang dikerjakan</span>
                                @else
                                    <span class="badge badge-success">Terkirim</span>
                                    @if ($row->writing_status === \App\Models\AssessmentAttempt::WRITING_PENDING)
                                        <span class="badge badge-info">Writing sedang dinilai</span>
                                    @endif
                                @endif
                            </td>
                            <td>
                                @if ($row->total_points === null)
                                    -
                                @else
                                    {{ rtrim(rtrim(number_format((float) $row->total_points, 2, ',', '.'), '0'), ',') }}
                                    / {{ rtrim(rtrim(number_format((float) $row->max_points, 2, ',', '.'), '0'), ',') }}
                                @endif
                            </td>
                            <td>{{ $row->estimated['overall'] ?? '-' }}</td>
                            <td>
                                @if ($row->status === \App\Models\AssessmentAttempt::STATUS_IN_PROGRESS)
                                    <a href="{{ route('student.assessment.take', $row) }}" class="btn btn-sm btn-primary">Lanjutkan</a>
                                @else
                                    <a href="{{ route('student.assessment.result', $row) }}" class="btn btn-sm btn-outline-primary">Lihat Hasil</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
