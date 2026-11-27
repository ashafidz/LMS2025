@extends('layouts.app-layout')

@section('content')
@php
    $tz = auth()->user()->timezone ?: config('app.timezone');
    $reasons = ['manual' => 'Kembali manual', 'expired' => 'Waktu habis', 'logout' => 'Logout'];
@endphp
<div class="pcoded-content">
    <x-dash.page-head :crumbs="[['__home', route('superadmin.dashboard')], ['Log masuk sebagai', null]]">
        <x-slot:title>Log Masuk Sebagai User</x-slot:title>
        <x-slot:subtitle>Semua sesi "Masuk sebagai" oleh superadmin dan admin, terbaru di atas.</x-slot:subtitle>
    </x-dash.page-head>

    <div class="pcoded-inner-content">
        <div class="main-body">
            <div class="page-wrapper">
                <div class="page-body">
                    <div class="row">
                        <div class="col-sm-12">
                            <div class="card">
                                <div class="card-header">
                                    <h5>Daftar Sesi</h5>
                                </div>
                                <div class="card-block table-border-style">
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Pelaku</th>
                                                    <th>Target</th>
                                                    <th>Mulai</th>
                                                    <th>Berakhir</th>
                                                    <th>Alasan</th>
                                                    <th>IP</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @forelse ($logs as $log)
                                                    <tr>
                                                        <td>{{ $log->impersonator?->name ?? '-' }}<br><small class="text-muted">{{ $log->impersonator?->email }}</small></td>
                                                        <td>{{ $log->impersonated?->name ?? '-' }}<br><small class="text-muted">{{ $log->impersonated?->email }}</small></td>
                                                        <td>{{ $log->started_at->copy()->setTimezone($tz)->format('d M Y, H:i') }}</td>
                                                        <td>
                                                            @if ($log->ended_at)
                                                                {{ $log->ended_at->copy()->setTimezone($tz)->format('d M Y, H:i') }}
                                                            @elseif ($log->expires_at->isFuture())
                                                                <span class="badge bg-success">Masih aktif</span>
                                                            @else
                                                                <span class="badge bg-secondary">Kedaluwarsa (tidak tercatat berhenti)</span>
                                                            @endif
                                                        </td>
                                                        <td>{{ $log->end_reason ? ($reasons[$log->end_reason] ?? $log->end_reason) : '-' }}</td>
                                                        <td>{{ $log->ip_address ?? '-' }}</td>
                                                    </tr>
                                                @empty
                                                    <tr>
                                                        <td colspan="6" class="text-center">Belum ada sesi masuk sebagai user.</td>
                                                    </tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                    <x-dash.pagination :items="$logs" />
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
