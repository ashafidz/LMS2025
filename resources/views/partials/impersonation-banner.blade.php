@if (! empty($impersonation))
    <div class="alert alert-warning mb-0 rounded-0 sticky-top d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 px-3"
        role="status" data-impersonation-banner style="z-index: 1080;">
        <span>
            <i class="fa fa-user-secret" aria-hidden="true"></i>
            Anda masuk sebagai <strong>{{ $impersonation['target'] }}</strong>
            (oleh {{ $impersonation['impersonator'] ?? '-' }}).
            Sisa waktu: <span data-expires="{{ $impersonation['expires_at'] }}">--:--</span>
            @if (session('error') === \App\Services\Impersonation::BLOCKED_MESSAGE)
                <br><strong>{{ \App\Services\Impersonation::BLOCKED_MESSAGE }}</strong>
            @endif
        </span>
        <form action="{{ route('impersonate.stop') }}" method="POST" class="m-0">
            @csrf
            <button type="submit" class="btn btn-sm btn-dark">Kembali ke akun saya</button>
        </form>
    </div>
    <script src="{{ asset('js/impersonation.js') }}" defer></script>
@endif
