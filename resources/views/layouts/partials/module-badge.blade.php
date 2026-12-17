{{--
    Count next to a module: red = needs action, grey = just so you know; the tooltip says why.
    Hidden at 0. Kept up to date every 15 s by public/js/asvi-bell.js (data-module-badge).
--}}
@if(\App\Services\NotificationFeed::canSee(auth()->user()))
@php $mb = ($badges ?? [])[$key] ?? null; @endphp
<span class="asvi-mod-badge asvi-mod-badge--{{ $mb['tone'] ?? 'info' }} {{ $class ?? '' }}" data-module-badge="{{ $key }}"
      @if($mb) title="{{ $mb['reason'] }}" aria-label="{{ $mb['reason'] }}" @else hidden @endif>{{ $mb ? ($mb['count'] > 99 ? '99+' : $mb['count']) : '' }}</span>
@endif
