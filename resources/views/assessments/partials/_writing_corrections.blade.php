@php
    $interactive = (bool) ($interactive ?? false);
    $itemClass = $interactive ? 'list-group-item px-2 py-2 rs-wr-corr-item' : 'list-group-item px-0 py-2';
@endphp
<ul class="list-group list-group-flush"@if (! empty($listId)) id="{{ $listId }}"@endif>
    @foreach ($corrections as $idx => $corr)
        <li class="{{ $itemClass }}"@if ($interactive) data-correction-item="{{ $idx }}"@endif>
            <div class="small">
                <span class="badge badge-warning mr-1">#{{ $idx + 1 }}</span>
                <code>{{ $corr['quote'] ?? '' }}</code>
                @if (! empty($corr['suggestion']))
                    <span class="mx-1">-&gt;</span>
                    <strong class="text-success">{{ $corr['suggestion'] }}</strong>
                @endif
            </div>
            @if (! empty($corr['note']))
                <div class="small text-muted mt-1">{{ $corr['note'] }}</div>
            @endif
        </li>
    @endforeach
</ul>
