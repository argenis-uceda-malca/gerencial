<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/ag-grid-community@31.3.2/styles/ag-grid.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/ag-grid-community@31.3.2/styles/ag-theme-quartz.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
/* ══════════════════════════════════════════════════════════
   PALETA CORPORATIVA PASTEL
   Primario: lavanda suave · Acento: teal · Acento cálido: coral
   Superficies: blanco cálido con sombras sutiles
   ══════════════════════════════════════════════════════════ */
:root {
  --sb-primary:       #6C63FF;
  --sb-primary-dark:  #5A52D5;
  --sb-primary-light: #EEECFF;
  --sb-primary-soft:  #F5F3FF;
  --sb-accent:        #48C9B0;
  --sb-accent-dark:   #3AB09A;
  --sb-accent-light:  #E0F7F2;
  --sb-warm:          #FF8A80;
  --sb-warm-light:    #FFF0EE;
  --sb-amber:         #F5A623;
  --sb-amber-light:   #FFF8E7;
  --sb-ink:           #1E2A3A;
  --sb-muted:         #8E9BB4;
  --sb-muted-light:   #B8C3D9;
  --sb-border:        #E8ECF5;
  --sb-surface:       #FFFFFF;
  --sb-surface-alt:   #F8F9FE;
  --sb-surface-warm:  #FCF7F5;
  --sb-green:         #34C759;
  --sb-green-light:   #E8F8ED;
  --sb-red:           #FF6B6B;
  --sb-red-light:     #FFE8E8;
  --sb-radius:        16px;
  --sb-radius-sm:     10px;
  --sb-radius-xs:     6px;
  --sb-shadow:        0 2px 16px rgba(30,42,58,.06);
  --sb-shadow-md:     0 4px 24px rgba(30,42,58,.08);
  --sb-shadow-lg:     0 8px 40px rgba(30,42,58,.12);
  --sb-ease:          cubic-bezier(.25,.1,.25,1);
  /* Row backgrounds (consumidos por rowStyleFn vía var()) */
  --sb-row-total-bg:    linear-gradient(135deg, #EEECFF, #F5F3FF);
  --sb-row-total-border:#C8C4F0;
  --sb-row-group-0-bg:  #F8F9FE;
  --sb-row-group-bg:    #FAFAFE;
}

* { box-sizing:border-box; }

/* ── Animaciones ── */
@keyframes fadeUp   { from{opacity:0;transform:translateY(10px)} to{opacity:1;transform:translateY(0)} }
@keyframes fadeIn   { from{opacity:0} to{opacity:1} }
@keyframes scaleIn  { from{opacity:0;transform:scale(.96)} to{opacity:1;transform:scale(1)} }
@keyframes slideDown{ from{opacity:0;transform:translateY(-8px)} to{opacity:1;transform:translateY(0)} }
@keyframes pulse    { 0%,100%{box-shadow:0 0 0 0 rgba(108,99,255,.24)} 50%{box-shadow:0 0 0 8px rgba(108,99,255,.04)} }
@keyframes shimmer  { 0%{background-position:-200% 0} 100%{background-position:200% 0} }
@keyframes spin     { to{transform:rotate(360deg)} }

.container-p-y > * {
  animation: fadeUp .4s var(--sb-ease) both;
}
.container-p-y > *:nth-child(2) { animation-delay:.05s; }
.container-p-y > *:nth-child(3) { animation-delay:.10s; }

/* ── Tipografía ── */
body { font-family:'Inter','Public Sans',-apple-system,BlinkMacSystemFont,sans-serif; }

/* ── Card principal ── */
.filter-card {
  background:var(--sb-surface);
  border:1px solid var(--sb-border) !important;
  border-radius:var(--sb-radius) !important;
  box-shadow:var(--sb-shadow);
  overflow:hidden;
  transition:box-shadow .25s var(--sb-ease);
}
.filter-card:hover { box-shadow:var(--sb-shadow-md); }
.filter-card .card-header {
  background:linear-gradient(135deg,var(--sb-primary-soft) 0%,var(--sb-surface) 100%);
  border-bottom:1px solid var(--sb-border);
  padding:14px 20px;
}
.filter-card .card-header .header-top {
  display:flex;
  align-items:center;
  gap:10px;
  margin-bottom:10px;
}
.filter-card .card-header .header-icon {
  width:36px;height:36px;
  background:var(--sb-primary-light);
  border-radius:var(--sb-radius-sm);
  display:flex;align-items:center;justify-content:center;
  color:var(--sb-primary);
  font-size:1.15rem;flex-shrink:0;
}
.filter-card .card-header h5 {
  font-weight:700;font-size:.92rem;color:var(--sb-ink);margin:0;
  letter-spacing:-.01em;
}
.filter-card .card-body { padding:16px 20px; }

/* ── Period pills (segmented control style) ── */
.periodo-group {
  display:flex;
  flex-wrap:wrap;
  gap:4px;
  background:var(--sb-surface-alt);
  padding:3px;
  border-radius:var(--sb-radius-sm);
}
.periodo-pill {
  font-size:.74rem;font-weight:600;padding:6px 16px;
  border-radius:8px;color:var(--sb-muted) !important;
  border:none !important;background:transparent !important;
  transition:all .2s var(--sb-ease);cursor:pointer;
  white-space:nowrap;user-select:none;
}
.periodo-pill:hover  { color:var(--sb-primary) !important; background:var(--sb-primary-light) !important; }
.periodo-pill.active { background:var(--sb-surface) !important;
  color:var(--sb-primary-dark) !important;font-weight:700;
  box-shadow:0 1px 6px rgba(108,99,255,.18);
}
.periodo-pill.active::after { display:none; }

/* ── Header controls (right side) ── */
.header-controls {
  display:flex;
  align-items:center;
  gap:12px;
  margin-left:auto;
  flex-shrink:0;
}

.live-toggle {
  display:flex;align-items:center;gap:6px;
  font-size:.72rem;color:var(--sb-muted);
  background:var(--sb-surface-alt);
  padding:4px 10px;border-radius:8px;
}
.live-dot {
  width:7px;height:7px;border-radius:50%;
  background:#D1D5E0;
  transition:background .3s;
}
.live-dot.on {
  background:var(--sb-green);
  box-shadow:0 0 0 3px rgba(52,199,89,.2);
  animation:pulse 1.8s ease-in-out infinite;
}
#sel-live {
  font-size:.7rem;border:1px solid var(--sb-border);
  border-radius:6px;padding:2px 6px;
  color:var(--sb-muted);background:var(--sb-surface);
  cursor:pointer;outline:none;
}

