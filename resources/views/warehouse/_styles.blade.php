@push('styles')
<style>
    .wh-hello { margin-bottom: 14px; }
    .wh-hello-name { font-size: 1.35rem; font-weight: 800; color: var(--asvi-navy); }
    .wh-hello-date { font-size: 13px; font-weight: 600; color: var(--asvi-text-muted); }
    .wh-tiles { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; margin-bottom: 18px; }
    .wh-tile { --tone: var(--asvi-navy); --tint: rgba(11, 45, 80, .06); position: relative; overflow: hidden; background: linear-gradient(160deg, #fff 55%, var(--tint)); border: 1px solid var(--asvi-border); border-radius: 14px; padding: 18px 20px 20px; min-height: 150px; box-shadow: 0 2px 8px rgba(8, 43, 81, .06); }
    .wh-tile::before { content: ""; position: absolute; inset: 0 0 auto 0; height: 5px; background: var(--tone); }
    .wh-tile.incoming { --tone: var(--asvi-gold); --tint: rgba(246, 183, 25, .16); }
    .wh-tile.current { --tone: #2E7D4F; --tint: rgba(46, 125, 79, .12); }
    .wh-tile.outgoing { --tone: #8A97A6; --tint: rgba(138, 151, 166, .14); }
    a.wh-tile-link { display: block; color: inherit; text-decoration: none; transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease; }
    a.wh-tile-link:hover { color: inherit; border-color: var(--tone); box-shadow: 0 10px 22px rgba(8, 43, 81, .12); transform: translateY(-2px); }
    a.wh-tile-link:focus-visible { outline: 3px solid var(--asvi-gold); outline-offset: 2px; }
    a.wh-tile-link { padding-bottom: 34px; }
    .wh-tile-view { position: absolute; right: 16px; bottom: 12px; font-size: 12px; font-weight: 700; color: var(--tone); opacity: .85; }
    .wh-tile.incoming .wh-tile-view { color: #8A6400; }
    .wh-tile.outgoing .wh-tile-view { color: #5b6573; }
    a.wh-tile-link:hover .wh-tile-view { opacity: 1; }
    @media (prefers-reduced-motion: reduce) { a.wh-tile-link, a.wh-tile-link:hover { transition: none; transform: none; } }
    .wh-tile-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .wh-tile-label { font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--asvi-text-muted); }
    .wh-tile-icon { width: 38px; height: 38px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; background: var(--tint); color: var(--tone); font-size: 1.2rem; flex-shrink: 0; }
    .wh-tile.incoming .wh-tile-icon { color: #B07F00; }
    .wh-tile-value { font-size: 3rem; font-weight: 800; color: var(--asvi-navy); line-height: 1; margin-top: 10px; font-variant-numeric: tabular-nums; }
    .wh-tile-note { font-size: 13px; font-weight: 600; color: var(--asvi-text-muted); margin-top: 6px; line-height: 1.35; }
    .wh-actions { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 22px; }
    /* Action cards: white, with a coloured icon tile and a coloured edge per action. */
    .wh-action { --tone: var(--asvi-navy); --tone-ink: #fff; --tone-tint: rgba(11, 45, 80, .08); position: relative; overflow: hidden; display: flex; align-items: center; gap: 14px; padding: 14px 16px 14px 20px; border-radius: 14px; text-decoration: none; border: 1px solid var(--asvi-border); background: #fff; color: var(--asvi-navy); min-height: 80px; box-shadow: 0 2px 8px rgba(8, 43, 81, .06); transition: transform .12s ease, box-shadow .12s ease, border-color .12s ease; }
    .wh-action::before { content: ""; position: absolute; inset: 0 auto 0 0; width: 5px; background: var(--tone); }
    .wh-action-icon { width: 48px; height: 48px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; font-size: 1.4rem; background: var(--tone); color: var(--tone-ink); flex-shrink: 0; box-shadow: 0 3px 8px var(--tone-tint); }
    .wh-action-text { display: flex; flex-direction: column; min-width: 0; flex: 1; }
    .wh-action-title { font-weight: 800; font-size: 1.1rem; line-height: 1.2; color: var(--asvi-navy); }
    .wh-action-sub { font-size: 13px; font-weight: 600; color: var(--asvi-text-muted); line-height: 1.3; margin-top: 3px; }
    .wh-action-go { width: 32px; height: 32px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 1rem; background: var(--tone-tint); color: var(--tone); flex-shrink: 0; -webkit-text-stroke: .6px; }
    .wh-action-pollo { width: 64px; height: 64px; padding: 0; overflow: hidden; border-radius: 14px; }
    .wh-action-pollo img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .2s ease; }
    a.wh-action:hover .wh-action-pollo img { transform: scale(1.08); }
    .wh-action.primary { --tone: var(--asvi-navy); --tone-ink: var(--asvi-gold); --tone-tint: rgba(11, 45, 80, .1); }
    .wh-action.deliver { --tone: #2E7D4F; --tone-ink: #fff; --tone-tint: rgba(46, 125, 79, .14); }
    .wh-action.schedules { --tone: #F4B223; --tone-ink: var(--asvi-navy); --tone-tint: rgba(244, 178, 35, .22); }
    .wh-action.schedules .wh-action-go { color: #9a6a00; }
    a.wh-action:hover, a.wh-action:focus-visible { transform: translateY(-1px); box-shadow: 0 8px 18px rgba(8, 43, 81, .12); border-color: var(--tone); color: var(--asvi-navy); }
    a.wh-action:active { transform: none; }
    .wh-action[aria-disabled="true"] { color: #6b7785; background: #fbfaf7; box-shadow: none; cursor: default; }
    .wh-action[aria-disabled="true"] .wh-action-icon { background: #eef0f2; color: #8A97A6; }
    .wh-soon { font-size: 11px; font-weight: 700; background: var(--asvi-bg); color: var(--asvi-text-muted); border: 1px solid var(--asvi-border); border-radius: 10px; padding: 2px 9px; flex-shrink: 0; }
    .wh-recent-icon { width: 32px; height: 32px; border-radius: 50%; background: rgba(46, 125, 79, .12); color: #2E7D4F; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .wh-po-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 14px; border-bottom: 1px solid var(--asvi-border-subtle); }
    .wh-po-row:last-child { border-bottom: 0; }
    .wh-po-no { font-family: var(--bs-font-monospace); font-weight: 700; color: var(--asvi-navy); font-size: 1rem; }
    .min-w-0 { min-width: 0; }
    .wh-card-link { color: var(--asvi-navy); font-weight: 700; text-decoration: none; }
    .wh-card-link:hover { color: #b07f00; text-decoration: underline; text-decoration-color: #F4B223; text-underline-offset: 3px; }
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
    .wh-client-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 10px; }
    .wh-client-card { background: #fff; border: 1px solid var(--asvi-border); border-left: 4px solid var(--asvi-gold); border-radius: 12px; padding: 10px 14px; min-width: 0; }
    .wh-item-filter { max-width: 240px; }
    .wh-client-form { overflow: hidden; border-left: 4px solid var(--asvi-gold); }
    .wh-client-head { display: flex; align-items: center; gap: 12px; width: 100%; padding: 12px 14px; background: #fff; border: 0; color: inherit; }
    .wh-client-no { width: 30px; height: 30px; border-radius: 50%; background: var(--asvi-navy); color: #fff; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .wh-client-count { font-size: 12px; font-weight: 600; color: var(--asvi-text-muted); background: var(--asvi-bg); border-radius: 999px; padding: 3px 10px; white-space: nowrap; flex-shrink: 0; }
    .wh-client-count.has-items { background: rgba(46, 125, 79, .14); color: #1f6b3f; }
    .wh-client-count.has-error { background: rgba(192, 57, 43, .14); color: #a32d20; }
    .wh-client-chev { transition: transform .15s ease; color: var(--asvi-text-muted); }
    .wh-client-head.collapsed .wh-client-chev { transform: rotate(-90deg); }
    .wh-dl-item { display: grid; grid-template-columns: minmax(0, 1fr) 180px; gap: 12px; align-items: start; padding: 12px 14px; border-bottom: 1px solid var(--asvi-border-subtle); }
    .wh-dl-item:last-of-type { border-bottom: 0; }
    .wh-dl-item.is-picked { background: rgba(46, 125, 79, .06); }
    .wh-dl-item.is-over { background: rgba(192, 57, 43, .07); }
    .wh-dl-qtys { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
    .wh-dl-client { max-width: 120px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: inline-block; font-size: 12px; }
    .wh-label { display: inline-flex; align-items: center; font-size: 11.5px; font-weight: 600; border-radius: 8px; padding: 2px 8px; line-height: 1.5; }
    .wh-label-info { background: rgba(11, 45, 80, .07); color: var(--asvi-navy); }
    .wh-label-warn { background: rgba(246, 183, 25, .2); color: #7a5800; }
    .wh-label-alert { background: rgba(192, 57, 43, .12); color: #a32d20; }
    .wh-sched-box { border-top: 4px solid var(--asvi-navy); }
    .wh-sched-pending { padding: 14px; border-bottom: 1px solid var(--asvi-border-subtle); }
    .wh-sched-pending:last-child { border-bottom: 0; }
    .wh-sched-pending.is-new { background: rgba(246, 183, 25, .08); }
    .wh-sched-items { list-style: none; padding: 8px 10px; margin: 8px 0 12px; background: var(--asvi-bg); border-radius: 10px; font-size: 13px; }
    .wh-sched-items li { display: flex; justify-content: space-between; gap: 10px; padding: 2px 0; }
    .wh-sched-items li span { min-width: 0; overflow-wrap: anywhere; }
    .wh-sched-items li strong { white-space: nowrap; }
    .wh-sched-day { margin: 4px 0 6px; }
    .wh-sched-date { display: inline-block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--asvi-navy); background: #fff; border: 1px solid var(--asvi-border); border-radius: 999px; padding: 3px 12px; }
    .wh-sched-date.is-today { background: var(--asvi-gold); border-color: var(--asvi-gold); }
    .wh-sched-date.is-late { background: rgba(192, 57, 43, .12); color: #a32d20; border-color: transparent; }
    .wh-sched-row { display: flex; gap: 14px; align-items: flex-start; padding: 12px 14px; border-bottom: 1px solid var(--asvi-border-subtle); }
    .wh-sched-row:last-child { border-bottom: 0; }
    .wh-sched-time { width: 72px; flex-shrink: 0; font-weight: 700; color: var(--asvi-navy); font-size: 14px; }
    .wh-sched-actions { display: flex; flex-direction: column; gap: 6px; width: 130px; flex-shrink: 0; }
    @media (min-width: 576px) and (max-width: 991.98px) {
        .wh-actions { grid-template-columns: 1fr; }
    }
    @media (max-width: 575.98px) {
        .wh-hello-name { font-size: 1.2rem; }
        .wh-tiles { gap: 8px; }
        .wh-tile { padding: 14px 10px 12px; min-height: 148px; border-radius: 12px; }
        .wh-tile-top { flex-direction: column-reverse; align-items: flex-start; gap: 8px; }
        .wh-tile-icon { width: 32px; height: 32px; font-size: 1.05rem; border-radius: 9px; }
        .wh-tile-label { font-size: 11.5px; letter-spacing: .04em; }
        .wh-tile-value { font-size: 2.3rem; margin-top: 6px; }
        .wh-tile-note { font-size: 11.5px; line-height: 1.3; }
        .wh-actions { grid-template-columns: 1fr; gap: 10px; }
        .wh-action { min-height: 76px; }
        .wh-action-pollo { width: 58px; height: 58px; }
        .wh-po-row { flex-wrap: wrap; }
        .wh-po-row .btn { width: 100%; padding-top: 10px; padding-bottom: 10px; }
        .wh-check { grid-template-columns: auto minmax(0, 1fr); padding: 12px; }
        .wh-dl-item { grid-template-columns: minmax(0, 1fr) 128px; padding: 12px; column-gap: 10px; }
        .wh-item-filter { max-width: none; width: 100%; }
        .wh-sched-row { flex-wrap: wrap; gap: 6px 12px; }
        .wh-sched-time { width: auto; }
        .wh-sched-row .min-w-0 { flex-basis: 100%; order: 2; }
        .wh-sched-actions { order: 3; width: 100%; flex-direction: row; }
        .wh-sched-actions form { flex: 1; }
        .wh-check-qty { grid-column: 2; }
        .wh-po-head { padding: 12px; }
        .wh-receive-actions { position: sticky; bottom: 0; background: var(--asvi-bg); padding: 10px 0; z-index: 5; }
        .wh-receive-actions .btn { min-height: 48px; font-size: 1rem; }
        .asvi-page-header { align-items: stretch; }
        .wh-search { width: 100%; }
        .wh-search input { min-width: 0; flex: 1; }
        input.form-control, select.form-select, textarea.form-control { font-size: 16px; } /* stops iPhone zooming in */
    }
    /* Scanning: a bar above the list, scanned rows marked, a short flash on the row a scan landed on */
    .wh-scanbar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 10px 14px; border-bottom: 1px solid var(--asvi-border-subtle); background: #F7F9FC; }
    .wh-scanbar .btn { min-height: 44px; }
    .wh-scan-target { font-size: .85rem; color: #5b6573; }
    .wh-scan-target b { color: #082B51; }
    .wh-scanned-tag { display: inline-flex; align-items: center; gap: 4px; font-size: .72rem; font-weight: 700; color: #082B51; background: #FFF4D6; border-radius: 999px; padding: 2px 8px; }
    .is-scanned { box-shadow: inset 4px 0 0 #F6B719; }
    .wh-row-tools { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
    .wh-row-tools .btn { min-height: 36px; }
    .wh-flash { animation: whFlash 1.2s ease; }
    @keyframes whFlash { 0% { background: #FFE9A8; } 100% { background: transparent; } }
    @media (prefers-reduced-motion: reduce) { .wh-flash { animation: none; } }
</style>
@endpush
