{{-- A line's reference: an app delivery number (DLV-...) is tagged, and links to Schedules for those who can open it. --}}
@if($line->reference && isset($deliveryNumbers[$line->reference]))
    @if($canOpenDeliveries ?? false)
        <a href="{{ route('warehouse.schedules.index') }}" class="badge rounded-pill text-bg-primary text-decoration-none" title="Delivery made in the app">
            <i class="bi bi-truck me-1"></i>{{ $line->reference }}
        </a>
    @else
        <span class="badge rounded-pill text-bg-primary" title="Delivery made in the app"><i class="bi bi-truck me-1"></i>{{ $line->reference }}</span>
    @endif
@else
    <span class="font-monospace small">{{ $line->reference ?: '—' }}</span>
@endif
