@push('styles')
<style>
    .bom-legend { display: flex; flex-wrap: wrap; gap: 8px; }
    .bom-chip { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 12.5px; font-weight: 700; border: 1px solid rgba(0,0,0,.06); }
    .bom-chip::before { content: ""; width: 8px; height: 8px; border-radius: 50%; background: currentColor; }
    .bom-in_stock { background: #C6EFCE; color: #0B6623; }
    .bom-partial { background: #FFEB9C; color: #7A5A00; }
    .bom-out { background: #FFC7CE; color: #9C0006; }
    .bom-unmatched, .bom-no_qty { background: #E7E6E6; color: #4D4D4D; }
    .bom-summary { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
    @media (max-width: 767.98px) { .bom-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .bom-stat { border-radius: 12px; padding: 12px 14px; border: 1px solid rgba(0,0,0,.06); }
    .bom-stat-value { font-size: 1.8rem; font-weight: 800; line-height: 1.1; }
    .bom-stat-label { font-size: 12.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; }
    .bom-table { font-size: 13.5px; }
    .bom-table th { white-space: nowrap; font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: var(--asvi-text-muted, #5A6B7C); }
    .bom-table td { vertical-align: top; }
    .bom-table tr.bom-row > td { background: transparent; }
    .bom-table tr.bom-row.bom-in_stock > td { background: #E6F6EA; }
    .bom-table tr.bom-row.bom-partial > td { background: #FFF6D6; }
    .bom-table tr.bom-row.bom-out > td { background: #FFE4E8; }
    .bom-table tr.bom-row.bom-unmatched > td, .bom-table tr.bom-row.bom-no_qty > td { background: #F1F1F1; }
    .bom-table tr.bom-row > td:first-child { border-left: 5px solid transparent; }
    .bom-table tr.bom-row.bom-in_stock > td:first-child { border-left-color: #2E7D4F; }
    .bom-table tr.bom-row.bom-partial > td:first-child { border-left-color: #D9A400; }
    .bom-table tr.bom-row.bom-out > td:first-child { border-left-color: #C62828; }
    .bom-table tr.bom-row.bom-unmatched > td:first-child, .bom-table tr.bom-row.bom-no_qty > td:first-child { border-left-color: #9E9E9E; }
    .bom-table tr.bom-section > td { background: #D9E1F2; font-weight: 800; color: #0B2D50; text-transform: uppercase; letter-spacing: .03em; font-size: 12.5px; }
    .bom-num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .bom-match-code { font-family: Consolas, monospace; font-weight: 700; white-space: nowrap; }
    .bom-badge { display: inline-block; font-size: 11px; font-weight: 700; padding: 1px 7px; border-radius: 999px; margin-left: 4px; white-space: nowrap; }
    .bom-badge-sure { background: #E3F2E8; color: #1D5534; }
    .bom-badge-check { background: #FFF1C2; color: #7A5A00; }
    .bom-badge-confirmed { background: #E1ECF7; color: #0B2D50; }
    .bom-fix summary { cursor: pointer; font-size: 12.5px; color: #0B5CAD; list-style: none; }
    .bom-fix summary::-webkit-details-marker { display: none; }
    .bom-fix[open] summary { margin-bottom: 6px; }
    .bom-fix .form-control { min-width: 260px; }
</style>
@endpush
