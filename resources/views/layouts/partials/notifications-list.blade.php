{{-- The bell's count and list. Rendered in the top bar and again by /notifications every 15 s. --}}
<div data-bell-content data-bell-total="{{ $feed['total'] }}">
    @isset($badges)<script type="application/json" data-module-badges>@json($badges)</script>@endisset
    <div class="asvi-bell-head">
        <span class="fw-bold">Notifications</span>
        <span class="small text-muted">{{ $feed['total'] === 0 ? 'All clear' : $feed['total'].' need'.($feed['total'] === 1 ? 's' : '').' attention' }}</span>
    </div>
    @if($feed['total'] === 0)
        <div class="asvi-bell-empty">
            <i class="bi bi-check2-circle" aria-hidden="true"></i>
            <div>Nothing waiting. No deliveries due, no open POs and no low stock.</div>
        </div>
    @else
        <div class="asvi-bell-body">
            @foreach($feed['groups'] as $group)
                <div class="asvi-bell-group">
                    <div class="asvi-bell-group-title"><i class="bi {{ $group['icon'] }}" aria-hidden="true"></i>{{ $group['title'] }} <span class="asvi-bell-chip">{{ $group['count'] }}</span></div>
                    @foreach($group['entries'] as $entry)
                        <a href="{{ $entry['url'] }}" class="asvi-bell-item">
                            <span class="asvi-bell-dot asvi-bell-dot--{{ $entry['tone'] }}" aria-hidden="true"></span>
                            <span class="min-w-0">
                                <span class="d-block text-truncate fw-semibold">{{ $entry['title'] }}</span>
                                <span class="d-block small text-muted text-truncate">{{ $entry['note'] }}</span>
                            </span>
                        </a>
                    @endforeach
                    @if($group['count'] > count($group['entries']))
                        <a href="{{ $group['more_url'] }}" class="asvi-bell-more">See all {{ $group['count'] }} &rsaquo;</a>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
