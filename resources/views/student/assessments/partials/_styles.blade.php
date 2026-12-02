{{-- Gaya tampilan soal Assessment, dipakai halaman pengerjaan siswa dan pratinjau instructor (Run 9b). --}}
<style>
    .rs-at__bar { position: sticky; top: 0; z-index: 20; display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 12px 16px; margin-bottom: 12px; }
    .rs-at__bar-title { flex: 1 1 240px; min-width: 0; }
    .rs-at__bar-title strong { display: block; }
    .rs-at__timer { font-variant-numeric: tabular-nums; font-size: 1.35rem; font-weight: 700; }
    .rs-at__timer.is-low { color: #c0392b; }
    .rs-at__save { font-size: .85rem; color: #6c757d; min-width: 140px; }
    .rs-at__save.is-error { color: #c0392b; }
    .rs-at__actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .rs-at__nav-wrap { margin-bottom: 12px; }
    .rs-at__nav { display: flex; flex-wrap: wrap; gap: 6px; }
    .rs-at__nav button { min-width: 2.6rem; padding: 4px 6px; border: 1px solid #c8ccd4; border-radius: 4px; background: #fff; font-variant-numeric: tabular-nums; }
    .rs-at__nav button.is-answered { background: #2e7d32; border-color: #2e7d32; color: #fff; }
    .rs-at__nav button.is-flagged { box-shadow: inset 0 -4px 0 #f39c12; }
    .rs-at__legend { display: flex; flex-wrap: wrap; gap: 12px; font-size: .8rem; color: #6c757d; margin-top: 6px; }
    .rs-at__legend i { display: inline-block; width: 12px; height: 12px; border: 1px solid #c8ccd4; border-radius: 2px; vertical-align: -1px; margin-right: 4px; }
    .rs-at__legend .is-answered { background: #2e7d32; border-color: #2e7d32; }
    .rs-at__legend .is-flagged { box-shadow: inset 0 -4px 0 #f39c12; }
    .rs-at__split { display: grid; grid-template-columns: minmax(0, 1fr); gap: 20px; }
    .rs-at__bundle--split .rs-at__split { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .rs-at__bundle--split .rs-at__passage,
    .rs-at__bundle--split .rs-at__questions { max-height: 70vh; overflow-y: auto; padding-right: 8px; }
    .rs-at__instructions { margin-bottom: 12px; }
    .rs-at__pool { margin-bottom: 12px; }
    .rs-at__item { padding: 14px 0; border-top: 1px solid #eceef1; }
    .rs-at__item:first-child { border-top: 0; }
    .rs-at__item.is-rejected { opacity: .7; }
    .rs-at__item-head { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
    .rs-at__num { font-weight: 700; }
    .rs-at__flag[aria-pressed="true"] { color: #b9770e; font-weight: 600; }
    .rs-at__fill { max-width: 360px; }
    .rs-at__select { width: auto; min-width: 120px; }
    .rs-at__audio { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 12px; }
    .rs-at__audio audio { max-width: 100%; }
    @media (max-width: 767px) {
        .rs-at__bundle--split .rs-at__split { grid-template-columns: minmax(0, 1fr); }
        .rs-at__bundle--split .rs-at__passage,
        .rs-at__bundle--split .rs-at__questions { max-height: none; overflow: visible; }
    }
</style>
