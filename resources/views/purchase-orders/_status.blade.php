@php
    $dot = match ($po->status) {
        'open' => 'asvi-dot-warning',
        'partial' => 'asvi-dot-info',
        'received' => 'asvi-dot-success',
        default => 'asvi-dot-muted',
    };
@endphp
<span class="asvi-status"><span class="asvi-dot {{ $dot }}"></span>{{ $po->statusLabel() }}</span>
