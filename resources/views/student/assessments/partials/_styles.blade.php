{{-- Gaya tampilan soal Assessment, dipakai halaman pengerjaan siswa dan pratinjau instructor (Run 9b). --}}
<style>
    .rs-at__bar { position: sticky; top: 0; z-index: 20; display: flex; flex-direction: row; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px 16px; padding: 12px 16px; margin-bottom: 12px; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 2px 8px rgba(15, 23, 42, .06); }
    .rs-at__bar-title { flex: 1 1 220px; min-width: 0; }
    .rs-at__bar-heading { display: block; font-size: 1rem; line-height: 1.3; }
    .rs-at__bar-sub { display: block; font-size: .85rem; }
    .rs-at__bar-controls { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 10px 14px; }
    .rs-at__bar-status { display: flex; align-items: center; gap: 10px; }
    .rs-at__timer { font-variant-numeric: tabular-nums; font-size: 1.15rem; font-weight: 700; padding: 3px 10px; border-radius: 6px; background: #f1f5f9; color: #1e293b; }
    .rs-at__timer.is-low { background: #fdecea; color: #c0392b; }
    .rs-at__save { font-size: .82rem; color: #6c757d; white-space: nowrap; }
    .rs-at__save.is-error { color: #c0392b; }
    .rs-at__actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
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
    .rs-at__mobile-tabs { display: none; }
    .rs-at__nav-mobile-bar { display: none; }
    .rs-at__nav-backdrop { display: none; }
    .rs-at__nav-drawer-head { display: none; }
    @media (max-width: 767.98px) {
        .rs-at { padding-bottom: 68px; }
        .rs-at__bar { position: sticky; top: 0; z-index: 30; padding: 8px 12px; gap: 6px 10px; }
        .rs-at__bar-title { flex: 1 1 100%; }
        .rs-at__bar-heading { font-size: .92rem; }
        .rs-at__bar-sub { font-size: .78rem; }
        .rs-at__bar-controls { width: 100%; justify-content: space-between; gap: 6px 8px; }
        .rs-at__timer { font-size: 1rem; padding: 2px 8px; }
        .rs-at__mobile-tabs { display: flex; gap: 6px; margin-bottom: 12px; padding: 4px; background: #f1f5f9; border-radius: 8px; }
        .rs-at__mobile-tab { flex: 1 1 50%; border: 0; background: transparent; color: #475569; font-weight: 600; font-size: .9rem; padding: 7px 10px; border-radius: 6px; cursor: pointer; }
        .rs-at__mobile-tab.is-active { background: #fff; color: #0f172a; box-shadow: 0 1px 3px rgba(15, 23, 42, .12); }
        .rs-at__bundle--split .rs-at__split { grid-template-columns: minmax(0, 1fr); }
        .rs-at__bundle--split .rs-at__passage,
        .rs-at__bundle--split .rs-at__questions { max-height: none; overflow: visible; padding-right: 0; }
        .rs-at__bundle--split[data-active-tab="passage"] [data-split-panel="questions"] { display: none; }
        .rs-at__bundle--split[data-active-tab="questions"] [data-split-panel="passage"] { display: none; }
        .rs-at__nav-mobile-bar { display: flex; justify-content: center; position: fixed; left: 0; right: 0; bottom: 0; z-index: 1040; padding: 10px 14px; background: #fff; border-top: 1px solid #e2e8f0; box-shadow: 0 -2px 10px rgba(15, 23, 42, .08); }
        .rs-at__nav-mobile-bar[hidden] { display: none !important; }
        .rs-at__nav-toggle { width: 100%; max-width: 320px; }
        .rs-at__nav-backdrop { display: block; position: fixed; inset: 0; background: rgba(15, 23, 42, .45); z-index: 1045; }
        .rs-at__nav-backdrop[hidden] { display: none !important; }
        .rs-at__nav-wrap { position: fixed; left: 0; right: 0; bottom: 0; z-index: 1050; margin-bottom: 0; padding: 14px 16px 20px; background: #fff; border-top-left-radius: 14px; border-top-right-radius: 14px; box-shadow: 0 -6px 24px rgba(15, 23, 42, .18); max-height: 65vh; overflow-y: auto; transform: translateY(105%); transition: transform .2s ease; }
        .rs-at__nav-wrap.is-open { transform: translateY(0); }
        .rs-at__nav-drawer-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; padding-bottom: 8px; border-bottom: 1px solid #e2e8f0; }
    }
    .rs-at__box { background: #f8fafc; border: 1px solid #d8dee6; border-radius: 6px; padding: 14px 16px; }
    .rs-at__box-title { font-weight: 700; margin-bottom: 10px; padding-bottom: 6px; border-bottom: 1px solid #e2e8f0; }
    .rs-at__box-body { line-height: 2; }
    .rs-at__box-body ul, .rs-at__box-body ol { padding-left: 1.35rem; margin-bottom: .5rem; }
    .rs-at__gap { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 4px; vertical-align: middle; margin: 2px 3px; }
    .rs-at__gap.is-rejected { opacity: .7; }
    .rs-at__gap-num { font-weight: 700; font-size: .85rem; color: #334155; font-variant-numeric: tabular-nums; }
    .rs-at__gap-input { width: 150px; max-width: 100%; height: 30px; padding: 2px 8px; font-size: .92rem; line-height: 1.3; color: #1e293b; background: #fff; border: 1px solid #94a3b8; border-radius: 4px; }
    .rs-at__gap-input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 2px rgba(37, 99, 235, .15); }
    .rs-at__gap.is-correct .rs-at__gap-input { border-color: #2e7d32; background: #f0fdf4; color: #166534; }
    .rs-at__gap.is-partial .rs-at__gap-input { border-color: #b9770e; background: #fffbeb; color: #92400e; }
    .rs-at__gap.is-wrong .rs-at__gap-input { border-color: #c0392b; background: #fef2f2; color: #991b1b; }
    .rs-at__gap-flag { border: 0; background: transparent; color: #94a3b8; padding: 0 3px; line-height: 1; font-size: .95rem; cursor: pointer; }
    .rs-at__gap-flag[aria-pressed="true"], .rs-at__gap-flag.is-flagged { color: #d97706; }
    .rs-at__gap-words { font-size: .78rem; font-weight: 600; }
    .rs-at__table { background: #fff; margin-bottom: 0; }
    .rs-at__table th, .rs-at__table td { vertical-align: middle; line-height: 1.75; }
    .rs-at__table thead th { background: #eef2f7; font-weight: 700; color: #1e293b; }
    .rs-at__flow { display: flex; flex-direction: column; align-items: stretch; gap: 0; }
    .rs-at__flow-step { background: #fff; border: 1px solid #cbd5e1; border-radius: 6px; padding: 12px 14px; }
    .rs-at__flow-heading { font-weight: 700; color: #1e293b; margin-bottom: 4px; }
    .rs-at__flow-body { line-height: 1.9; }
    .rs-at__flow-arrow { display: flex; justify-content: center; align-items: center; padding: 4px 0; color: #64748b; }
    .rs-at__diagram-wrap { text-align: center; }
    .rs-at__diagram { position: relative; display: inline-block; max-width: 100%; line-height: 0; }
    .rs-at__diagram-img { display: block; max-width: 100%; height: auto; border: 1px solid #d8dee6; border-radius: 6px; }
    .rs-at__pin { position: absolute; transform: translate(-50%, -50%); min-width: 28px; height: 28px; padding: 0 6px; border-radius: 999px; border: 2px solid #fff; background: #2563eb; color: #fff; font-weight: 700; font-size: .82rem; line-height: 24px; text-align: center; box-shadow: 0 2px 6px rgba(15, 23, 42, .35); cursor: pointer; z-index: 2; transition: transform .12s ease, background-color .12s ease, box-shadow .12s ease; }
    .rs-at__pin:hover, .rs-at__pin:focus-visible { outline: none; transform: translate(-50%, -50%) scale(1.12); z-index: 4; }
    .rs-at__pin.is-active { background: #1d4ed8; box-shadow: 0 0 0 3px rgba(37, 99, 235, .35), 0 2px 6px rgba(15, 23, 42, .35); transform: translate(-50%, -50%) scale(1.14); z-index: 5; }
    .rs-at__pin.is-answered { background: #2e7d32; }
    .rs-at__pin.is-correct { background: #16a34a; }
    .rs-at__pin.is-partial { background: #d97706; }
    .rs-at__pin.is-wrong { background: #dc2626; }
    .rs-pv__layout-keys { display: grid; gap: 6px; }
    @media (max-width: 480px) {
        .rs-at__gap-input { width: 120px; }
    }
    .rs-at__required-points { background: #f8f9fa; border-left: 3px solid #007bff; border-radius: 4px; padding: 10px 14px; margin-bottom: 12px; font-size: .92rem; }
    .rs-at__segment { display: inline; white-space: nowrap; }
    .rs-at__segment-text { text-decoration: underline; text-underline-offset: 3px; font-weight: 600; }
    .rs-at__segment-label { font-size: .82em; font-weight: 700; color: #0b5ed7; margin-left: 2px; }
    .rs-at__letters { display: flex; flex-wrap: wrap; align-items: center; gap: 4px; margin-top: 4px; }
    .rs-at__letter-prefix { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 38px; border: 1px solid #ced4da; border-radius: 4px; background: #eef2f6; font-weight: 700; font-size: 1rem; color: #334155; }
    .rs-at__letter-box { width: 34px; height: 38px; text-align: center; border: 1.5px solid #94a3b8; border-radius: 4px; font-weight: 600; font-size: 1rem; padding: 0; }
    .rs-at__letter-box:focus { outline: none; border-color: #007bff; box-shadow: 0 0 0 2px rgba(0, 123, 255, .2); }
    .rs-at__order-target { min-height: 48px; padding: 8px; border: 1.5px dashed #94a3b8; border-radius: 6px; background: #f8fafc; display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
    .rs-at__order-bank { min-height: 44px; padding: 8px; border: 1px solid #e2e8f0; border-radius: 6px; background: #fff; display: flex; flex-wrap: wrap; gap: 6px; }
    .rs-at__order-chip { border: 1px solid #cbd5e1; background: #fff; color: #1e293b; border-radius: 999px; padding: 5px 12px; font-size: .92rem; cursor: grab; user-select: none; touch-action: manipulation; }
    .rs-at__order-target .rs-at__order-chip { background: #e0f2fe; border-color: #0284c7; color: #0369a1; }
    .rs-at__order-chip.sortable-ghost { opacity: .4; }
    .rs-at__audio-choices { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 4px; }
    .rs-at__audio-choice { position: relative; margin: 0; cursor: pointer; }
    .rs-at__audio-choice-input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .rs-at__audio-choice-btn { display: inline-flex; align-items: center; justify-content: center; min-width: 44px; height: 40px; padding: 0 14px; border: 1.5px solid #94a3b8; border-radius: 6px; background: #fff; font-weight: 700; color: #1e293b; transition: background-color .12s ease, border-color .12s ease, color .12s ease; }
    .rs-at__audio-choice-input:checked + .rs-at__audio-choice-btn { background: #007bff; border-color: #007bff; color: #fff; }
    .rs-at__audio-choice-input:focus-visible + .rs-at__audio-choice-btn { box-shadow: 0 0 0 3px rgba(0, 123, 255, .25); }
    .rs-at__audio-choice-input:disabled + .rs-at__audio-choice-btn { opacity: .6; cursor: not-allowed; }
</style>
