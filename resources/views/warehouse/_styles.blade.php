@push('styles')
<style>
    .wh-tiles { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 16px; }
    .wh-tile { background: #fff; border: 1px solid var(--asvi-border); border-radius: var(--asvi-radius); padding: 14px 16px; border-top: 4px solid var(--asvi-navy); }
    .wh-tile.incoming { border-top-color: var(--asvi-gold); }
    .wh-tile.current { border-top-color: #2E7D4F; }
    .wh-tile.outgoing { border-top-color: #8A97A6; }
    .wh-tile-label { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--asvi-text-muted); }
    .wh-tile-value { font-size: 2rem; font-weight: 700; color: var(--asvi-navy); line-height: 1.1; margin-top: 4px; font-variant-numeric: tabular-nums; }
    .wh-tile-note { font-size: 12px; color: var(--asvi-text-muted); margin-top: 2px; }
    .wh-actions { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 20px; }
    .wh-action { display: flex; align-items: center; justify-content: center; gap: 10px; padding: 16px; border-radius: var(--asvi-radius); font-weight: 700; font-size: 1rem; text-decoration: none; border: 1px solid var(--asvi-border); background: #fff; color: var(--asvi-navy); min-height: 64px; }
    .wh-action i { font-size: 1.4rem; }
    .wh-action.primary { background: var(--asvi-navy); color: #fff; border-color: var(--asvi-navy); }
    .wh-action.primary:hover { background: var(--asvi-navy-secondary); color: #fff; }
    .wh-action.disabled { opacity: .55; pointer-events: none; }
    .wh-soon { font-size: 11px; font-weight: 600; background: var(--asvi-bg); color: var(--asvi-text-muted); border-radius: 10px; padding: 1px 8px; }
    .wh-po-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 14px; border-bottom: 1px solid var(--asvi-border-subtle); }
    .wh-po-row:last-child { border-bottom: 0; }
    .wh-po-no { font-family: var(--bs-font-monospace); font-weight: 700; color: var(--asvi-navy); font-size: 1rem; }
    .min-w-0 { min-width: 0; }
    .wh-check { display: grid; grid-template-columns: auto minmax(0, 1fr) 130px; align-items: start; column-gap: 12px; row-gap: 8px; padding: 12px 14px; border-bottom: 1px solid var(--asvi-border-subtle); }
    .wh-check:last-child { border-bottom: 0; }
    .wh-check.is-checked { background: rgba(46, 125, 79, .06); }
    .wh-check .form-check-input { width: 1.5rem; height: 1.5rem; margin-top: 2px; flex-shrink: 0; cursor: pointer; }
    .wh-check .form-check-input:checked { background-color: #2E7D4F; border-color: #2E7D4F; }
    .wh-check-qty { min-width: 0; }
    .wh-check .wh-qty { font-size: 1rem; }
    .wh-mlist-row { display: block; padding: 12px 14px; border-bottom: 1px solid var(--asvi-border-subtle); color: inherit; text-decoration: none; }
    .wh-mlist-row:last-child { border-bottom: 0; }
    .wh-mlist-row:active { background: rgba(11, 45, 80, .04); }
    .wh-line { border-bottom: 1px solid var(--asvi-border-subtle); padding: 10px 0; }
    .wh-scan-btn { width: 44px; height: 44px; display: inline-flex; align-items: center; justify-content: center; font-size: 1.3rem; }
    .wh-video { width: 100%; max-height: 320px; background: #000; border-radius: var(--asvi-radius); object-fit: cover; }
    .wh-po-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px; border-bottom: 1px solid var(--asvi-border); }
    @media (max-width: 575.98px) {
        .wh-tiles, .wh-actions { gap: 8px; }
        .wh-tile { padding: 10px 8px; border-top-width: 3px; }
        .wh-tile-label { font-size: 11px; }
        .wh-tile-value { font-size: 1.6rem; }
        .wh-tile-note { font-size: 11px; line-height: 1.3; }
        .wh-action { flex-direction: column; gap: 4px; font-size: .9rem; padding: 12px 6px; min-height: 76px; }
        .wh-po-row { flex-wrap: wrap; }
        .wh-po-row .btn { width: 100%; padding-top: 10px; padding-bottom: 10px; }
        .wh-check { grid-template-columns: auto minmax(0, 1fr); padding: 12px; }
        .wh-check-qty { grid-column: 2; }
        .wh-po-head { padding: 12px; }
        .wh-receive-actions { position: sticky; bottom: 0; background: var(--asvi-bg); padding: 10px 0; z-index: 5; }
        .wh-receive-actions .btn { min-height: 48px; font-size: 1rem; }
        .asvi-page-header { align-items: stretch; }
        .wh-search { width: 100%; }
        .wh-search input { min-width: 0; flex: 1; }
        input.form-control, select.form-select, textarea.form-control { font-size: 16px; } /* stops iPhone zooming in */
    }
</style>
@endpush
