@push('styles')
<style>
    /* BOM Check. Status colours mean the same as in the Excel export:
       green = in stock, amber = partly, red = out of stock, grey = not in catalog. */
    .bom {
        --ok: #2E7D4F; --ok-tint: #C6EFCE; --ok-soft: #EEF8F0; --ok-ink: #145A2E;
        --part: #E5B000; --part-tint: #FFEB9C; --part-soft: #FFF8DD; --part-ink: #6E5000;
        --out: #C62828; --out-tint: #FFC7CE; --out-soft: #FFF0F2; --out-ink: #8E0B19;
        --none: #B5B5B5; --none-tint: #E7E6E6; --none-soft: #F4F4F3; --none-ink: #474747;
        --navy: var(--asvi-navy, #0B2D50);
        --line: var(--asvi-border, #DCD8CE);
        --muted: var(--asvi-text-muted, #5A6B7C);
        font-variant-numeric: tabular-nums;
    }
    .bom-panel { background: #fff; border: 1px solid var(--line); border-radius: 10px; }

    /* ---------- Upload page ---------- */
    .bom-upload { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); gap: 18px; align-items: start; }
    @media (max-width: 991.98px) { .bom-upload { grid-template-columns: 1fr; } }
    .bom-drop { position: relative; display: block; border: 2px dashed #B9C3CF; border-radius: 12px; background: #FAFBFC; padding: 26px 20px 20px; text-align: center; transition: border-color .15s, background-color .15s; cursor: pointer; }
    .bom-drop:hover, .bom-drop.is-over { border-color: var(--navy); background: #F1F5FA; }
    .bom-drop.has-file { border-style: solid; border-color: var(--ok); background: var(--ok-soft); }
    .bom-drop.is-invalid { border-color: var(--out); background: var(--out-soft); }
    .bom-drop input[type=file] { position: absolute; inset: 0; opacity: 0; cursor: pointer; width: 100%; height: 100%; }
    .bom-drop:focus-within { outline: 3px solid var(--asvi-gold, #F5B820); outline-offset: 3px; }
    .bom-drop-icon { font-size: 2.1rem; color: var(--navy); line-height: 1; }
    .bom-drop.has-file .bom-drop-icon { color: var(--ok); }
    .bom-drop-title { font-weight: 700; font-size: 1.02rem; margin-top: 8px; color: var(--navy); }
    .bom-drop-hint { font-size: 13px; color: var(--muted); margin-top: 2px; }
    .bom-drop-file { font-weight: 700; color: var(--ok-ink); word-break: break-all; }

    /* The expected sheet, drawn small: shows what the app looks for. */
    .bom-shape { margin: 16px auto 0; max-width: 330px; border: 1px solid var(--line); border-radius: 6px; overflow: hidden; background: #fff; font-size: 11.5px; text-align: left; }
    .bom-shape-row { display: grid; grid-template-columns: 34px 1fr 42px 46px; }
    .bom-shape-row > span { padding: 3px 6px; border-right: 1px solid #EEE; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bom-shape-row > span:last-child { border-right: 0; }
    .bom-shape-head { background: var(--navy); color: #fff; font-weight: 700; }
    .bom-shape-head .is-key { background: var(--asvi-gold, #F5B820); color: #1d1d1d; }
    .bom-shape-sec { background: #E3E9F3; color: var(--navy); font-weight: 700; padding: 3px 6px; }
    .bom-shape-row + .bom-shape-row, .bom-shape-sec + .bom-shape-row, .bom-shape-row + .bom-shape-sec { border-top: 1px solid #EEE; }
    .bom-shape-note { font-size: 12px; color: var(--muted); margin-top: 6px; }

    .btn-bom-go { background: var(--asvi-gold, #F5B820); border-color: var(--asvi-gold, #F5B820); color: #1F1A0A; font-weight: 700; }
    .btn-bom-go:hover, .btn-bom-go:focus { background: var(--asvi-gold-hover, #E0A412); border-color: var(--asvi-gold-hover, #E0A412); color: #1F1A0A; }
    .btn-bom-go:disabled { opacity: .75; }

    .bom-recent { list-style: none; margin: 0; padding: 0; }
    .bom-recent li { display: grid; grid-template-columns: minmax(0, 1fr) 170px auto; gap: 14px; align-items: center; padding: 12px 0; border-top: 1px solid var(--asvi-border-subtle, #EAE7DF); }
    .bom-recent li:first-child { border-top: 0; }
    .bom-recent-name { font-weight: 700; color: var(--navy); text-decoration: none; }
    .bom-recent-name:hover { text-decoration: underline; }
    .bom-recent-meta { font-size: 12.5px; color: var(--muted); }
    @media (max-width: 575.98px) { .bom-recent li { grid-template-columns: 1fr; gap: 6px; } }

    /* ---------- Coverage strip: the one bold element ---------- */
    .bom-strip { display: flex; height: 12px; border-radius: 999px; overflow: hidden; background: var(--none-tint); gap: 2px; }
    .bom-strip > span { display: block; height: 100%; }
    .bom-strip-lg { height: 30px; border-radius: 8px; gap: 3px; background: transparent; }
    .bom-strip-lg > span { border-radius: 5px; min-width: 6px; }
    .bom-seg-in_stock { background: var(--ok); }
    .bom-seg-partial { background: var(--part); }
    .bom-seg-out { background: var(--out); }
    .bom-seg-unmatched { background: var(--none); }

    .bom-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 14px; }
    .bom-title { font-size: 1.35rem; font-weight: 800; color: var(--navy); margin: 0; line-height: 1.25; }
    .bom-sub { font-size: 13px; color: var(--muted); margin-top: 4px; }
    .bom-sub strong { color: var(--asvi-text, #263445); }
    .bom-actions { display: flex; flex-wrap: wrap; gap: 8px; }

    .bom-cover { padding: 18px 20px; }
    .bom-cover-sentence { font-size: 1.05rem; color: var(--asvi-text, #263445); margin-bottom: 10px; }
    .bom-cover-sentence b { font-size: 1.6rem; color: var(--navy); font-weight: 800; }
    .bom-keys { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
    .bom-key { display: inline-flex; align-items: center; gap: 8px; border: 1px solid var(--line); background: #fff; border-radius: 8px; padding: 6px 12px 6px 10px; font-size: 13.5px; color: var(--asvi-text, #263445); cursor: pointer; }
    .bom-key b { font-size: 1.05rem; }
    .bom-key::before { content: ""; width: 12px; height: 12px; border-radius: 3px; background: var(--key); }
    .bom-key:hover { border-color: var(--key); }
    .bom-key[aria-pressed="true"] { border-color: var(--key); box-shadow: inset 0 0 0 1px var(--key); background: var(--key-soft); }
    .bom-key:focus-visible, .bom-filter:focus-visible { outline: 3px solid var(--asvi-gold, #F5B820); outline-offset: 2px; }
    .bom-key-in_stock { --key: var(--ok); --key-soft: var(--ok-soft); }
    .bom-key-partial { --key: var(--part); --key-soft: var(--part-soft); }
    .bom-key-out { --key: var(--out); --key-soft: var(--out-soft); }
    .bom-key-unmatched { --key: #9E9E9E; --key-soft: var(--none-soft); }

    /* ---------- Toolbar ---------- */
    .bom-toolbar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; padding: 10px 14px; background: #fff; border-bottom: 1px solid var(--line); border-radius: 10px 10px 0 0; }
    .bom-search { position: relative; flex: 1 1 240px; max-width: 360px; }
    .bom-search i { position: absolute; left: 10px; top: 50%; transform: translateY(-50%); color: var(--muted); }
    .bom-search input { padding-left: 32px; }
    .bom-filters { display: flex; flex-wrap: wrap; gap: 6px; }
    .bom-filter { border: 1px solid var(--line); background: #fff; color: var(--asvi-text, #263445); border-radius: 999px; padding: 4px 12px; font-size: 13px; }
    .bom-filter[aria-pressed="true"] { background: var(--navy); border-color: var(--navy); color: #fff; }
    .bom-shown { font-size: 12.5px; color: var(--muted); margin-left: auto; }

    /* ---------- Lines ---------- */
    .bom-lines { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 13.5px; }
    .bom-lines thead th { font-size: 12px; font-weight: 700; color: var(--muted); padding: 8px 10px; border-bottom: 1px solid var(--line); background: #FBFAF6; white-space: nowrap; }
    .bom-lines td { padding: 10px; border-bottom: 1px solid var(--asvi-border-subtle, #EAE7DF); vertical-align: top; }
    .bom-lines .num { text-align: right; white-space: nowrap; }
    .bom-sec td { background: #EEF2F8; color: var(--navy); font-weight: 800; padding: 8px 10px 8px 16px; border-bottom: 1px solid #D6DEEA; }
    .bom-sec-counts { float: right; font-weight: 600; font-size: 12px; color: var(--muted); display: inline-flex; gap: 10px; }
    .bom-sec-counts span::before { content: ""; display: inline-block; width: 8px; height: 8px; border-radius: 2px; margin-right: 4px; background: var(--c); }

    .bom-line > td:first-child { box-shadow: inset 5px 0 0 var(--bar); padding-left: 16px; }
    .bom-line.is-in_stock { --bar: var(--ok); }
    .bom-line.is-partial { --bar: var(--part); }
    .bom-line.is-out { --bar: var(--out); }
    .bom-line.is-unmatched, .bom-line.is-no_qty { --bar: var(--none); }
    .bom-line.is-out > td { background: #FFFAFB; }
    .bom-line.is-unmatched > td, .bom-line.is-no_qty > td { background: #FBFBFA; }
    .bom-desc { font-weight: 700; color: var(--asvi-text, #263445); }
    .bom-desc-meta { font-size: 12px; color: var(--muted); margin-top: 2px; }
    .bom-no { color: var(--muted); font-size: 12.5px; }

    .bom-item-code { font-family: var(--bs-font-monospace); font-weight: 700; font-size: 12.5px; color: var(--navy); }
    .bom-item-name { font-size: 12.5px; color: var(--asvi-text, #263445); margin-top: 1px; }
    .bom-none { font-size: 12.5px; color: var(--none-ink); font-style: italic; }
    .bom-conf { display: inline-block; font-size: 11px; font-weight: 700; padding: 1px 7px; border-radius: 4px; margin-left: 6px; vertical-align: 1px; }
    .bom-conf-sure { background: var(--ok-soft); color: var(--ok-ink); }
    .bom-conf-check { background: var(--part-tint); color: var(--part-ink); }
    .bom-conf-confirmed { background: #E1ECF7; color: var(--navy); }
    .bom-warn { font-size: 12px; color: var(--out-ink); margin-top: 3px; font-weight: 600; }

    /* need vs have */
    .bom-have { min-width: 96px; }
    .bom-have-bar { height: 6px; border-radius: 3px; background: #ECEBE7; margin-top: 5px; overflow: hidden; }
    .bom-have-bar > span { display: block; height: 100%; background: var(--bar); }
    .bom-short { font-weight: 800; color: var(--out-ink); }
    .bom-line.is-partial .bom-short { color: var(--part-ink); }

    .bom-status { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 700; white-space: nowrap; color: var(--ink); }
    .bom-status::before { content: ""; width: 10px; height: 10px; border-radius: 50%; background: var(--bar); }
    .bom-line.is-in_stock .bom-status { --ink: var(--ok-ink); }
    .bom-line.is-partial .bom-status { --ink: var(--part-ink); }
    .bom-line.is-out .bom-status { --ink: var(--out-ink); }
    .bom-line.is-unmatched .bom-status, .bom-line.is-no_qty .bom-status { --ink: var(--none-ink); }

    .bom-change-btn { border: 0; background: none; padding: 0; margin-top: 4px; font-size: 12.5px; color: #0B5CAD; text-decoration: underline; text-underline-offset: 2px; }
    .bom-change-btn:focus-visible { outline: 2px solid var(--asvi-gold, #F5B820); outline-offset: 2px; }
    .bom-picker-row > td { background: #F6F8FB !important; border-bottom: 1px solid #D6DEEA; padding: 12px 16px 14px !important; box-shadow: inset 5px 0 0 var(--navy) !important; }
    .bom-picker-title { font-size: 12.5px; font-weight: 700; color: var(--navy); margin-bottom: 8px; }
    .bom-suggest { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px; }
    .bom-suggest button { border: 1px solid var(--line); background: #fff; border-radius: 6px; padding: 5px 10px; font-size: 12.5px; text-align: left; max-width: 360px; }
    .bom-suggest button:hover { border-color: var(--navy); }
    .bom-suggest small { display: block; color: var(--muted); }
    .bom-picker-form { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .bom-picker-form input[type=text] { flex: 1 1 280px; max-width: 460px; }

    /* ---------- To buy ---------- */
    .bom-buy summary { list-style: none; cursor: pointer; padding: 14px 18px; display: flex; align-items: center; gap: 10px; font-weight: 800; color: var(--navy); }
    .bom-buy summary::-webkit-details-marker { display: none; }
    .bom-buy summary .bi-chevron-down { transition: transform .15s; }
    .bom-buy[open] summary .bi-chevron-down { transform: rotate(180deg); }
    .bom-buy summary:focus-visible { outline: 3px solid var(--asvi-gold, #F5B820); outline-offset: -3px; border-radius: 10px; }

    /* ---------- Phone: each line becomes a card ---------- */
    @media (max-width: 767.98px) {
        .bom-lines thead { display: none; }
        .bom-lines, .bom-lines tbody { display: block; }
        .bom-lines tr { display: block; }
        .bom-line { display: grid !important; grid-template-columns: 1fr auto; gap: 4px 12px; padding: 12px 12px 12px 18px; border-bottom: 1px solid var(--asvi-border-subtle, #EAE7DF); box-shadow: inset 5px 0 0 var(--bar); }
        .bom-line[hidden] { display: none !important; }
        .bom-line.is-out { background: #FFFAFB; }
        .bom-line > td { display: block; padding: 0; border: 0; background: transparent !important; box-shadow: none !important; }
        .bom-line > td.bom-c-no { display: none; }
        .bom-line > td.bom-c-desc { grid-column: 1; grid-row: 1; }
        .bom-line > td.bom-c-status { grid-column: 2; grid-row: 1; }
        .bom-line > td.bom-c-item { grid-column: 1 / -1; padding-top: 4px; }
        .bom-line > td.num { text-align: left; }
        .bom-line > td.bom-c-qty::before { content: "Need "; color: var(--muted); }
        .bom-line > td.bom-c-have::before { content: "Have "; color: var(--muted); }
        .bom-line > td.bom-c-short:empty { display: none; }
        .bom-line > td.bom-c-short::before { content: "Short "; color: var(--muted); font-weight: 400; }
        .bom-sec td { display: block; }
        .bom-sec-counts { float: none; display: flex; margin-top: 2px; }
        .bom-picker-row td { display: block; }
        .bom-shown { margin-left: 0; width: 100%; }
    }
    @media (prefers-reduced-motion: reduce) { .bom-drop, .bom-buy summary .bi-chevron-down { transition: none; } }
</style>
@endpush