/* ── Badge info ── */
.badge-info {
  background:var(--sb-primary-light);
  color:var(--sb-primary-dark);
  font-size:.7rem;font-weight:700;
  padding:4px 12px;border-radius:20px;
  white-space:nowrap;
}

/* ── Botón Excel ── */
#btn-excel {
  background:linear-gradient(135deg,#34C759,#28A745) !important;
  color:#fff !important;border:none !important;
  border-radius:8px !important;
  font-size:.76rem;font-weight:600;padding:6px 16px;
  transition:all .2s var(--sb-ease);
  display:inline-flex;align-items:center;gap:6px;
}
#btn-excel:hover {
  transform:translateY(-1px);
  box-shadow:0 4px 16px rgba(52,199,89,.35);
}

#btn-enviar-ejecutivo {
  background:linear-gradient(135deg,#2F6FED,#1F55C9) !important;
  color:#fff !important;border:none !important;
  border-radius:8px !important;
  font-size:.76rem;font-weight:600;padding:6px 16px;margin-left:6px;
  transition:all .2s var(--sb-ease);
  display:inline-flex;align-items:center;gap:6px;
}
#btn-enviar-ejecutivo:hover { transform:translateY(-1px);box-shadow:0 4px 16px rgba(47,111,237,.35); }
#btn-enviar-ejecutivo:disabled { opacity:.6;cursor:wait;transform:none;box-shadow:none; }

/* ══ FILTROS DE DIMENSIÓN ══ */
.filter-bar {
  margin-top:14px;
  padding-top:14px;
  border-top:1px solid var(--sb-border);
}
.filter-bar-label {
  font-size:.74rem;font-weight:600;color:var(--sb-muted);
  display:flex;align-items:center;gap:5px;
  white-space:nowrap;
}
.dimfilter { position:relative;display:inline-block; }
.dimfilter-btn {
  font-size:.72rem;font-weight:600;padding:5px 14px 5px 14px;
  border-radius:20px;color:var(--sb-muted);
  border:1.5px solid var(--sb-border);background:var(--sb-surface);
  cursor:pointer;display:inline-flex;align-items:center;gap:6px;
  transition:all .18s var(--sb-ease);
  white-space:nowrap;
}
.dimfilter-btn:hover {
  border-color:var(--sb-primary);
  color:var(--sb-primary);
  background:var(--sb-primary-soft);
}
.dimfilter-btn.active {
  background:var(--sb-primary-light);
  border-color:var(--sb-primary);
  color:var(--sb-primary-dark);
  font-weight:700;
  box-shadow:0 2px 8px rgba(108,99,255,.12);
}
.dimfilter-btn .dimfilter-count {
  background:var(--sb-primary);color:#fff;border-radius:10px;
  font-size:.62rem;font-weight:700;padding:0 7px;
  line-height:16px;min-width:16px;text-align:center;
}

