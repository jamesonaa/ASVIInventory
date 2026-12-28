@once
    @push('styles')
    <style>
        .boq-section { border: 1px solid var(--asvi-border); border-radius: .5rem; overflow: hidden; background: var(--asvi-surface); }
        .boq-section + .boq-section { margin-top: .75rem; }
        .boq-head { display: flex; flex-wrap: wrap; gap: .25rem .75rem; align-items: center; justify-content: space-between; padding: .5rem .85rem; background: #EAF0F7; border-bottom: 1px solid var(--asvi-border); }
        .boq-title { font-weight: 700; color: var(--asvi-navy); }
        .boq-scroll { max-height: min(22rem, 60vh); overflow: auto; }
        .boq-scroll:focus-visible { outline: 2px solid var(--asvi-navy); outline-offset: -2px; }
        .boq-scroll thead th { position: sticky; top: 0; z-index: 2; }
    </style>
    @endpush
@endonce
