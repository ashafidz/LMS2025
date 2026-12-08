@php($interactive = (bool) ($interactive ?? false))
<style>
    .rs-wr-essay {
        white-space: normal;
        line-height: 1.7;
        font-size: 0.96rem;
        background: #fcfcfd;
        border: 1px solid #e5e7eb;
        border-radius: 0.375rem;
        padding: 0.95rem 1rem;
        overflow-wrap: anywhere;
    }
    .rs-wr-mark {
        background: #fef08a;
        color: inherit;
        padding: 0.05rem 0.2rem;
        border-radius: 0.2rem;
        border-bottom: 2px solid #ca8a04;
        @if ($interactive)
            cursor: pointer;
        @endif
    }
    @if ($interactive)
        .rs-wr-corr-item.is-active {
            background: #fefce8;
            border-color: #eab308;
        }
        .rs-wr-changed {
            color: #b45309;
            font-weight: 600;
        }
    @endif
</style>