/* Panel flotante de filtros */
.dimfilter-panel {
  display:none;position:fixed;z-index:999999;
  width:250px;max-height:320px;
  background:var(--sb-surface);
  border:1px solid var(--sb-border);
  border-radius:var(--sb-radius-sm);
  box-shadow:var(--sb-shadow-lg);
  overflow:hidden;flex-direction:column;
}
.dimfilter-panel.open { display:flex;animation:scaleIn .18s var(--sb-ease) both;transform-origin:top left; }
.dimfilter-search {
  border:none;border-bottom:1px solid var(--sb-border);
  padding:10px 12px;font-size:.75rem;
  outline:none;width:100%;
  background:var(--sb-surface-alt);
  font-family:inherit;
}
.dimfilter-search::placeholder { color:var(--sb-muted-light); }
.dimfilter-actions {
  display:flex;gap:6px;padding:7px 12px;
  border-bottom:1px solid var(--sb-border);
}
.dimfilter-actions button {
  font-size:.67rem;border:none;
  background:var(--sb-primary-light);
  color:var(--sb-primary);border-radius:6px;
  padding:4px 10px;font-weight:600;cursor:pointer;
  transition:all .14s var(--sb-ease);
}
.dimfilter-actions button:hover { background:var(--sb-primary);color:#fff; }
.dimfilter-list { overflow-y:auto;padding:4px 8px;flex:1; }
.dimfilter-item {
  display:flex;align-items:center;gap:8px;
  font-size:.74rem;color:var(--sb-ink);
  padding:6px 8px;border-radius:8px;cursor:pointer;
  transition:background .12s;
}
.dimfilter-item:hover { background:var(--sb-surface-alt); }
.dimfilter-item input { accent-color:var(--sb-primary);cursor:pointer; }
.dimfilter-empty { font-size:.7rem;color:var(--sb-muted-light);padding:12px;text-align:center; }

#btn-clear-filters {
  font-size:.7rem;color:var(--sb-warm);
  background:var(--sb-warm-light);border:1px solid #FFD6D6;
  cursor:pointer;font-weight:600;display:none;
  align-items:center;gap:4px;padding:4px 12px;
  border-radius:16px;transition:all .15s;
  white-space:nowrap;
}
#btn-clear-filters.show { display:inline-flex;animation:fadeIn .2s; }
#btn-clear-filters:hover {
  background:var(--sb-red-light);
  border-color:var(--sb-red);
  color:var(--sb-red);
}

/* ══ TABS ── diseño moderno con indicador ══ */
.nav-tabs {
  border-bottom:1px solid var(--sb-border);
  gap:0;padding:0 0 0 0;
  background:var(--sb-surface-alt);
  border-radius:var(--sb-radius) var(--sb-radius) 0 0;
  overflow:hidden;
}
.nav-tabs .nav-item { margin:0; }
.nav-tabs .nav-link {
  color:var(--sb-muted);font-size:.82rem;font-weight:600;
  padding:12px 22px;border:none;border-radius:0;
  transition:all .2s var(--sb-ease);
  position:relative;background:transparent;
  margin:0;display:flex;align-items:center;gap:7px;
}
.nav-tabs .nav-link i { font-size:1.05rem; }
.nav-tabs .nav-link::after {
  content:'';position:absolute;bottom:0;left:50%;right:50%;
  height:3px;background:var(--sb-primary);
  border-radius:3px 3px 0 0;
  transition:all .25s var(--sb-ease);
}
.nav-tabs .nav-link:hover { color:var(--sb-primary);background:var(--sb-primary-soft); }
.nav-tabs .nav-link.active { color:var(--sb-primary-dark);font-weight:700;background:var(--sb-surface); }
.nav-tabs .nav-link.active::after { left:20%;right:20%; }

