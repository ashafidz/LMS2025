{{-- Tombol "Masuk sebagai" (ADR-017). Butuh $target (User). --}}
@php
    $impersonationActor = auth()->user();
@endphp
@if (\App\Services\Impersonation::canImpersonate($impersonationActor) && \App\Services\Impersonation::canBeImpersonated($target, $impersonationActor))
    <form action="{{ route('impersonate.start', $target) }}" method="POST" class="d-inline"
        data-confirm="Masuk sebagai {{ $target->name }}? Aksi akun, keamanan dan pembayaran diblokir, dan sesi ini tercatat di log."
        data-confirm-ok="Ya, masuk">
        @csrf
        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="fa fa-user-secret" aria-hidden="true"></i> Masuk sebagai</button>
    </form>
@endif
