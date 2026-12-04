<style>
.board-grid{display:grid;grid-template-columns:repeat(var(--board-columns,3),minmax(0,1fr));gap:12px;padding:14px}.board-card{min-width:0;padding:14px 12px;border:1px solid var(--line);border-radius:4px;background:var(--paper);transition:border-color .15s,box-shadow .15s}.board-card:hover{border-color:var(--blue);box-shadow:0 2px 8px #13365712}.board-card .board-entry{display:flex;align-items:center;gap:12px}.board-art-link{display:block;flex:0 0 132px;min-width:0}.forum-board-plaque{display:block;width:100%;aspect-ratio:250/85}.forum-board-art{display:block;width:100%;height:100%;object-fit:contain}.board-summary{min-width:0;flex:1;overflow-wrap:anywhere}.board-summary h3{margin:0 0 4px;font-size:1rem}.board-summary .tag{display:inline-block;margin:0 4px 4px 0}.board-summary .label{margin:5px 0;font-size:.84rem}.board-metadata{display:flex;flex-wrap:wrap;gap:2px 10px;margin:6px 0 0;font-size:.76rem;color:var(--muted)}.board-grid[data-board-columns="2"] .board-art-link{flex-basis:160px}.board-grid[data-board-columns="4"] .board-art-link{flex-basis:108px}.board-grid[data-board-columns="5"] .board-art-link,.subboards-grid[data-subboard-columns="5"] .board-art-link{flex-basis:86px}.board-grid[data-board-columns="5"] .board-entry{gap:8px}@media(max-width:1000px){.board-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.board-grid[data-board-columns] .board-art-link,.subboards-grid[data-subboard-columns] .board-art-link{flex-basis:132px}}@media(max-width:600px){.board-grid{grid-template-columns:1fr;padding:10px;gap:10px}.board-grid[data-board-columns] .board-art-link,.subboards-grid[data-subboard-columns] .board-art-link{flex-basis:120px}}@media(prefers-reduced-motion:reduce){.board-card{transition:none}}
.board-tree-name{display:inline-block;padding-inline-start:calc(var(--board-level,0) * 18px)}.board-setting-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.subboards{padding:16px;display:grid;gap:12px}.subboards article{padding:12px;border:1px solid #d7e1eb;border-radius:4px;min-width:0}.subboards h3{margin:0}.subboards-grid{grid-template-columns:repeat(2,minmax(0,1fr))}@media(max-width:600px){.board-setting-grid,.subboards-grid{grid-template-columns:1fr}.board-tree-name{padding-inline-start:calc(min(var(--board-level,0),3) * 10px)}}
.checkbox-label{display:flex;align-items:center;gap:8px}.checkbox-label input[type=checkbox]{margin:0;flex:0 0 auto;width:auto}
    :root { --ink:#182e46; --muted:#50657b; --blue:#175282; --deep:#133657; --line:#cbd8e4; --pale:#edf4fa; --paper:#fff; --page:#eef2f6; }
    body:not(.admin-surface) {
        --blue:{{ $forumAppearance['primary_color'] }};
        --nav-bg:{{ $forumAppearance['nav_color'] }};
        --nav-ink:{{ \B2BMarket\ForumCore\ForumAppearance::navigationInk($forumAppearance['nav_color']) }};
        --page:{{ $forumAppearance['page_color'] }};
        --content-width:{{ $forumAppearance['content_width'] }}px;
        --board-columns:{{ \B2BMarket\ForumCore\ForumAppearance::boardColumns($forumAppearance) }};
        --cell-padding:{{ $forumAppearance['density'] === 'compact' ? '.4rem' : '.64rem' }};
    }
    * { box-sizing:border-box; }
    body { margin:0; background:var(--page); color:var(--ink); font: 15px/1.6 "Source Sans 3", "Microsoft JhengHei", system-ui, sans-serif; }
    .wrap { width:min(var(--content-width,1120px), calc(100% - 36px)); margin-inline:auto; }
    a { color:var(--blue); text-underline-offset:.18em; }
    a:hover { text-decoration:underline; }
    a:focus-visible, button:focus-visible, input:focus-visible, select:focus-visible, textarea:focus-visible, summary:focus-visible { outline:3px solid #347db4; outline-offset:3px; }
    .skip-link { position:absolute; z-index:2; background:white; padding:.5rem; transform:translateY(-120%); }
    .skip-link:focus { transform:translateY(0); }
    .site-header { background:white; border-bottom:1px solid var(--line); }
    .masthead { min-height:79px; display:flex; align-items:center; justify-content:space-between; gap:1rem; }
    .brand { display:inline-flex; gap:.75rem; align-items:center; color:var(--deep); font-size:1.48rem; font-weight:800; text-decoration:none; max-width:100%; min-width:0; }
    .brand > span:last-child { min-width:0; overflow-wrap:anywhere; }
    .brand-mark { display:grid; place-items:center; background:var(--deep); color:white; width:38px; height:38px; border-radius:7px; flex-shrink:0; }
    .brand small { color:var(--muted); font-size:.82rem; margin-left:.3rem; font-weight:600; }
    .account-links, .primary-nav { display:flex; align-items:center; gap:.3rem; flex-wrap:wrap; }
    .account-links a { padding:.25rem .5rem; }
    .nav-band { background:var(--nav-bg,var(--deep)); }
    .primary-nav a { display:block; padding:.62rem .95rem; color:var(--nav-ink,white); text-decoration:none; font-weight:650; }
    .primary-nav a:hover, .primary-nav a[aria-current] { background:rgba(128,128,128,.2); box-shadow:inset 0 -3px currentColor; }
    .search-bar { background:#e3ebf3; border-bottom:1px solid var(--line); padding:.55rem 0; }
    .inline-form { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem; margin:0; }
    .inline-form input[type=search] { min-width:0; flex:1; }
    main { min-width:0; padding:1.45rem 0 2rem; }
    h1,h2,h3 { line-height:1.35; }
    h1 { margin:0 0 1rem; font-size:clamp(1.6rem, 3vw, 2.2rem); }
    h2 { font-size:1.18rem; }
    h3 { font-size:1rem; }
    .crumb { color:var(--muted); font-size:.88rem; margin-bottom:.65rem; }
    .panel { margin:0 0 1rem; background:white; border:1px solid var(--line); border-radius:5px; overflow:hidden; }
    .auth-panel { max-width:32rem; margin:1rem auto; }
    .auth-panel h1 { font-size:1.4rem; }
    .panel-title { background:var(--pale); border-bottom:1px solid var(--line); color:var(--deep); padding:.62rem .9rem; margin:0; }
    .panel-body { padding:.85rem .95rem; overflow-wrap:anywhere; }
    .panel-description { margin:0; padding:.5rem .9rem; color:var(--muted); border-bottom:1px solid var(--line); }
    .latest-column { width:11rem; white-space:nowrap; }
    .post-meta strong,.post-meta > .label { display:block; }
    .post-content { overflow-wrap:anywhere; }
    .post-content table { display:block; overflow:auto; max-width:100%; }
    .post-content blockquote { margin-left:0; border-left:3px solid var(--line); padding-left:1rem; color:var(--muted); }
    dl { display:grid; grid-template-columns:7rem minmax(0,1fr); gap:.6rem; }
    dt { color:var(--muted); } dd { margin:0; overflow-wrap:anywhere; }
    .panel-body > :first-child { margin-top:0; }
    .entries { margin:0 0 1rem; padding:0; list-style:none; background:white; border:1px solid var(--line); border-radius:5px; }
    .entries li { padding:.8rem .95rem; overflow-wrap:anywhere; }
    .entries li + li { border-top:1px solid var(--line); }
    .entries p, .forum-table p { margin:.2rem 0 0; }
    .forum-table { width:100%; border-collapse:collapse; text-align:left; overflow-wrap:anywhere; }
    .forum-table th,.forum-table td { padding:var(--cell-padding,.64rem) .9rem; border-bottom:1px solid var(--line); vertical-align:middle; }
    .forum-table tbody tr:last-child > * { border-bottom:0; }
    .forum-table thead { background:#f7f9fc; color:var(--muted); font-size:.87rem; }
    .forum-table tbody tr:hover { background:#f7faff; }
    .forum-table .metric { text-align:right; white-space:nowrap; width:1%; font-variant-numeric:tabular-nums; }
    .forum-table a { font-weight:700; }
    .board-marker { display:inline-block; width:.75rem; height:.75rem; border:2px solid #4a779e; margin-right:.55rem; border-radius:2px; vertical-align:baseline; }
    article { margin:.8rem 0; padding:1rem; background:white; border:1px solid var(--line); border-radius:5px; overflow-wrap:anywhere; }
    article img { max-width:100%; height:auto; }
    article pre { overflow:auto; background:var(--pale); padding:.75rem; }
    .post-row { display:grid; grid-template-columns:12rem minmax(0,1fr); padding:0; overflow:hidden; }
    .post-meta { background:var(--pale); border-right:1px solid var(--line); padding:.85rem; }
    .post-meta time { display:block; color:var(--muted); font-size:.83rem; }
    .post-content { min-width:0; padding:.85rem 1rem; }
    .post-content > :first-child { margin-top:0; }
    .label { color:var(--muted); font-size:.88rem; }
    .tag { display:inline-block; font-size:.78rem; background:#e5eff8; color:#224f76; border-radius:3px; padding:.04rem .38rem; margin-right:.35rem; }
    .notice { background:#e9f4ed; padding:.65rem 1rem; border:1px solid #b5d5bf; border-radius:4px; }
    .notice-error { background:#fff0ee; border-color:#ebc0bb; padding-left:2rem; }
    form { display:grid; gap:.65rem; margin:.75rem 0; max-width:45rem; }
    label { display:grid; gap:.22rem; }
    input, textarea, select, button { font:inherit; }
    input:not([type=checkbox]), textarea, select { color:var(--ink); background:white; border:1px solid #9aafc3; border-radius:4px; min-width:0; padding:.42rem .55rem; }
    textarea { min-height:8rem; resize:vertical; }
    button, .button-link { justify-self:start; padding:.4rem .8rem; color:white; background:var(--blue); border:1px solid var(--blue); border-radius:4px; cursor:pointer; font-weight:650; text-decoration:none; }
    button:hover,.button-link:hover { background:var(--deep); }
    details { margin:.5rem 0; }
    summary { color:var(--blue); cursor:pointer; }
    .pagination { display:flex; list-style:none; gap:.3rem; padding:0; flex-wrap:wrap; }
    .page-link { display:block; background:white; border:1px solid var(--line); padding:.2rem .55rem; }
    .active > .page-link { background:var(--blue); color:white; }
    .site-footer { border-top:1px solid var(--line); color:var(--muted); padding:.8rem 0 1.2rem; font-size:.86rem; }
    .admin-frame { display:grid; grid-template-columns:12rem minmax(0,1fr); gap:1rem; align-items:start; }
    .admin-sidebar { background:white; border:1px solid var(--line); border-radius:5px; margin:1.45rem 0 0; }
    .admin-sidebar a { display:block; padding:.52rem .85rem; text-decoration:none; }
    .admin-sidebar a[aria-current], .admin-sidebar a:hover { background:var(--pale); font-weight:700; }
    .admin-sidebar .panel-title { font-size:.9rem; }
    .permission-flags { display:grid; grid-template-columns:repeat(auto-fit,minmax(12rem,1fr)); gap:.6rem; }
    .appearance-editor { display:grid; grid-template-columns:minmax(14rem,19rem) minmax(0,1fr); gap:1rem; align-items:start; }
    .appearance-frame { width:min(1600px,calc(100% - 36px)); }
    .appearance-controls { margin:0; }
    .appearance-controls .panel-body { display:grid; gap:.65rem; }
    .appearance-preview { min-width:0; position:sticky; top:1rem; }
    .appearance-preview iframe { display:block; width:1440px; height:900px; border:1px solid var(--line); background:white; transform-origin:top left; }
    .preview-stage { overflow:hidden; padding:.5rem; background:#dbe3ec; }
    .preview-status { min-height:1.6rem; }
    .editor-actions { display:flex; flex-wrap:wrap; gap:.5rem; }
    input[type=color] { width:100%; min-height:2.5rem; padding:.2rem; }
    @media (max-width:1000px) { .appearance-editor { grid-template-columns:1fr; } .appearance-preview { position:static; } }
    .admin-board-form { display:grid; grid-template-columns:minmax(7rem,.75fr) minmax(10rem,1fr) minmax(7rem,1fr) auto; align-items:end; gap:.6rem; max-width:none; }
    .admin-board-form strong { align-self:center; }
    .admin-board-form button { justify-self:end; }
    .admin-board-form + .admin-board-form { border-top:1px solid var(--line); padding-top:.7rem; }
    @media (max-width:820px) {
        .admin-board-form { grid-template-columns:repeat(2,minmax(0,1fr)); }
        .admin-board-form strong { grid-column:1/-1; }
        .admin-board-form button { justify-self:start; }
    }
    @media (max-width:600px) {
        .wrap { width:calc(100% - 20px); }
        .masthead { min-height:65px; gap:.5rem; flex-wrap:wrap; padding-block:.6rem; }
        .primary-nav a { padding:.5rem; }
        .admin-frame,.post-row { grid-template-columns:1fr; }
        .admin-sidebar { margin:.7rem 0 0; }
        .admin-sidebar nav { display:flex; flex-wrap:wrap; }
        .post-meta { border-right:0; border-bottom:1px solid var(--line); display:flex; align-items:center; gap:.8rem; }
        .forum-table td,.forum-table th { padding:.5rem; }
        .hide-mobile { display:none; }
    }
</style>
<style>.subboards-grid{grid-template-columns:repeat(var(--board-columns,3),minmax(0,1fr))}@media(max-width:1000px){.subboards-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:600px){.subboards-grid{grid-template-columns:1fr}}</style>
<style>
.dashboard-heading{display:flex;justify-content:space-between;align-items:center;gap:16px}.dashboard-heading h1{margin-top:0}.dashboard-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:20px 0}.metric-card{padding:18px;margin:0;border-top:3px solid var(--primary)}.metric-card p{margin:0 0 10px}.metric-card strong{display:block;font-size:30px;line-height:1.3}.metric-card .metric-text{font-size:20px}.metric-card small{display:block;margin-top:8px}.dashboard-columns{display:grid;grid-template-columns:1fr 1.3fr;gap:16px;margin-top:22px}.health-score{font-size:36px}.health-score small{font-size:16px}.health-checks{padding:0;list-style:none}.health-checks li{display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:10px 0;border-bottom:1px solid #dbe3ec}.health-checks small{flex-basis:100%}.status-tag{font-size:12px;padding:3px 8px;border-radius:4px;background:#edf1f5;color:#334155}.status-pass{background:#e0f2e8;color:#155e3d}.status-fail{background:#fde8e8;color:#9b1c1c}.profile-avatar{width:96px;height:96px;object-fit:cover;border-radius:12px}.profile-bio,.review-source{white-space:pre-wrap;overflow-wrap:anywhere}.review-source{max-height:360px;overflow:auto;background:#f5f7fa;padding:14px}.break-word{overflow-wrap:anywhere}.dashboard-actions{flex-wrap:wrap}
@media(max-width:1000px){.dashboard-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.dashboard-columns{grid-template-columns:1fr}}@media(max-width:600px){.dashboard-heading{display:block}.metric-card{padding:12px}.metric-card strong{font-size:26px}}
</style>
