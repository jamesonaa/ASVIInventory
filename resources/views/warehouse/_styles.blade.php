@push('styles')
<style>
    .wh-tiles { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; margin-bottom: 18px; }
    .wh-tile { position: relative; overflow: hidden; background: #fff; border: 1px solid var(--asvi-border); border-radius: 14px; padding: 20px 20px 18px; border-top: 5px solid var(--asvi-navy); box-shadow: 0 2px 10px rgba(11, 45, 80, .06); }
    .wh-tile.incoming { border-top-color: var(--asvi-gold); background: linear-gradient(180deg, rgba(232, 182, 62, .10), #fff 60%); }
    .wh-tile.current { border-top-color: #2E7D4F; background: linear-gradient(180deg, rgba(46, 125, 79, .09), #fff 60%); }
    .wh-tile.outgoing { border-top-color: #8A97A6; background: linear-gradient(180deg, rgba(138, 151, 166, .12), #fff 60%); }
    .wh-tile-top { display: flex; align-items: center; justify-content: space-between; gap: 6px; }
    .wh-tile-label { font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--asvi-text-muted); }
    .wh-tile-icon { font-size: 1.35rem; opacity: .8; }
    .wh-tile.incoming .wh-tile-icon { color: #B8860B; }
    .wh-tile.current .wh-tile-icon { color: #2E7D4F; }
    .wh-tile.outgoing .wh-tile-icon { color: #6B7785; }
    .wh-tile-value { font-size: 2.8rem; font-weight: 800; color: var(--asvi-navy); line-height: 1.05; margin-top: 8px; font-variant-numeric: tabular-nums; }
    .wh-tile-note { font-size: 13px; color: var(--asvi-text-muted); margin-top: 4px; line-height: 1.35; }
    .wh-actions { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 22px; }
    .wh-action { display: flex; align-items: center; gap: 14px; padding: 14px 16px; border-radius: 14px; text-decoration: none; border: 1px solid var(--asvi-border); background: #fff; color: var(--asvi-navy); min-height: 76px; box-shadow: 0 2px 8px rgba(11, 45, 80, .05); transition: transform .12s ease, box-shadow .12s ease; }
    .wh-action-icon { flex-shrink: 0; width: 48px; height: 48px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; font-size: 1.4rem; background: var(--asvi-bg); color: var(--asvi-navy); }
    .wh-action-text { display: flex; flex-direction: column; min-width: 0; flex: 1; }
    .wh-action-title { font-weight: 700; font-size: 1.05rem; line-height: 1.2; }
    .wh-action-sub { font-size: 12px; color: var(--asvi-text-muted); line-height: 1.3; margin-top: 2px; }
    .wh-action-go { font-size: 1.1rem; opacity: .8; }
    .wh-action.primary { background: linear-gradient(135deg, var(--asvi-navy), var(--asvi-navy-secondary)); color: #fff; border-color: var(--asvi-navy); box-shadow: 0 6px 16px rgba(11, 45, 80, .25); }
    .wh-action.primary .wh-action-icon { background: rgba(255, 255, 255, .15); color: #fff; }
    .wh-action.primary .wh-action-sub { color: rgba(255, 255, 255, .78); }
    .wh-action.primary:hover { color: #fff; transform: translateY(-1px); box-shadow: 0 8px 20px rgba(11, 45, 80, .3); }
    .wh-action.primary:active { transform: translateY(0); }
    .wh-action.disabled { opacity: .6; pointer-events: none; }
    .wh-soon { flex-shrink: 0; font-size: 11px; font-weight: 600; background: var(--asvi-bg); color: var(--asvi-text-muted); border-radius: 10px; padding: 2px 9px; }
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
        .wh-tiles { gap: 8px; }
        .wh-tile { padding: 14px 10px 12px; border-top-width: 4px; border-radius: 12px; }
        .wh-tile-label { font-size: 11px; letter-spacing: .03em; }
        .wh-tile-icon { font-size: 1.05rem; }
        .wh-tile-value { font-size: 2.2rem; margin-top: 6px; }
        .wh-tile-note { font-size: 11px; line-height: 1.3; }
        .wh-actions { grid-template-columns: 1fr; gap: 10px; }
        .wh-action { min-height: 72px; padding: 12px 14px; }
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