/* ══ PANEL DE CONFIGURACIÓN ── glassmorphism ══ */
.pv-panel {
  border:1px solid var(--sb-border);
  border-radius:var(--sb-radius);
  overflow:hidden;
  background:var(--sb-surface);
  transition:box-shadow .25s var(--sb-ease);
}
.pv-panel:hover { box-shadow:var(--sb-shadow); }
.pv-panel-toggle {
  width:100%;display:flex;align-items:center;gap:10px;
  padding:12px 16px;
  background:linear-gradient(135deg,var(--sb-primary-soft),var(--sb-surface-alt));
  border:none;cursor:pointer;
  font-size:.78rem;font-weight:600;color:var(--sb-ink);text-align:left;
  transition:background .2s var(--sb-ease);
}
.pv-panel-toggle:hover { background:var(--sb-primary-soft); }
.pv-panel-toggle i:first-child { color:var(--sb-primary);font-size:1rem; }
.pv-panel-summary {
  flex:1;font-weight:400;color:var(--sb-muted);font-size:.72rem;
  overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
}
.pv-panel-chevron { transition:transform .25s var(--sb-ease);color:var(--sb-muted);font-size:1.1rem; }
.pv-panel.collapsed .pv-panel-chevron { transform:rotate(-90deg); }
.pv-panel .pivot-config {
  margin:0 !important;border:none;border-top:1px solid var(--sb-border);border-radius:0;
  max-height:400px;opacity:1;
  transition:max-height .3s var(--sb-ease), opacity .25s var(--sb-ease), padding .3s var(--sb-ease);
}
.pv-panel.collapsed .pivot-config {
  max-height:0 !important;opacity:0;padding-top:0 !important;padding-bottom:0 !important;
  border-top:none;overflow:hidden;
}

/* Config body */
.pivot-config {
  display:flex;align-items:stretch;gap:10px;flex-wrap:nowrap;overflow-x:auto;
  background:var(--sb-surface-warm);
  padding:14px;
}
.pool-col  { display:flex;flex-direction:row;gap:10px;flex:0 0 auto; }
.zones-col { display:flex;flex-direction:row;gap:10px;flex:1 1 auto;flex-wrap:nowrap;min-width:0; }
.zones-col .pv-box { flex:1 1 0;min-width:0; }

.pv-box {
  background:var(--sb-surface);
  border:1px solid var(--sb-border);
  border-radius:var(--sb-radius-sm);
  display:flex;flex-direction:column;overflow:hidden;
  transition:box-shadow .2s var(--sb-ease);
}
.pv-box:hover { box-shadow:0 2px 12px rgba(30,42,58,.05); }
.pool-dims  { width:270px; }
.pool-measures { width:270px; }
.pv-box .pv-head {
  font-size:.61rem;font-weight:700;color:var(--sb-muted-light);
  text-transform:uppercase;letter-spacing:.06em;
  padding:6px 10px;
  border-bottom:1px solid var(--sb-border);
  display:flex;align-items:center;gap:5px;white-space:nowrap;
}
.pv-box .pv-head i { font-size:.85rem; }
.pv-box .zone-body {
  flex:1;min-height:38px;padding:7px 8px;display:flex;flex-wrap:wrap;
  align-content:flex-start;gap:5px;overflow-y:auto;
  transition:background .2s var(--sb-ease);
}

.zone-rows   .pv-head { background:#FFF5E6; color:#D4942B; }
.zone-cols   .pv-head { background:#E6F7F5; color:#3AB09A; }
.zone-values .pv-head { background:#E8F8ED; color:#28A745; }
.zone-rows   .zone-body.pv-drop { background:#FFFBF0; }
.zone-cols   .zone-body.pv-drop { background:#F0FCFA; }
.zone-values .zone-body.pv-drop { background:#F0FCF5; }

/* Chips */
.pivot-chip {
  display:inline-flex;align-items:center;gap:4px;
  font-size:.69rem;font-weight:600;padding:3px 10px;
  border-radius:20px;cursor:grab;user-select:none;
  border:1.5px solid #DCDAF5;
  background:var(--sb-surface);color:var(--sb-ink);
  transition:all .15s var(--sb-ease);white-space:nowrap;
}
.pivot-chip:hover {
  border-color:var(--sb-primary);
  box-shadow:0 2px 8px rgba(108,99,255,.15);
  transform:translateY(-1px);
}
.pivot-chip:active { cursor:grabbing; }
.pivot-chip.chip-measure { border-color:#B8E6C8; }
.zone-rows   .pivot-chip { background:#FFF8EC;border-color:#F5C26B;color:#B87A0A; }
.zone-cols   .pivot-chip { background:#E6F7F5;border-color:#7DD4C0;color:#2A8A78; }
.zone-values .pivot-chip { background:#E8F8ED;border-color:#7FD99A;color:#1F8B3A; }
.pivot-chip .chip-grip { opacity:.35;font-size:.85em; }

.agg-select {
  display:none;border:none;background:rgba(255,255,255,.7);
  color:#1F8B3A;font-size:.63rem;font-weight:700;
  border-radius:6px;padding:1px 3px;outline:none;cursor:pointer;
}
#zone-values .agg-select { display:inline-block; }

.sortable-ghost { opacity:.3;background:var(--sb-primary-light) !important; }
.sortable-drag  { opacity:.95;transform:rotate(2deg); }

.pv-hint { font-size:.68rem;color:var(--sb-muted-light);font-style:italic;padding:4px 2px; }
.pv-chevron { color:var(--sb-primary);font-weight:700;cursor:pointer;display:inline-block;transition:transform .15s; }

#btn-reset {
  font-size:.7rem;border:1.5px solid var(--sb-border);
  color:var(--sb-muted);border-radius:var(--sb-radius-sm);
  white-space:nowrap;padding:6px 14px;background:var(--sb-surface);
  transition:all .18s var(--sb-ease);
  display:inline-flex;align-items:center;gap:5px;
}
#btn-reset:hover {
  border-color:var(--sb-primary) !important;
  color:var(--sb-primary) !important;
  background:var(--sb-primary-light);
  box-shadow:0 2px 8px rgba(108,99,255,.1);
}

/* ══ AG GRID ── tema quartz refinado ══ */
.ag-theme-quartz {
  --ag-font-family: 'Inter','Public Sans',sans-serif;
  --ag-font-size: 12.5px;
  --ag-background-color: var(--sb-surface);
  --ag-header-background-color: var(--sb-surface-alt);
  --ag-header-foreground-color: var(--sb-ink);
  --ag-odd-row-background-color: #FAFAFE;
  --ag-row-hover-color: var(--sb-primary-soft);
  --ag-border-color: var(--sb-border);
  --ag-header-column-separator-color: var(--sb-border);
  --ag-row-border-color: #F0F2F8;
  --ag-cell-horizontal-border: var(--sb-border);
  --ag-selected-row-background-color: var(--sb-primary-light);
  --ag-range-selection-border-color: var(--sb-primary);
  --ag-accent-color: var(--sb-primary);
  --ag-borders: solid 1px;
  --ag-border-radius: var(--sb-radius-sm);
  --ag-wrapper-border-radius: 0 0 var(--sb-radius-sm) var(--sb-radius-sm);
  border:1px solid var(--sb-border) !important;
}
.ag-theme-quartz .ag-header-cell-label { font-weight:600; }
.ag-theme-quartz .ag-header-group-cell {
  background: linear-gradient(135deg, #EEECFF, #F5F3FF) !important;
  color: var(--sb-primary-dark) !important;
  border-bottom:2px solid var(--sb-primary-light) !important;
}
.ag-theme-quartz .ag-header-group-cell-label {
  justify-content:center;font-weight:700 !important;
  font-size:.78rem;letter-spacing:-.01em;
}
.ag-theme-quartz .ag-cell {
  display:flex;align-items:center;transition:background-color .12s;
  padding:0 8px;
}
.ag-theme-quartz .ag-row-hover .ag-cell { background-color:var(--sb-primary-soft) !important; }
.ag-theme-quartz .ag-row { border-bottom:1px solid #F0F2F8 !important; }

/* Data pills for AG Grid */
.sb-pill {
  display:inline-flex;align-items:center;padding:2px 10px;
  border-radius:20px;
  font-size:.73rem;font-weight:600;line-height:1.5;
}
.sb-pill-money  { background:var(--sb-primary-light);color:var(--sb-primary-dark); }
.sb-pill-pos    { background:var(--sb-green-light);color:#1A7D3A; }
.sb-pill-neg    { background:var(--sb-red-light);color:#CC4444; }
.sb-pill-neutral{ background:var(--sb-surface-alt);color:var(--sb-muted); }

/* Grid containers */
#grid-pivot   { width:100%; }
#grid-detalle { height:calc(100vh - 310px);min-height:400px; }

/* Tab content cards */
.tab-card {
  border-radius:0 0 var(--sb-radius) var(--sb-radius);
  border-top:none;
  border:1px solid var(--sb-border);
  background:var(--sb-surface);
  position:relative;
  overflow:hidden;
}

/* Loader */
.tab-loader {
  display:none;position:absolute;inset:0;
  background:rgba(255,255,255,.92);
  z-index:10;align-items:center;justify-content:center;
  animation:fadeIn .2s;backdrop-filter:blur(2px);
}
.tab-loader.show { display:flex; }
.tab-loader .loader-icon {
  width:48px;height:48px;
  border:3px solid var(--sb-border);
  border-top-color:var(--sb-primary);
  border-radius:50%;
  animation:spin .7s linear infinite;
  margin-bottom:10px;
}
.tab-loader .loader-text {
  color:var(--sb-muted);font-size:.85rem;font-weight:500;
}

/* Total rows styling */
.ag-row-total {
  font-weight:800 !important;
  background: linear-gradient(135deg, #EEECFF, #F5F3FF) !important;
  border-top:2px solid var(--sb-primary-light) !important;
}
.ag-row-group-0 {
  font-weight:700 !important;
  background:#F8F9FE !important;
}
.ag-row-group {
  font-weight:600 !important;
  background:#FAFAFE !important;
}

/* Barra de cumplimiento en detalle */
.cumpl-bar {
  display:flex;align-items:center;gap:6px;width:100%;
}
.cumpl-track {
  flex:1;height:6px;border-radius:3px;
  background:#ECEEF5;overflow:hidden;
}
.cumpl-fill {
  height:100%;border-radius:3px;
  transition:width .4s var(--sb-ease);
}
.cumpl-label {
  font-size:.73rem;font-weight:600;white-space:nowrap;min-width:38px;
}

/* ══════════════════════════════════════════════════════════
   RESPONSIVE
   ══════════════════════════════════════════════════════════ */
@media (max-width: 992px) {
  .pivot-config { flex-direction:column; }
  .pool-col { flex-direction:row;width:100%; }
  .pool-dims,.pool-measures { flex:1 1 0;width:auto; }
  .zones-col { min-width:0; }
  .pivot-config-footer { justify-content:center; }
  .header-controls { margin-left:0;width:100%;justify-content:flex-end; }
}

@media (max-width: 768px) {
  .container-p-y { padding-left:.6rem !important;padding-right:.6rem !important; }
  .filter-card .card-body { padding:12px !important; }
  .filter-card .card-header { padding:12px 14px;flex-direction:column;align-items:stretch; }
  .periodo-pill { font-size:.7rem;padding:5px 11px; }
  .filter-bar { overflow-x:auto;flex-wrap:nowrap !important;-webkit-overflow-scrolling:touch;padding-bottom:8px; }
  .filter-bar::-webkit-scrollbar { height:4px; }
  #dimfilters-container { flex-wrap:nowrap; }
  .dimfilter-btn { flex-shrink:0; }
  .dimfilter-panel { width:220px;left:auto;right:0; }
  .header-controls { justify-content:flex-start;flex-wrap:wrap; }

  .nav-tabs { flex-wrap:nowrap;overflow-x:auto;-webkit-overflow-scrolling:touch; }
  .nav-tabs .nav-link { white-space:nowrap;padding:10px 16px;font-size:.78rem; }

  .pv-panel .pivot-config { max-height:none;overflow:visible;padding:10px;gap:8px; }
  .pool-col { display:block; }
  .pool-col .pv-box { width:100%!important;margin-bottom:8px; }
  .pool-dims,.pool-measures { width:100%; }
  .zones-col { flex-direction:column; }
  .zones-col .pv-box { flex:1 1 auto;min-width:0; }
  .pivot-config-footer { justify-content:center !important; }

  #grid-detalle { height:55vh;min-height:300px; }
}

@media (max-width: 480px) {
  #lbl-rango { display:none; }
  .periodo-pill { font-size:.66rem;padding:4px 9px; }
  .badge-info { display:none; }
}

/* ══════════════════════════════════════════════════════════
   DARK MODE – Overrides para reporte
   ══════════════════════════════════════════════════════════ */
[data-theme="dark"] {
  --sb-primary:       #8B83FF;
  --sb-primary-dark:  #9E97FF;
  --sb-primary-light: #2D2A5C;
  --sb-primary-soft:  #25224F;
  --sb-accent:        #5DD4BE;
  --sb-accent-dark:   #48C9B0;
  --sb-accent-light:  #1E3D38;
  --sb-warm:          #FF8A80;
  --sb-warm-light:    #3D2428;
  --sb-amber:         #F5A623;
  --sb-amber-light:   #3D2E14;
  --sb-ink:           #E2E6F0;
  --sb-muted:         #8B90A8;
  --sb-muted-light:   #6B7088;
  --sb-border:        #2E3450;
  --sb-surface:       #1F2438;
  --sb-surface-alt:   #282E44;
  --sb-surface-warm:  #1F2438;
  --sb-green:         #4ADE80;
  --sb-green-light:   #1A3D28;
  --sb-red:           #F87171;
  --sb-red-light:     #3D2028;
  --sb-shadow:        0 2px 16px rgba(0,0,0,.3);
  --sb-shadow-md:     0 4px 24px rgba(0,0,0,.35);
  --sb-shadow-lg:     0 8px 40px rgba(0,0,0,.4);
  --sb-row-total-bg:    linear-gradient(135deg, #2D2A5C, #25224F);
  --sb-row-total-border:#4A47A0;
  --sb-row-group-0-bg:  #282E44;
  --sb-row-group-bg:    #24283E;
}

[data-theme="dark"] .filter-card,
[data-theme="dark"] .tab-card,
[data-theme="dark"] .pv-panel {
  background: var(--sb-surface);
  border-color: var(--sb-border);
  box-shadow: var(--sb-shadow);
}
[data-theme="dark"] .filter-card .card-header {
  background: linear-gradient(135deg, #25224F, var(--sb-surface));
  border-color: var(--sb-border);
}
[data-theme="dark"] .header-icon {
  background: var(--sb-primary-light);
  color: var(--sb-primary);
}
[data-theme="dark"] .periodo-group {
  background: var(--sb-surface-alt);
}
[data-theme="dark"] .periodo-pill {
  color: var(--sb-muted) !important;
}
[data-theme="dark"] .periodo-pill:hover {
  color: var(--sb-primary) !important;
  background: var(--sb-primary-light) !important;
}
[data-theme="dark"] .periodo-pill.active {
  background: var(--sb-surface) !important;
  color: var(--sb-primary) !important;
  box-shadow: 0 1px 6px rgba(139,131,255,.2);
}
[data-theme="dark"] .badge-info {
  background: var(--sb-primary-light);
  color: var(--sb-primary);
}
[data-theme="dark"] .live-toggle {
  background: var(--sb-surface-alt);
  color: var(--sb-muted);
}
[data-theme="dark"] #sel-live {
  background: var(--sb-surface);
  border-color: var(--sb-border);
  color: var(--sb-muted);
}
[data-theme="dark"] .filter-bar {
  border-color: var(--sb-border);
}
[data-theme="dark"] .filter-bar-label {
  color: var(--sb-muted);
}
[data-theme="dark"] .dimfilter-btn {
  border-color: var(--sb-border);
  background: var(--sb-surface);
  color: var(--sb-muted);
}
[data-theme="dark"] .dimfilter-btn:hover {
  border-color: var(--sb-primary);
  color: var(--sb-primary);
  background: var(--sb-primary-soft);
}
[data-theme="dark"] .dimfilter-btn.active {
  background: var(--sb-primary-light);
  border-color: var(--sb-primary);
  color: var(--sb-primary);
  box-shadow: 0 2px 8px rgba(139,131,255,.12);
}
[data-theme="dark"] .dimfilter-panel {
  background: var(--sb-surface);
  border-color: var(--sb-border);
  box-shadow: var(--sb-shadow-lg);
}
[data-theme="dark"] .dimfilter-search {
  background: var(--sb-surface-alt);
  border-color: var(--sb-border);
  color: var(--sb-ink);
}
[data-theme="dark"] .dimfilter-actions button {
  background: var(--sb-primary-light);
  color: var(--sb-primary);
}
[data-theme="dark"] .dimfilter-actions button:hover {
  background: var(--sb-primary);
  color: #fff;
}
[data-theme="dark"] .dimfilter-item {
  color: var(--sb-ink);
}
[data-theme="dark"] .dimfilter-item:hover {
  background: var(--sb-surface-alt);
}
[data-theme="dark"] #btn-clear-filters {
  background: var(--sb-warm-light);
  border-color: #3D2428;
  color: var(--sb-warm);
}
[data-theme="dark"] #btn-clear-filters:hover {
  background: var(--sb-red-light);
  border-color: var(--sb-red);
  color: var(--sb-red);
}
[data-theme="dark"] .nav-tabs {
  background: var(--sb-surface-alt);
  border-color: var(--sb-border);
}
[data-theme="dark"] .nav-tabs .nav-link {
  color: var(--sb-muted);
}
[data-theme="dark"] .nav-tabs .nav-link:hover {
  color: var(--sb-primary);
  background: var(--sb-primary-soft);
}
[data-theme="dark"] .nav-tabs .nav-link.active {
  color: var(--sb-primary);
  background: var(--sb-surface);
}
[data-theme="dark"] .pv-panel-toggle {
  background: linear-gradient(135deg, var(--sb-primary-soft), var(--sb-surface-alt));
  color: var(--sb-ink);
}
[data-theme="dark"] .pv-panel-toggle:hover {
  background: var(--sb-primary-soft);
}
[data-theme="dark"] .pivot-config {
  background: var(--sb-surface-alt);
  border-color: var(--sb-border);
}
[data-theme="dark"] .pivot-config-footer {
  background: var(--sb-surface-alt);
  border-color: var(--sb-border);
}
[data-theme="dark"] .pv-box {
  background: var(--sb-surface);
  border-color: var(--sb-border);
}
[data-theme="dark"] .pv-box .pv-head {
  border-color: var(--sb-border);
}
[data-theme="dark"] .zone-rows .pv-head { background: #3D2E14; color: var(--sb-amber); }
[data-theme="dark"] .zone-cols .pv-head { background: #1E3D38; color: var(--sb-accent); }
[data-theme="dark"] .zone-values .pv-head { background: #1A3D28; color: var(--sb-green); }
[data-theme="dark"] .zone-rows .zone-body.pv-drop { background: #2A2010; }
[data-theme="dark"] .zone-cols .zone-body.pv-drop { background: #102826; }
[data-theme="dark"] .zone-values .zone-body.pv-drop { background: #102818; }
[data-theme="dark"] .pivot-chip {
  border-color: #3A3860;
  background: var(--sb-surface);
  color: var(--sb-ink);
}
[data-theme="dark"] .zone-rows .pivot-chip { background: #3D2E14; border-color: #6B5220; color: #F5C26B; }
[data-theme="dark"] .zone-cols .pivot-chip { background: #1E3D38; border-color: #2A6B5E; color: #7DD4C0; }
[data-theme="dark"] .zone-values .pivot-chip { background: #1A3D28; border-color: #286B3A; color: #7FD99A; }
[data-theme="dark"] .pivot-chip:hover {
  box-shadow: 0 2px 8px rgba(139,131,255,.2);
}
[data-theme="dark"] #btn-reset {
  border-color: var(--sb-border);
  color: var(--sb-muted);
  background: var(--sb-surface);
}
[data-theme="dark"] #btn-reset:hover {
  border-color: var(--sb-primary) !important;
  color: var(--sb-primary) !important;
  background: var(--sb-primary-light);
}

/* Dark mode AG Grid overrides */
[data-theme="dark"] .ag-theme-quartz {
  --ag-background-color: var(--sb-surface);
  --ag-header-background-color: var(--sb-surface-alt);
  --ag-odd-row-background-color: #1C2135;
  --ag-row-hover-color: var(--sb-primary-soft);
  --ag-border-color: var(--sb-border);
  --ag-row-border-color: #282E44;
  --ag-header-foreground-color: var(--sb-ink);
  --ag-header-column-separator-color: var(--sb-border);
  --ag-cell-horizontal-border: var(--sb-border);
  --ag-foreground-color: var(--sb-ink);
  --ag-data-color: var(--sb-ink);
  --ag-secondary-foreground-color: var(--sb-muted);
}
[data-theme="dark"] .ag-theme-quartz .ag-header-group-cell {
  background: linear-gradient(135deg, #25224F, #2D2A5C) !important;
  color: var(--sb-primary) !important;
  border-bottom: 2px solid var(--sb-primary-light) !important;
}
[data-theme="dark"] .ag-theme-quartz .ag-row {
  border-bottom: 1px solid #282E44 !important;
  color: var(--sb-ink);
}
[data-theme="dark"] .ag-theme-quartz .ag-row:not(.ag-row-first) .ag-cell {
  color: var(--sb-ink);
}
[data-theme="dark"] .ag-theme-quartz .ag-cell {
  color: var(--sb-ink);
}
[data-theme="dark"] .ag-theme-quartz .ag-header-cell-label {
  color: var(--sb-ink);
}
[data-theme="dark"] .ag-theme-quartz .ag-pinned-left-header .ag-header-cell-label {
  color: var(--sb-ink);
}
[data-theme="dark"] .ag-theme-quartz .ag-row-hover .ag-cell {
  background-color: var(--sb-primary-soft) !important;
}
[data-theme="dark"] .sb-pill-money {
  background: var(--sb-primary-light);
  color: var(--sb-primary);
}
[data-theme="dark"] .sb-pill-pos {
  background: var(--sb-green-light);
  color: #4ADE80;
}
[data-theme="dark"] .sb-pill-neg {
  background: var(--sb-red-light);
  color: #F87171;
}
[data-theme="dark"] .sb-pill-neutral {
  background: var(--sb-surface-alt);
  color: var(--sb-muted);
}
[data-theme="dark"] .cumpl-track {
  background: #2E3450;
}
[data-theme="dark"] .tab-loader {
  background: rgba(31,36,56,.9);
}
[data-theme="dark"] .tab-loader .loader-icon {
  border-color: var(--sb-border);
  border-top-color: var(--sb-primary);
}
[data-theme="dark"] .tab-loader .loader-text {
  color: var(--sb-muted);
}
</style>
