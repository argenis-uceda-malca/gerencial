@extends('layouts.base')
@section('title', 'Seguimiento diario por tienda')

@push('styles')
@include('dashboard.partials.pivot-estilos')
<style>
.sg-note{font-size:.72rem;color:var(--sb-muted);margin:6px 2px 0}
.sg-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:14px 0}
.sg-kpi{background:var(--sb-surface);border:1px solid var(--sb-border);border-radius:12px;padding:12px 14px}
.sg-kpi .l{font-size:11px;color:var(--sb-muted);text-transform:uppercase;letter-spacing:.04em}
.sg-kpi .v{font-size:20px;font-weight:700;color:var(--sb-ink);margin-top:2px}
.sg-kpi.warn .v{color:#b45309}.sg-kpi.bad .v{color:#dc2626}
.sg-wrap{background:var(--sb-surface);border:1px solid var(--sb-border);border-radius:12px;overflow:auto;max-height:68vh}
.sg-t{border-collapse:separate;border-spacing:0;width:100%;font-size:12.5px;white-space:nowrap}
.sg-t th{position:sticky;top:0;background:var(--sb-surface-alt);padding:8px 10px;text-align:right;cursor:pointer;z-index:1;border-bottom:1px solid var(--sb-border)}
.sg-t th.t,.sg-t td.t{text-align:left}
.sg-t td{padding:6px 10px;text-align:right;border-bottom:1px solid var(--sb-border)}
.sg-red{color:#dc2626;font-weight:600}.sg-green{color:#15803d;font-weight:600}.sg-na{color:#94A3B8}
.sg-obs{color:#b45309;font-size:11.5px}
.sg-btn{display:inline-flex;align-items:center;gap:5px;padding:5px 11px;border:1px solid var(--sb-border);border-radius:8px;background:var(--sb-surface);color:var(--sb-ink);font-size:.75rem;font-weight:600;text-decoration:none;cursor:pointer}
.sg-btn:hover{background:var(--sb-primary-soft);color:var(--sb-primary)}
.sg-date{border:1px solid var(--sb-border);border-radius:8px;padding:4px 8px;font-size:.75rem;background:var(--sb-surface);color:var(--sb-ink)}

#grid-pivot{height:calc(100vh - 110px);min-height:420px;width:100%}
.sg-wrap{max-height:calc(100vh - 190px)!important;min-height:300px}

/* CTA del botón flotante: pulso + chip de conteo + globo de invitación */
.sd-tab{background:linear-gradient(180deg,#7c6cff,#5b4bdb)!important;padding:16px 10px!important;animation:sdPulse 2.2s ease-in-out infinite}
.sd-tab i.bx-buildings{font-size:1.25rem}
.sd-tab .sd-badge-n{background:#fff;color:#5b4bdb;border-radius:10px;font-size:.68rem;font-weight:800;padding:2px 6px;line-height:1.2}
.sd-tab .sd-bubble{position:absolute;right:calc(100% + 12px);top:50%;transform:translateY(-50%);white-space:nowrap;background:#0f172a;color:#fff;
  font-size:.78rem;font-weight:600;padding:8px 12px;border-radius:10px;box-shadow:0 6px 18px rgba(15,23,42,.3);animation:sdBubble 3s ease-in-out infinite;pointer-events:none}
.sd-tab .sd-bubble:after{content:"";position:absolute;left:100%;top:50%;margin-top:-6px;border:6px solid transparent;border-left-color:#0f172a}
.sd-tab .sd-bubble b{color:#fbbf24}
.sd-drawer:not(.collapsed) ~ .sd-tab{animation:none}
.sd-drawer:not(.collapsed) ~ .sd-tab .sd-bubble{display:none}
.sd-tab.visto .sd-bubble{display:none}
@keyframes sdPulse{0%,100%{box-shadow:-4px 4px 14px rgba(15,23,42,.2),0 0 0 0 rgba(124,108,255,.55)}50%{box-shadow:-4px 4px 14px rgba(15,23,42,.2),0 0 0 12px rgba(124,108,255,0)}}
@keyframes sdBubble{0%,100%{transform:translateY(-50%) translateX(0)}50%{transform:translateY(-50%) translateX(-6px)}}

/* Detalle por SKU */
.sku-tools{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.sku-seg{width:auto}.sku-seg button{padding:5px 12px;white-space:nowrap}
#grid-sku{height:calc(100vh - 250px);min-height:380px;width:100%}
#grid-det{height:calc(100vh - 220px);min-height:380px;width:100%}

.pv-head-bar{display:flex;align-items:center;background:linear-gradient(135deg,var(--sb-primary-soft),var(--sb-surface-alt))}
.pv-head-bar .pv-panel-toggle{flex:1;min-width:0;width:auto}
.pv-head-bar #btn-reset{margin:0 12px 0 0;flex:0 0 auto;white-space:nowrap}
/* ══ Panel flotante (desde la derecha): Detalle por sucursal ══ */
.sg-layout{display:block}
.sg-main{min-width:0}
.sd-drawer{position:fixed;top:0;right:0;bottom:0;width:430px;max-width:94vw;z-index:1090;display:flex;flex-direction:column;
  background:var(--sb-surface);border-left:1px solid var(--sb-border);box-shadow:-12px 0 32px rgba(15,23,42,.18);
  transform:translateX(0);transition:transform .25s ease}
.sd-drawer.collapsed{transform:translateX(105%);box-shadow:none}
.sd-toggle{display:flex;align-items:center;gap:8px;width:100%;padding:14px 16px;border:0;background:var(--sb-surface-alt,#f8fafc);
  font-size:.85rem;font-weight:700;color:var(--sb-ink);cursor:pointer;text-align:left;border-bottom:1px solid var(--sb-border);flex:0 0 auto}
.sd-toggle:hover{color:var(--sb-primary)}
.sd-toggle .sd-chev{margin-left:auto;font-size:1.2rem}
.sd-tab{position:fixed;right:0;top:50%;transform:translateY(-50%);z-index:1100;display:flex;flex-direction:column;align-items:center;gap:8px;
  padding:14px 8px;border:1px solid var(--sb-border);border-right:0;border-radius:10px 0 0 10px;background:var(--sb-primary,#6c63ff);color:#fff;
  cursor:pointer;box-shadow:-4px 4px 14px rgba(15,23,42,.2);font-size:.78rem;font-weight:700}
.sd-tab .sd-ttl{writing-mode:vertical-rl;transform:rotate(180deg)}
.sd-tab:hover{filter:brightness(1.08)}
.sd-tab{transition:right .25s ease}
.sd-drawer:not(.collapsed) ~ .sd-tab{right:430px}
@media (max-width:480px){.sd-drawer:not(.collapsed) ~ .sd-tab{display:none}}
.sd-body{display:flex;flex-direction:column;min-height:0;flex:1}
.sd-tools{padding:10px 12px;display:flex;flex-direction:column;gap:8px;border-bottom:1px solid var(--sb-border)}
.sd-tools input,.sd-tools select{width:100%;height:32px;border:1px solid var(--sb-border);border-radius:8px;padding:0 10px;font-size:.78rem;background:var(--sb-surface);color:var(--sb-ink)}
.sd-seg{display:flex;background:#F1F5F9;border-radius:8px;padding:2px;gap:2px}
.sd-seg button{flex:1;border:0;background:transparent;font-size:.7rem;font-weight:700;color:#64748b;padding:5px 4px;border-radius:6px;cursor:pointer}
.sd-seg button.active{background:#fff;color:#0f172a;box-shadow:0 1px 3px rgba(15,23,42,.12)}
.sd-seg .n{font-size:.62rem;background:rgba(100,116,139,.15);padding:0 6px;border-radius:8px;margin-left:3px}
.sd-count{font-size:.7rem;color:#64748b}
.sd-list{overflow-y:auto;padding:10px 12px;display:flex;flex-direction:column;gap:12px;flex:1}
.sd-empty{text-align:center;color:#64748b;font-size:.8rem;padding:30px 8px}
.sd-card{flex:0 0 auto;border:1px solid var(--sb-border);border-radius:10px;overflow:hidden;background:var(--sb-surface);border-top:3px solid #94a3b8}
.sd-card.up{border-top-color:#16a34a}.sd-card.down{border-top-color:#ef4444}
.sd-top{display:flex;justify-content:space-between;align-items:flex-start;gap:8px;padding:10px 12px 6px}
.sd-name{font-size:.84rem;font-weight:800;color:var(--sb-ink);line-height:1.2}
.sd-canal{font-size:.66rem;color:#64748b}
.sd-badge{font-size:.6rem;font-weight:800;text-transform:uppercase;padding:3px 8px;border-radius:12px;white-space:nowrap;color:#fff;background:#94a3b8}
.sd-badge.up{background:#16a34a}.sd-badge.down{background:#ef4444}
.sd-stats{display:grid;grid-template-columns:repeat(5,1fr);border-top:1px solid var(--sb-border);border-bottom:1px solid var(--sb-border)}
.sd-stat{padding:7px 2px;text-align:center;border-right:1px solid var(--sb-border);min-width:0}
.sd-stat:last-child{border-right:0}
.sd-stat .l{font-size:.55rem;font-weight:700;color:#94a3b8;text-transform:uppercase}
.sd-stat .v{font-size:.78rem;font-weight:700;color:var(--sb-ink);margin-top:1px;white-space:nowrap}
.sd-stat .x{font-size:.58rem;font-weight:800;margin-top:1px}
.sd-stat .x.pos{color:#16a34a}.sd-stat .x.neg{color:#ef4444}.sd-stat .x.na{color:#94a3b8;font-weight:500}
.sd-bars{padding:8px 12px 2px}
.sd-bars .t{font-size:.6rem;font-weight:800;color:#64748b;text-transform:uppercase;margin-bottom:5px}
.sd-hrow{display:flex;align-items:center;gap:6px;margin-bottom:4px}
.sd-hrow .yr{width:30px;font-size:.64rem;font-weight:700;color:#64748b}
.sd-htrack{flex:1;height:17px;background:#F1F5F9;border-radius:5px;overflow:hidden}
.sd-hfill{height:100%;display:flex;align-items:center;justify-content:flex-end;padding-right:6px;font-size:.64rem;font-weight:700;color:#fff;min-width:44px;border-radius:5px}
.sd-hfill.y25{background:#dbeafe;color:#1d4ed8}.sd-hfill.up{background:#0d9488}.sd-hfill.down{background:#ef4444}
.sd-foot{padding:6px 12px 10px;font-size:.68rem;color:#64748b;line-height:1.35}
.sd-gap{font-weight:800;margin-right:6px}.sd-gap.pos{color:#0d9488}.sd-gap.neg{color:#dc2626}
.sd-na{font-size:.7rem;color:#64748b;padding:2px 0 4px}
</style>
@endpush

@section('contenido')
<div class="container-xxl flex-grow-1 container-p-y">
<div class="sg-layout">

  {{-- ══ PANEL LATERAL DESPLEGABLE: DETALLE POR SUCURSAL ══ --}}
  <aside class="sd-drawer collapsed" id="sd-drawer">
    <button type="button" class="sd-toggle" id="sd-toggle" title="Detalle por sucursal">
      <i class="bx bx-buildings"></i><span class="sd-ttl">Detalle por sucursal</span><i class="bx bx-x sd-chev"></i>
    </button>
    <div class="sd-body">
      <div class="sd-tools">
        <input type="text" id="sd-q" placeholder="Buscar sucursal…" autocomplete="off">
        <select id="sd-canal"><option value="">Todos los canales</option></select>
        <div class="sd-seg" id="sd-estado">
          <button type="button" data-st="" class="active">Todas<span class="n" id="sd-n-all">0</span></button>
          <button type="button" data-st="down">En caída<span class="n" id="sd-n-down">0</span></button>
          <button type="button" data-st="nodown">Sin caída<span class="n" id="sd-n-nodown">0</span></button>
        </div>
        <div class="sd-count" id="sd-count">FF · TO · Tickets · ATV · CR vs 2025</div>
      </div>
      <div class="sd-list" id="sd-list"><div class="sd-empty">Despliega para cargar…</div></div>
    </div>
  </aside>
  <button type="button" class="sd-tab" id="sd-tab" title="Detalle por sucursal"><span class="sd-bubble">¿Qué tiendas <b>caen</b>? Ver detalle →</span><i class="bx bx-buildings"></i><span class="sd-ttl">Detalle por sucursal</span><span class="sd-badge-n" id="sd-tab-n" style="display:none"></span></button>

  <div class="sg-main">

  {{-- ══ CARD PRINCIPAL ── PERÍODO Y FILTROS ══ --}}
  <div class="card filter-card mb-4">
    <div class="card-header">
      <div class="header-top">
        <div class="header-icon"><i class="bx bx-store-alt"></i></div>
        <div><h5>Seguimiento diario por tienda</h5></div>
        <div class="header-controls">
          <span id="lbl-filas" class="badge-info"></span>
          <span id="lbl-rango" class="text-muted" style="font-size:.73rem;font-weight:500;white-space:nowrap"></span>
          <button id="btn-excel" type="button"><i class="bx bx-file"></i>Exportar tabla</button>
          <a class="sg-btn" id="btn-csv" href="#"><i class="bx bx-download"></i> CSV por tienda</a>
          <a class="sg-btn" id="btn-csv-cat" href="#"><i class="bx bx-download"></i> CSV por categoría</a>
        </div>
      </div>

      <div class="periodo-group">
        @foreach($meses as $m)
          <button class="periodo-pill {{ $loop->last ? 'active' : '' }}" data-ini="{{ $m['ini'] }}" data-fin="{{ $m['fin'] }}">{{ $m['nom'] }}</button>
        @endforeach
        <span style="display:inline-flex;align-items:center;gap:6px;margin-left:10px">
          <input type="date" id="ini" class="sg-date" value="{{ $mesIni }}" max="{{ $ayer }}">
          <input type="date" id="fin" class="sg-date" value="{{ $ayer }}" max="{{ $ayer }}">
          <button class="sg-btn" id="btn-ver" type="button">Aplicar</button>
        </span>
      </div>
    </div>

    <div class="card-body">
      <div class="filter-bar d-flex flex-wrap align-items-center gap-2">
        <span class="filter-bar-label"><i class="bx bx-filter-alt"></i>Filtros:</span>
        <div id="dimfilters-container" class="d-flex flex-wrap gap-2"></div>
        <button id="btn-clear-filters"><i class="bx bx-x"></i> Limpiar</button>
      </div>
      <div class="sg-note">Solo días cerrados (máx. 93 días). Una celda vacía («-») significa sin dato, no cero.
        El tráfico (FF) es por tienda: no tiene marca ni categoría, así que al filtrar por Marca o Categoría no se incluye.
        Devoluciones = notas de crédito.</div>
    </div>
  </div>

  <div class="sg-kpis" id="kpis"></div>

  {{-- ══ TABS ══ --}}
  <ul class="nav nav-tabs" id="mainTabs">
    <li class="nav-item">
      <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-pivot" id="btn-tab-pivot">
        <i class="bx bx-grid-alt"></i>Tabla Dinámica
      </button>
    </li>
    <li class="nav-item">
      <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-detalle" id="btn-tab-detalle">
        <i class="bx bx-table"></i>Detalle diario por tienda
      </button>
    </li>
    <li class="nav-item">
      <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-sku" id="btn-tab-sku">
        <i class="bx bx-barcode"></i>Detalle por SKU
      </button>
    </li>
  </ul>

  <div class="tab-content" style="padding:0;">

    {{-- ══ TAB PIVOT ══ --}}
    <div class="tab-pane fade show active" id="tab-pivot">
      <div class="tab-card">
        <div class="tab-loader show" id="pivot-loader">
          <div class="text-center"><div class="loader-icon"></div><p class="loader-text">Cargando datos…</p></div>
        </div>
        <div class="card-body p-3">
          <div class="pv-panel mb-3">
            <div class="pv-head-bar">
            <button type="button" class="pv-panel-toggle" id="pv-panel-toggle">
              <i class="bx bx-slider-alt"></i>
              <span>Configurar tabla</span>
              <span id="pv-panel-summary" class="pv-panel-summary"></span>
              <i class="bx bx-chevron-down pv-panel-chevron"></i>
            </button>
            <button type="button" id="btn-reset" title="Restablecer la configuración"><i class="bx bx-reset"></i> Restablecer</button>
          </div>
            <div class="pivot-config" id="pivot-config">
              <div class="pool-col">
                <div class="pv-box pool-dims"><div class="pv-head"><i class="bx bx-purchase-tag-alt"></i> Campos</div><div class="zone-body" id="pool-dims"></div></div>
                <div class="pv-box pool-measures"><div class="pv-head"><i class="bx bx-calculator"></i> Métricas</div><div class="zone-body" id="pool-measures"></div></div>
              </div>
              <div class="zones-col">
                <div class="pv-box zone-rows"><div class="pv-head">▼ Filas</div><div class="zone-body" id="zone-rows"></div></div>
                <div class="pv-box zone-cols"><div class="pv-head">▶ Columnas</div><div class="zone-body" id="zone-cols"></div></div>
                <div class="pv-box zone-values"><div class="pv-head">Σ Valores</div><div class="zone-body" id="zone-values"></div></div>
              </div>
            </div>
          </div>
          <div id="grid-pivot" class="ag-theme-quartz"></div>
        </div>
      </div>
    </div>

    {{-- ══ TAB DETALLE ══ --}}
    <div class="tab-pane fade" id="tab-detalle">
      <div class="tab-card">
        <div class="card-body p-3">
          <div class="d-flex gap-2 mb-2">
            <input type="text" id="q" class="sg-date" style="min-width:240px" placeholder="Filtrar tienda, marca, canal…">
            <select id="f-alerta" class="sg-date">
              <option value="">Todas las filas</option>
              <option value="bajo">Cumplimiento &lt; 90%</option>
              <option value="sinmeta">Sin meta</option>
              <option value="sinff">Sin tráfico</option>
              <option value="obs">Con observación</option>
            </select>
            <span class="ms-auto small text-muted align-self-center" id="cnt"></span>
          </div>
          <div id="grid-det" class="ag-theme-quartz"></div>
        </div>
      </div>
    </div>

    {{-- ══ TAB SKU ══ --}}
    <div class="tab-pane fade" id="tab-sku">
      <div class="tab-card">
        <div class="tab-loader" id="sku-loader">
          <div class="text-center"><div class="loader-icon"></div><p class="loader-text">Cargando SKU…</p></div>
        </div>
        <div class="card-body p-3">
          <div class="sku-tools">
            <div class="sd-seg sku-seg" id="sku-nivel">
              <button type="button" data-n="modelo" class="active">Modelo</button>
              <button type="button" data-n="sku">SKU (talla / color)</button>
            </div>
            <select id="sku-tienda" class="sg-date"><option value="">Todas las tiendas</option></select>
            <select id="sku-marca" class="sg-date"><option value="">Todas las marcas</option></select>
            <select id="sku-cat" class="sg-date"><option value="">Todas las categorías</option></select>
            <input type="text" id="sku-q" class="sg-date" style="min-width:210px" placeholder="Código o descripción…">
            <a class="sg-btn ms-auto" id="sku-csv" href="#"><i class="bx bx-download"></i> CSV diario por SKU</a>
          </div>
          <div class="sg-note" id="sku-info" style="margin:6px 2px 8px"></div>
          <div id="grid-sku" class="ag-theme-quartz"></div>
        </div>
      </div>
    </div>

  </div>
  </div>{{-- /sg-main --}}
</div>{{-- /sg-layout --}}
</div>
@endsection

@section('footer')
<script src="{{ asset('assets/js/pivot-engine.js') }}?v=20261027"></script>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/ag-grid-community@31.3.2/dist/ag-grid-community.min.js"></script>

<script>
'use strict';
var URL_PIVOT = @json($urls['pivot']);
var URL_DATA  = @json($urls['data']);
var URL_EXP   = @json($urls['export']);

/* ══════════════════════════════════════════════════════════
   Extiende el motor (solo en esta página) con las medidas de seguimiento
   ══════════════════════════════════════════════════════════ */
['devol','dscto','costo','ff','tickets_cf','vta_cm'].forEach(function(f){
  if (PivotEngine.BASE_FIELDS.indexOf(f) < 0) PivotEngine.BASE_FIELDS.push(f);
});
var M = PivotEngine.MEASURES;
M.vta26.label = 'Venta Neta';       M.gm26.label = 'Margen Bruto (S/)';  M.gm26_pct.label = '% Margen';
M.unds26.label = 'Unidades';        M.tickets26.label = 'Tickets';       M.pprom26.label = 'P. Prom';
M.ticket_prom.label = 'Ticket Prom'; M.meta_vta.label = 'Meta Venta';    M.inv_unds_act.label = 'Stock Unid';
M.inv_costo_act.label = 'Stock Costo';
M.devol  = { label:'Devoluciones (NC)', type:'raw', field:'devol', fmt:'money', allowAgg:true };
M.dscto  = { label:'Descuentos promo',  type:'raw', field:'dscto', fmt:'money', allowAgg:true };
M.costo  = { label:'Costo mercadería',  type:'raw', field:'costo', fmt:'money', allowAgg:true };
M.ff     = { label:'Tráfico (FF)',      type:'raw', field:'ff',    fmt:'int',   allowAgg:true };
M.conv_pct  = { label:'% Conversión', type:'calc', fmt:'pct',
                calc:function(s){ return s.ff>0 ? s.tickets_cf/s.ff*100 : null; } };
M.dscto_pct = { label:'% Descuento',  type:'calc', fmt:'pct',
                calc:function(s){ return (s.vta26+s.dscto)>0 && s.dscto ? s.dscto/(s.vta26+s.dscto)*100 : null; } };
// %Cumpl: solo la venta de los días-tienda que SÍ tienen meta (no se diluye con tiendas sin meta)
M.cumpl_pct.calc = function(s){ return s.meta_vta>0 ? s.vta_cm/s.meta_vta*100 : null; };

var MEASURE_KEYS = ['vta26','meta_vta','cumpl_pct','unds26','tickets26','ticket_prom','pprom26',
                    'devol','dscto','dscto_pct','costo','gm26','gm26_pct','ff','conv_pct','inv_unds_act','inv_costo_act'];
var DIMENSIONS = ['Fecha','Mes','Semana','Día','Canal','Subcanal','Cód. tienda','Tienda','Marca','Categoría','Localidad','SSS'];
var ORDER_MAP = {
  'Día'  : ['lunes','martes','miércoles','jueves','viernes','sábado','domingo'],
  'Mes'  : ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'],
  'Canal': ['BOUTIQUES','OUTLETS','WEB'],
  'Marca': ['MENTHA & CHOCOLATE','EXIT','MILK','BLUES BY MILK','FINA','KORDA'],
};
var DEFAULT_CFG = {
  rows:   ['Canal','Tienda'],
  cols:   [],
  values: [
    { key:'vta26', aggFn:'sum' }, { key:'meta_vta', aggFn:'sum' }, { key:'cumpl_pct', aggFn:'sum' },
    { key:'unds26', aggFn:'sum' }, { key:'tickets26', aggFn:'sum' }, { key:'ticket_prom', aggFn:'sum' },
    { key:'ff', aggFn:'sum' }, { key:'conv_pct', aggFn:'sum' },
    { key:'devol', aggFn:'sum' }, { key:'dscto', aggFn:'sum' }, { key:'gm26_pct', aggFn:'sum' },
  ],
};

var FILTER_DIMS = [
  { key:'Canal', label:'Canal' }, { key:'Marca', label:'Marca' },
  { key:'Tienda', label:'Tienda' }, { key:'Categoría', label:'Categoría' },
  { key:'Semana', label:'Semana' }, { key:'Día', label:'Día' },
];
var FILTERS = {}; FILTER_DIMS.forEach(function(f){ FILTERS[f.key] = new Set(); });
var FILTER_OPTIONS = {};
var LS_KEY = 'pivot_seguimiento_cfg_v1', LS_FILTERS_KEY = 'pivot_seguimiento_filters_v3', LS_PANEL_KEY = 'pivot_seguimiento_panel_collapsed';

var ALL_DATA = [], gridPivot = null, collapsed = new Set(), sortables = [];
var activeIni = @json($mesIni), activeFin = @json($ayer);
var detRows = [], detLoaded = false, detSortK = 'fecha', detSortD = 1;

function elById(id){ return document.getElementById(id); }
function escHtml(s){ return (''+s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];}); }

/* ══════════════ FILTROS DE DIMENSIÓN ══════════════ */
function buildFilterOptions(){
  FILTER_DIMS.forEach(function(f){
    var set = new Set();
    ALL_DATA.forEach(function(r){ var v=r[f.key]; if(v!=null && v!=='' && v!=='—') set.add(String(v)); });
    var order = ORDER_MAP[f.key], arr = Array.from(set);
    arr.sort(function(a,b){
      if(order){ var ia=order.indexOf(a), ib=order.indexOf(b); if(ia<0)ia=999; if(ib<0)ib=999; if(ia!==ib) return ia-ib; }
      return a.localeCompare(b,'es',{numeric:true});
    });
    FILTER_OPTIONS[f.key] = arr;
  });
  // Tienda: por defecto todas seleccionadas (los nuevos rangos traen su propia lista)
  if(FILTERS['Tienda'].size === 0) selectAllTiendas();
}
function selectAllTiendas(){ FILTERS['Tienda'] = new Set(FILTER_OPTIONS['Tienda'] || []); }
function filtroActivo(f){
  var n = FILTERS[f.key].size;
  if(f.key === 'Tienda') return n > 0 && n < (FILTER_OPTIONS['Tienda']||[]).length;
  return n > 0;
}
function getFilteredData(){
  var act = FILTER_DIMS.filter(function(f){ return FILTERS[f.key].size > 0; });
  if(!act.length) return ALL_DATA;
  return ALL_DATA.filter(function(r){ return act.every(function(f){ return FILTERS[f.key].has(String(r[f.key])); }); });
}
function updateClearFiltersBtn(){
  elById('btn-clear-filters').classList.toggle('show', FILTER_DIMS.some(filtroActivo));
}
function saveFilters(){
  var plain = {}; FILTER_DIMS.forEach(function(f){ plain[f.key] = filtroActivo(f) ? Array.from(FILTERS[f.key]) : []; });
  try { localStorage.setItem(LS_FILTERS_KEY, JSON.stringify(plain)); } catch(e){}
}
function loadFilters(){
  try {
    var o = JSON.parse(localStorage.getItem(LS_FILTERS_KEY) || 'null'); if(!o) return;
    FILTER_DIMS.forEach(function(f){ if(o[f.key]) FILTERS[f.key] = new Set(o[f.key]); });
  } catch(e){}
}
function renderFilterButton(f){
  var wrap = document.createElement('div'); wrap.className = 'dimfilter'; wrap.dataset.dim = f.key;
  var btn = document.createElement('button'); btn.className = 'dimfilter-btn'; btn.type = 'button';
  btn.innerHTML = '<span class="dimfilter-label">'+escHtml(f.label)+'</span>';
  var panel = document.createElement('div'); panel.className = 'dimfilter-panel';
  var search = document.createElement('input'); search.className = 'dimfilter-search'; search.type = 'text';
  search.placeholder = 'Buscar ' + f.label.toLowerCase() + '…';
  var actions = document.createElement('div'); actions.className = 'dimfilter-actions';
  var btnAll = document.createElement('button'); btnAll.type='button'; btnAll.textContent='Todos';
  var btnNone = document.createElement('button'); btnNone.type='button'; btnNone.textContent='Ninguno';
  actions.appendChild(btnAll); actions.appendChild(btnNone);
  var list = document.createElement('div'); list.className = 'dimfilter-list';

  function refreshBtnState(){
    var n = FILTERS[f.key].size, countEl = btn.querySelector('.dimfilter-count');
    if(n>0){ btn.classList.add('active'); if(!countEl){ countEl=document.createElement('span'); countEl.className='dimfilter-count'; btn.appendChild(countEl); } countEl.textContent = n; }
    else { btn.classList.remove('active'); if(countEl) countEl.remove(); }
  }
  function renderList(txt){
    list.innerHTML = '';
    var ft = (txt||'').toLowerCase();
    var shown = (FILTER_OPTIONS[f.key]||[]).filter(function(v){ return !ft || v.toLowerCase().indexOf(ft)>=0; });
    if(!shown.length){ list.innerHTML = '<div class="dimfilter-empty">Sin resultados</div>'; return; }
    shown.forEach(function(v){
      var item = document.createElement('label'); item.className = 'dimfilter-item';
      var cb = document.createElement('input'); cb.type = 'checkbox'; cb.checked = FILTERS[f.key].has(v);
      cb.addEventListener('change', function(){
        if(cb.checked) FILTERS[f.key].add(v); else FILTERS[f.key].delete(v);
        refreshBtnState(); onFiltersChanged();
      });
      var t = document.createElement('span'); t.textContent = v;
      item.appendChild(cb); item.appendChild(t); list.appendChild(item);
    });
  }
  btn.addEventListener('click', function(e){
    e.stopPropagation();
    var wasOpen = panel.classList.contains('open');
    document.querySelectorAll('.dimfilter-panel.open').forEach(function(p){ p.classList.remove('open'); });
    if(!wasOpen){
      renderList(''); search.value='';
      var r = btn.getBoundingClientRect(), left = Math.min(r.left, window.innerWidth - 258);
      panel.style.top = (r.bottom + 8) + 'px'; panel.style.left = Math.max(8, left) + 'px';
      panel.classList.add('open'); search.focus();
    }
  });
  search.addEventListener('input', function(){ renderList(search.value); });
  search.addEventListener('click', function(e){ e.stopPropagation(); });
  btnAll.addEventListener('click', function(e){ e.stopPropagation(); (FILTER_OPTIONS[f.key]||[]).forEach(function(v){ FILTERS[f.key].add(v); }); refreshBtnState(); renderList(search.value); onFiltersChanged(); });
  btnNone.addEventListener('click', function(e){ e.stopPropagation(); FILTERS[f.key].clear(); refreshBtnState(); renderList(search.value); onFiltersChanged(); });
  panel.appendChild(search); panel.appendChild(actions); panel.appendChild(list);
  wrap.appendChild(btn); document.body.appendChild(panel); refreshBtnState();
  return wrap;
}
function buildFilterBar(){
  var c = elById('dimfilters-container'); c.innerHTML = '';
  document.querySelectorAll('body > .dimfilter-panel').forEach(function(p){ p.remove(); });
  FILTER_DIMS.forEach(function(f){ c.appendChild(renderFilterButton(f)); });
  updateClearFiltersBtn();
}
document.addEventListener('click', function(e){
  if(e.target.closest('.dimfilter-panel') || e.target.closest('.dimfilter-btn')) return;
  document.querySelectorAll('.dimfilter-panel.open').forEach(function(p){ p.classList.remove('open'); });
});
window.addEventListener('scroll', function(e){
  if(e.target && e.target.closest && e.target.closest('.dimfilter-panel')) return;
  document.querySelectorAll('.dimfilter-panel.open').forEach(function(p){ p.classList.remove('open'); });
}, true);
function onFiltersChanged(){ updateClearFiltersBtn(); saveFilters(); applyPivot(); }

/* ══════════════ FORMATTERS AG GRID ══════════════ */
function fmtMoney(p){ var v=p.value; if(v==null||v===0) return '-'; return 'S/ '+Math.round(v).toLocaleString('es-PE'); }
function fmtInt(p)  { var v=p.value; if(v==null||v===0) return '-'; return Math.round(v).toLocaleString('es-PE'); }
function fmtPct(p)  { var v=p.value; if(v==null) return '-'; return v.toFixed(1)+'%'; }
function fmtVar(p)  { var v=p.value; if(v==null) return '-'; return '<span class="sb-pill '+(v>=0?'sb-pill-pos':'sb-pill-neg')+'">'+(v>=0?'+':'')+v.toFixed(1)+'%</span>'; }
function labelRenderer(p){
  var d=p.data; if(!d) return '';
  var pad=(d._level||0)*18;
  var ch = d._isGroup ? '<span class="pv-chevron">'+(d._expanded?'▾':'▸')+'</span> ' : '';
  return '<span style="padding-left:'+pad+'px">'+ch+escHtml(d._label)+'</span>';
}
var rowStyleFn = function(p){
  if(!p.data) return null;
  if(p.data._isTotal) return {fontWeight:'800',background:'var(--sb-row-total-bg)',borderTop:'2px solid var(--sb-row-total-border)'};
  if(p.data._isGroup && (p.data._level||0)===0) return {fontWeight:'700',background:'var(--sb-row-group-0-bg)'};
  if(p.data._isGroup) return {fontWeight:'600',background:'var(--sb-row-group-bg)'};
  return null;
};
// El motor marca las columnas de valores como fijas; aquí se liberan para poder arrastrarlas (la de etiquetas queda anclada)
function habilitarMover(defs){
  (function walk(list){
    list.forEach(function(c){
      if(c.children){ walk(c.children); return; }
      if(c.__label){ c.lockPosition = 'left'; return; }
      c.suppressMovable = false;
    });
  })(defs);
}
function attachFormatters(defs){
  (function walk(list){
    list.forEach(function(c){
      if(c.children){ walk(c.children); return; }
      if(c.__label){ c.cellRenderer = labelRenderer; c.cellStyle = function(p){ return (p.data&&p.data._isGroup)?{cursor:'pointer'}:null; }; return; }
      if(c.__fmt==='money') c.valueFormatter = fmtMoney;
      else if(c.__fmt==='int') c.valueFormatter = fmtInt;
      else if(c.__fmt==='pct') c.valueFormatter = fmtPct;
      else if(c.__fmt==='var') c.cellRenderer = fmtVar;
    });
  })(defs);
}

/* ══════════════ PANEL DE CONFIGURACIÓN ══════════════ */
function chipDim(key){
  var el = document.createElement('div'); el.className = 'pivot-chip chip-dim'; el.dataset.key = key;
  el.innerHTML = '<span class="chip-grip">⠿</span>'+escHtml(key); return el;
}
function chipMeasure(key, aggFn){
  var def = M[key] || {label:key};
  var el = document.createElement('div'); el.className = 'pivot-chip chip-measure'; el.dataset.key = key;
  var html = '<span class="chip-grip">⠿</span>'+escHtml(def.label);
  if(def.type==='raw' && def.allowAgg){
    var sel = ['sum','avg','min','max','count'].map(function(a){
      return '<option value="'+a+'"'+((aggFn||def.defaultAgg||'sum')===a?' selected':'')+'>'+(PivotEngine.AGG_LABEL[a]||a)+'</option>';
    }).join('');
    html += '<select class="agg-select">'+sel+'</select>';
  }
  el.innerHTML = html;
  var s = el.querySelector('.agg-select'); if(s) s.addEventListener('change', onConfigChanged);
  return el;
}
function buildPanel(cfg){
  ['pool-dims','zone-rows','zone-cols','pool-measures','zone-values'].forEach(function(id){ elById(id).innerHTML=''; });
  var usedDims = {}; (cfg.rows||[]).concat(cfg.cols||[]).forEach(function(d){ usedDims[d]=1; });
  DIMENSIONS.forEach(function(d){ if(!usedDims[d]) elById('pool-dims').appendChild(chipDim(d)); });
  (cfg.rows||[]).forEach(function(d){ elById('zone-rows').appendChild(chipDim(d)); });
  (cfg.cols||[]).forEach(function(d){ elById('zone-cols').appendChild(chipDim(d)); });
  var usedMeas = {}; (cfg.values||[]).forEach(function(v){ usedMeas[v.key]=1; });
  MEASURE_KEYS.forEach(function(k){ if(!usedMeas[k]) elById('pool-measures').appendChild(chipMeasure(k)); });
  (cfg.values||[]).forEach(function(v){ elById('zone-values').appendChild(chipMeasure(v.key, v.aggFn)); });
  initSortables();
}
function initSortables(){
  sortables.forEach(function(s){ s.destroy(); }); sortables = [];
  var opt = { animation:130, ghostClass:'sortable-ghost', dragClass:'sortable-drag',
    onStart:function(){ document.querySelectorAll('.zone-body').forEach(function(z){z.classList.add('pv-drop');}); } };
  function stop(){ document.querySelectorAll('.zone-body').forEach(function(z){z.classList.remove('pv-drop');}); }
  ['pool-dims','zone-rows','zone-cols'].forEach(function(id){
    sortables.push(Sortable.create(elById(id), Object.assign({}, opt, { group:{name:'dims',pull:true,put:true}, onEnd:function(){ stop(); onConfigChanged(); } })));
  });
  ['pool-measures','zone-values'].forEach(function(id){
    sortables.push(Sortable.create(elById(id), Object.assign({}, opt, { group:{name:'measures',pull:true,put:true}, onEnd:function(){ stop(); onConfigChanged(); } })));
  });
}
function readConfig(){
  function keysOf(id){ return Array.prototype.map.call(elById(id).querySelectorAll('.pivot-chip'), function(c){ return c.dataset.key; }); }
  var values = Array.prototype.map.call(elById('zone-values').querySelectorAll('.pivot-chip'), function(c){
    var s = c.querySelector('.agg-select'), def = M[c.dataset.key] || {};
    return { key:c.dataset.key, aggFn: s ? s.value : (def.defaultAgg || 'sum') };
  });
  return { rows:keysOf('zone-rows'), cols:keysOf('zone-cols'), values:values };
}
function saveConfig(){ try { localStorage.setItem(LS_KEY, JSON.stringify({ cfg:readConfig(), collapsed:Array.from(collapsed) })); } catch(e){} }
function loadSaved(){
  try {
    var o = JSON.parse(localStorage.getItem(LS_KEY) || 'null'); if(!o) return null;
    if(o.collapsed) collapsed = new Set(o.collapsed);
    // descarta configuraciones guardadas con campos que ya no existen
    var c = o.cfg; if(!c) return null;
    var okDim = function(d){ return DIMENSIONS.indexOf(d) >= 0; };
    if(!(c.rows||[]).every(okDim) || !(c.cols||[]).every(okDim)) return null;
    c.values = (c.values||[]).filter(function(v){ return MEASURE_KEYS.indexOf(v.key) >= 0; });
    return c.values.length ? c : null;
  } catch(e){ return null; }
}

/* ══════════════ RENDER ══════════════ */
function applyPivot(){
  if(!gridPivot) return;
  var filtered = getFilteredData();
  elById('lbl-filas').textContent = filtered.length.toLocaleString('es-PE')+' filas'
    + (filtered.length!==ALL_DATA.length ? ' (de '+ALL_DATA.length.toLocaleString('es-PE')+')' : '');
  var cfg = readConfig();
  if(!cfg.values.length || !filtered.length){
    gridPivot.setGridOption('columnDefs',[{field:'_label',headerName:'',pinned:'left',width:240}]);
    gridPivot.setGridOption('rowData',[]); gridPivot.setGridOption('pinnedBottomRowData',[]);
    elById('pivot-loader').classList.remove('show'); return;
  }
  var res = PivotEngine.compute(filtered, { rows:cfg.rows, cols:cfg.cols, values:cfg.values, collapsed:collapsed, orderMap:ORDER_MAP });
  attachFormatters(res.columnDefs);
  habilitarMover(res.columnDefs);
  gridPivot.setGridOption('columnDefs', res.columnDefs);
  gridPivot.setGridOption('rowData', res.rowData);
  gridPivot.setGridOption('pinnedBottomRowData', res.pinnedBottom);
  elById('pivot-loader').classList.remove('show');
  updatePanelSummary(cfg); updateKpis();
}
function onConfigChanged(){ applyPivot(); saveConfig(); }
function updatePanelSummary(cfg){
  var el = elById('pv-panel-summary'); if(!el) return;
  var parts = [];
  if(cfg.rows.length) parts.push('Filas: '+cfg.rows.join(', '));
  if(cfg.cols.length) parts.push('Columnas: '+cfg.cols.join(', '));
  if(cfg.values.length) parts.push('Valores: '+cfg.values.map(function(v){ return (M[v.key]||{label:v.key}).label; }).join(', '));
  el.textContent = parts.join('  ·  ');
}

/* KPIs globales sobre los datos filtrados */
function updateKpis(){
  var t = {vta26:0,devol:0,dscto:0,gm26:0,meta_vta:0,vta_cm:0,ff:0,tickets_cf:0}, hayDscto=false, hayMeta=false, hayFf=false;
  getFilteredData().forEach(function(r){
    Object.keys(t).forEach(function(k){ if(r[k]!=null) t[k]+=r[k]; });
    if(r.dscto!=null) hayDscto=true; if(r.meta_vta!=null) hayMeta=true; if(r.ff!=null) hayFf=true;
  });
  var cumpl = (hayMeta && t.meta_vta>0) ? t.vta_cm/t.meta_vta*100 : null;
  var marg  = t.vta26>0 ? t.gm26/t.vta26*100 : null;
  var conv  = (hayFf && t.ff>0) ? t.tickets_cf/t.ff*100 : null;
  function box(l,val,cls){ return '<div class="sg-kpi '+(cls||'')+'"><div class="l">'+l+'</div><div class="v">'+val+'</div></div>'; }
  var f = function(x,d){ return x==null?'—':Number(x).toLocaleString('es-PE',{minimumFractionDigits:d,maximumFractionDigits:d}); };
  elById('kpis').innerHTML =
    box('Venta neta','S/ '+f(t.vta26,0)) + box('Devoluciones (NC)','S/ '+f(t.devol,0)) +
    box('Descuentos promo', hayDscto?'S/ '+f(t.dscto,0):'—') + box('Margen bruto', marg==null?'—':f(marg,1)+'%') +
    box('Cumplimiento meta', cumpl==null?'—':f(cumpl,1)+'%', cumpl!=null&&cumpl<90?'bad':'') +
    box('Conversión', conv==null?'—':f(conv,2)+'%');
}

/* ══════════════ CARGA ══════════════ */
function qs(){ return 'ini='+activeIni+'&fin='+activeFin; }
async function loadPivotData(){
  elById('pivot-loader').classList.add('show');
  elById('lbl-rango').textContent = activeIni + ' → ' + activeFin;
  elById('btn-csv').href = URL_EXP+'?'+qs()+'&nivel=tienda';
  elById('btn-csv-cat').href = URL_EXP+'?'+qs()+'&nivel=categoria';
  detLoaded = false;
  sdLoad(false);
  try {
    var r = await fetch(URL_PIVOT+'?'+qs(), {headers:{'Accept':'application/json'}});
    var j = await r.json();
    ALL_DATA = j.rows || [];
    buildFilterOptions(); buildFilterBar(); applyPivot();
    if (elById('btn-tab-detalle').classList.contains('active')) loadDetalle();
    if (skuActivo()) loadSku(true);
  } catch(e){
    console.error(e);
    elById('pivot-loader').classList.remove('show');
  }
}

/* ══════════════ DETALLE DIARIO POR TIENDA (AG Grid: ordenar y mover columnas) ══════════════ */
var gridDet = null;
var dM  = function(p){ return p.value==null ? '—' : Number(p.value).toLocaleString('es-PE',{minimumFractionDigits:2,maximumFractionDigits:2}); };
var dN  = function(p){ return p.value==null ? '—' : Number(p.value).toLocaleString('es-PE',{maximumFractionDigits:0}); };
var dP1 = function(p){ return p.value==null ? '—' : Number(p.value).toFixed(1)+'%'; };
var dP2 = function(p){ return p.value==null ? '—' : Number(p.value).toFixed(2)+'%'; };
var dT  = function(p){ return p.value==null || p.value==='' ? '—' : p.value; };
function detCols(){
  var R = 'rightAligned';
  return [
    { field:'fecha', headerName:'Fecha', pinned:'left', width:105 },
    { field:'tienda', headerName:'Tienda', pinned:'left', width:210 },
    { field:'cod_tienda', headerName:'Cód.', width:80 },
    { field:'marca', headerName:'Marca', width:150 },
    { field:'canal', headerName:'Canal', width:120 },
    { field:'venta_neta', headerName:'Venta neta', width:115, type:R, valueFormatter:dM },
    { field:'devoluciones', headerName:'Devol. (NC)', width:105, type:R, valueFormatter:dM },
    { field:'unidades', headerName:'Unid.', width:85, type:R, valueFormatter:dN },
    { field:'tickets', headerName:'Tickets', width:90, type:R, valueFormatter:dN },
    { field:'descuentos', headerName:'Desc. promo', width:110, type:R, valueFormatter:dM },
    { field:'costo', headerName:'Costo', width:105, type:R, valueFormatter:dM },
    { field:'margen_pct', headerName:'Margen %', width:95, type:R, valueFormatter:dP1 },
    { field:'meta', headerName:'Meta', width:105, type:R, valueFormatter:dM },
    { field:'cumplimiento', headerName:'Cumpl. %', width:100, type:R, valueFormatter:dP1,
      cellClass:function(p){ return p.value==null ? 'sg-na' : (p.value<90 ? 'sg-red' : (p.value>=100 ? 'sg-green' : '')); } },
    { field:'ff', headerName:'Tráfico', width:90, type:R, valueFormatter:dN },
    { field:'conversion', headerName:'Conv. %', width:95, type:R, valueFormatter:dP2 },
    { field:'stock_unds', headerName:'Stock u.', width:90, type:R, valueFormatter:dN },
    { field:'observacion', headerName:'Observación', width:260, cellClass:'sg-obs' },
  ];
}
function ensureDetGrid(){
  if(gridDet) return;
  gridDet = agGrid.createGrid(elById('grid-det'), {
    columnDefs: detCols(), rowData: [],
    defaultColDef:{ resizable:true, sortable:true, cellStyle:{fontSize:'12px'} },
    suppressCellFocus:true, animateRows:false,
  });
}
function detVisibles(){
  var q = elById('q').value.trim().toLowerCase(), a = elById('f-alerta').value;
  return detRows.filter(function(r){
    if (q && (r.tienda+' '+r.marca+' '+r.canal+' '+r.subcanal).toLowerCase().indexOf(q) < 0) return false;
    if (a==='bajo' && !(r.cumplimiento!==null && r.cumplimiento<90)) return false;
    if (a==='sinmeta' && r.meta!==null) return false;
    if (a==='sinff' && r.ff!==null) return false;
    if (a==='obs' && !r.observacion) return false;
    return true;
  });
}
function renderDetalle(){
  ensureDetGrid();
  var v = detVisibles();
  gridDet.setGridOption('rowData', v);
  elById('cnt').textContent = v.length.toLocaleString('es-PE')+' filas';
}
async function loadDetalle(){
  ensureDetGrid();
  elById('cnt').textContent = 'Cargando…';
  try {
    var r = await fetch(URL_DATA+'?'+qs(), {headers:{'Accept':'application/json'}});
    var j = await r.json(); detRows = j.rows || []; detLoaded = true; renderDetalle();
  } catch(e){ elById('cnt').textContent = 'Error al cargar.'; }
}
elById('btn-tab-detalle').addEventListener('click', function(){ if(!detLoaded) loadDetalle(); });
elById('q').addEventListener('input', renderDetalle);
elById('f-alerta').addEventListener('change', renderDetalle);

/* ══════════════ EVENTOS ══════════════ */
document.querySelectorAll('.periodo-pill').forEach(function(btn){
  btn.addEventListener('click', function(){
    document.querySelectorAll('.periodo-pill').forEach(function(b){ b.classList.remove('active'); });
    this.classList.add('active');
    activeIni = this.dataset.ini; activeFin = this.dataset.fin;
    elById('ini').value = activeIni; elById('fin').value = activeFin;
    loadPivotData();
  });
});
elById('btn-ver').addEventListener('click', function(){
  activeIni = elById('ini').value; activeFin = elById('fin').value;
  document.querySelectorAll('.periodo-pill').forEach(function(b){ b.classList.remove('active'); });
  loadPivotData();
});
elById('btn-reset').addEventListener('click', function(){
  collapsed = new Set(); try { localStorage.removeItem(LS_KEY); } catch(e){}
  buildPanel(JSON.parse(JSON.stringify(DEFAULT_CFG))); applyPivot();
});
elById('btn-clear-filters').addEventListener('click', function(){
  FILTER_DIMS.forEach(function(f){ FILTERS[f.key].clear(); }); selectAllTiendas(); buildFilterBar(); onFiltersChanged();
});
elById('pv-panel-toggle').addEventListener('click', function(){
  var c = document.querySelector('.pv-panel').classList.toggle('collapsed');
  try { localStorage.setItem(LS_PANEL_KEY, c ? '1' : '0'); } catch(e){}
});
elById('btn-excel').addEventListener('click', function(){
  if(!gridPivot){ return; }
  gridPivot.exportDataAsCsv({ fileName: 'seguimiento_tabla_dinamica_'+activeIni+'_'+activeFin+'.csv',
    columnSeparator: ';', processCellCallback: function(p){ return p.value == null ? '' : p.value; } });
});


/* ══════════════ PANEL LATERAL: DETALLE POR SUCURSAL ══════════════ */
var URL_SUC = @json($urls['sucursales']);
var LS_SD_KEY = 'seguimiento_sd_abierto';
var sdStores = [], sdFilter = {q:'', canal:'', estado:''}, sdLoadedKey = null, sdLoading = false;

function sdInt(v){ return v==null ? '-' : Math.round(v).toLocaleString('es-PE'); }
function sdMoney(v){ return v==null ? '-' : 'S/ '+Math.round(v).toLocaleString('es-PE'); }
function sdMoneyK(v){ if(v==null) return '-'; return Math.abs(v)>=1000 ? 'S/ '+(v/1000).toLocaleString('es-PE',{maximumFractionDigits:1})+'k' : 'S/ '+Math.round(v); }
function sdNorm(s){ return (''+(s||'')).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,''); }
function sdStatus(toVar, r){
  if(r && r.to_hst==null) return {cls:'flat', label:'Sin comparativo'};
  if(r && !r.comparable)  return {cls:'flat', label:'Período parcial'};
  if(toVar==null) return {cls:'flat', label:'Sin comparativo'};
  if(toVar > 5)  return {cls:'up',   label:'TO en alza'};
  if(toVar < -5) return {cls:'down', label:'TO en caída'};
  return {cls:'flat', label:'TO estable'};
}
function sdEnCaida(r){ return sdStatus(r.to_var, r).cls === 'down'; }
function sdTile(label, val, varv, unidad){
  var x = varv==null ? '<div class="x na">–</div>'
    : '<div class="x '+(varv>=0?'pos':'neg')+'">'+(varv>=0?'▲+':'▼')+varv.toFixed(1)+(unidad||'%')+'</div>';
  return '<div class="sd-stat"><div class="l">'+label+'</div><div class="v">'+val+'</div>'+x+'</div>';
}
function sdMotivo(r){
  if(r.to_hst==null) return 'Sin venta 2025 comparable en este período.';
  if(!r.tiene_contador) return 'Tienda sin contador de tráfico.';
  return 'Contador de tráfico incompleto en uno de los períodos.';
}
function sdResumen(r){
  if(r.to_var==null) return 'Sin venta 2025 comparable en este período.';
  if(!r.comparable) return 'Operó '+r.dias_act+' días del período vs '+r.dias_hst+' el año anterior: la variación no es comparable.';
  var toTxt = (r.to_var>=0?'creció +':'cayó ')+r.to_var.toFixed(1)+'%';
  if(r.gap==null) return 'TO '+toTxt+'. '+sdMotivo(r);
  var ffTxt = r.ff_var==null ? 'sin dato' : ((r.ff_var>=0?'subió +':'bajó ')+r.ff_var.toFixed(1)+'%');
  return 'TO '+toTxt+', FF '+ffTxt+'. Eficiencia TO/FF '+(r.gap>=0?'mejoró +':'se deterioró ')+r.gap.toFixed(2)+'.';
}
function sdRender(list){
  var el = elById('sd-list');
  if(!list.length){ el.innerHTML = '<div class="sd-empty">Ninguna sucursal coincide.</div>'; return; }
  el.innerHTML = list.slice().sort(function(a,b){ return (b.to_act||0) - (a.to_act||0); }).map(function(r){
    var st = sdStatus(r.to_var, r), has = (r.ratio_act!=null && r.ratio_hst!=null);
    var up = r.gap!=null && r.gap>=0, mx = has ? Math.max(r.ratio_act, r.ratio_hst, 0.01) : 1;
    var bars = has
      ? '<div class="sd-hrow"><span class="yr">2026</span><div class="sd-htrack"><div class="sd-hfill '+(up?'up':'down')+'" style="width:'+(r.ratio_act/mx*100).toFixed(1)+'%">S/ '+r.ratio_act.toFixed(2)+'</div></div></div>'+
        '<div class="sd-hrow"><span class="yr">2025</span><div class="sd-htrack"><div class="sd-hfill y25" style="width:'+(r.ratio_hst/mx*100).toFixed(1)+'%">S/ '+r.ratio_hst.toFixed(2)+'</div></div></div>'
      : '<div class="sd-na">'+sdMotivo(r)+'</div>';
    return '<div class="sd-card '+st.cls+'">'+
      '<div class="sd-top"><div><div class="sd-name">'+escHtml(r.sucursal)+'</div><div class="sd-canal">'+escHtml(r.canal||'')+'</div></div><span class="sd-badge '+st.cls+'">'+st.label+'</span></div>'+
      '<div class="sd-stats">'+sdTile('FF',sdInt(r.ff_act),r.ff_var)+sdTile('TO',sdMoneyK(r.to_act),r.to_var)+sdTile('Tickets',sdInt(r.tickets_act),r.tickets_var)+
        sdTile('ATV',sdMoney(r.atv_act),r.atv_var)+sdTile('CR',r.cr_act==null?'-':r.cr_act.toFixed(1)+'%',r.cr_var,' pp')+'</div>'+
      '<div class="sd-bars"><div class="t">Ratio TO / FF — soles por visitante</div>'+bars+'</div>'+
      '<div class="sd-foot">'+(r.gap!=null?'<span class="sd-gap '+(up?'pos':'neg')+'">Gap '+(r.gap>=0?'+':'')+r.gap.toFixed(2)+'</span>':'')+escHtml(sdResumen(r))+'</div>'+
    '</div>';
  }).join('');
}
function sdApply(){
  var q = sdNorm(sdFilter.q.trim());
  var base = sdStores.filter(function(r){
    if(sdFilter.canal && r.canal !== sdFilter.canal) return false;
    if(q && sdNorm(r.sucursal).indexOf(q) < 0 && sdNorm(r.subcanal).indexOf(q) < 0) return false;
    return true;
  });
  var nDown = base.filter(sdEnCaida).length;
  elById('sd-n-all').textContent = base.length; elById('sd-n-down').textContent = nDown; elById('sd-n-nodown').textContent = base.length - nDown;
  var list = base.filter(function(r){
    if(sdFilter.estado==='down') return sdEnCaida(r);
    if(sdFilter.estado==='nodown') return !sdEnCaida(r);
    return true;
  });
  elById('sd-count').textContent = 'Mostrando '+list.length+' de '+sdStores.length+' · FF · TO · Tickets · ATV · CR vs 2025';
  sdRender(list);
}
async function sdLoad(force){
  var key = activeIni+'|'+activeFin;
  if(sdLoading || (!force && sdLoadedKey === key)) return;
  sdLoading = true;
  elById('sd-list').innerHTML = '<div class="sd-empty">Cargando…</div>';
  try {
    var r = await fetch(URL_SUC+'?ini='+activeIni+'&fin='+activeFin, {headers:{'Accept':'application/json'}});
    if(!r.ok) throw new Error('HTTP '+r.status);
    var j = await r.json();
    sdStores = j.sucursales || [];
    var canales = []; sdStores.forEach(function(s){ if(s.canal && canales.indexOf(s.canal)<0) canales.push(s.canal); }); canales.sort();
    if(sdFilter.canal && canales.indexOf(sdFilter.canal) < 0) sdFilter.canal = '';
    elById('sd-canal').innerHTML = '<option value="">Todos los canales</option>'+canales.map(function(c){
      return '<option value="'+escHtml(c)+'"'+(c===sdFilter.canal?' selected':'')+'>'+escHtml(c)+'</option>'; }).join('');
    sdLoadedKey = key; sdApply();
    var nd = sdStores.filter(sdEnCaida).length, chip = elById('sd-tab-n');
    chip.textContent = nd; chip.title = nd+' sucursales con TO en caída'; chip.style.display = nd ? '' : 'none';
    if(j.meta && j.meta.aviso) elById('sd-count').textContent = j.meta.aviso;
  } catch(e){
    console.error(e); elById('sd-list').innerHTML = '<div class="sd-empty">No se pudo cargar el detalle por sucursal.</div>';
  } finally { sdLoading = false; }
}
function sdAbierto(){ return !elById('sd-drawer').classList.contains('collapsed'); }
function sdToggle(){
  elById('sd-tab').classList.add('visto'); try { localStorage.setItem('seguimiento_sd_visto','1'); } catch(e){}
  var c = elById('sd-drawer').classList.toggle('collapsed');
  try { localStorage.setItem(LS_SD_KEY, c ? '0' : '1'); } catch(e){}
  if(!c) sdLoad(false);
}
elById('sd-toggle').addEventListener('click', sdToggle);
elById('sd-tab').addEventListener('click', sdToggle);
document.addEventListener('keydown', function(e){ if(e.key==='Escape' && sdAbierto()) sdToggle(); });
var sdTimer = null;
elById('sd-q').addEventListener('input', function(){ var v=this.value; clearTimeout(sdTimer); sdTimer=setTimeout(function(){ sdFilter.q=v; sdApply(); },150); });
elById('sd-canal').addEventListener('change', function(){ sdFilter.canal=this.value; sdApply(); });
document.querySelectorAll('#sd-estado button').forEach(function(b){
  b.addEventListener('click', function(){
    document.querySelectorAll('#sd-estado button').forEach(function(x){ x.classList.remove('active'); });
    this.classList.add('active'); sdFilter.estado = this.dataset.st; sdApply();
  });
});


/* ══════════════ DETALLE POR SKU ══════════════ */
var URL_SKU = @json($urls['sku']), URL_SKU_EXP = @json($urls['sku_export']);
var gridSku = null, skuNivel = 'modelo', skuKey = null, skuTimer = null, skuSeq = 0;
function skuQs(extra){
  var p = new URLSearchParams({ini:activeIni, fin:activeFin, nivel:skuNivel, tienda:elById('sku-tienda').value,
    marca:elById('sku-marca').value, categoria:elById('sku-cat').value, q:elById('sku-q').value.trim()});
  if(extra) Object.keys(extra).forEach(function(k){ p.set(k, extra[k]); });
  return p.toString();
}
var sM = function(p){ return p.value==null ? '-' : 'S/ '+Number(p.value).toLocaleString('es-PE',{maximumFractionDigits:0}); };
var sM2 = function(p){ return p.value==null ? '-' : 'S/ '+Number(p.value).toLocaleString('es-PE',{minimumFractionDigits:2,maximumFractionDigits:2}); };
var sN = function(p){ return p.value==null ? '-' : Number(p.value).toLocaleString('es-PE',{maximumFractionDigits:0}); };
var sP = function(p){ return p.value==null ? '-' : Number(p.value).toFixed(1)+'%'; };
function skuCols(){
  var c = [
    { field:'cod', headerName: skuNivel==='sku'?'Código SKU':'Código modelo', pinned:'left', width:150 },
    { field:'descr', headerName:'Descripción', pinned:'left', width:250 }
  ];
  if(skuNivel==='sku'){
    c.push({ field:'modelo', headerName:'Modelo', width:120 });
    c.push({ field:'talla', headerName:'Talla', width:95, valueFormatter:function(p){return p.value||'-';} });
    c.push({ field:'color', headerName:'Color', width:110, valueFormatter:function(p){return p.value||'-';} });
  }
  return c.concat([
    { field:'marca', headerName:'Marca', width:150 },
    { field:'categoria', headerName:'Categoría', width:140 },
    { field:'venta', headerName:'Venta neta', width:115, type:'rightAligned', valueFormatter:sM, sort:'desc' },
    { field:'unds', headerName:'Unid.', width:80, type:'rightAligned', valueFormatter:sN },
    { field:'pprom', headerName:'P. prom', width:95, type:'rightAligned', valueFormatter:sM2 },
    { field:'devol', headerName:'Devol. (NC)', width:105, type:'rightAligned', valueFormatter:sM },
    { field:'dscto', headerName:'Desc. promo', width:105, type:'rightAligned', valueFormatter:sM },
    { field:'costo', headerName:'Costo', width:105, type:'rightAligned', valueFormatter:sM },
    { field:'margen', headerName:'Margen', width:105, type:'rightAligned', valueFormatter:sM },
    { field:'margen_pct', headerName:'Margen %', width:95, type:'rightAligned', valueFormatter:sP },
    { field:'tiendas', headerName:'Tiendas', width:85, type:'rightAligned', valueFormatter:sN },
    { field:'stock', headerName:'Stock', width:85, type:'rightAligned', valueFormatter:sN },
    { field:'stock_costo', headerName:'Stock costo', width:110, type:'rightAligned', valueFormatter:sM },
    { field:'pct_vendido', headerName:'% vendido', width:100, type:'rightAligned', valueFormatter:sP },
  ]);
}
function ensureSkuGrid(){
  if(gridSku) return;
  gridSku = agGrid.createGrid(elById('grid-sku'), {
    columnDefs: skuCols(), rowData: [],
    defaultColDef:{ resizable:true, sortable:true, cellStyle:{fontSize:'12px'} },
    suppressCellFocus:true, animateRows:false,
  });
}
async function loadSku(withOpts){
  ensureSkuGrid();
  var seq = ++skuSeq;
  elById('sku-loader').classList.add('show');
  elById('sku-csv').href = URL_SKU_EXP+'?'+skuQs();
  try {
    var r = await fetch(URL_SKU+'?'+skuQs(withOpts?{opc:1}:null), {headers:{'Accept':'application/json'}});
    if(!r.ok) throw new Error('HTTP '+r.status);
    var j = await r.json();
    if(seq !== skuSeq) return;   // llegó una respuesta más nueva
    if(j.opciones){
      var fill = function(id, all, list){
        var el = elById(id), cur = el.value;
        el.innerHTML = '<option value="">'+all+'</option>'+list.map(function(x){ return '<option>'+escHtml(x)+'</option>'; }).join('');
        el.value = list.indexOf(cur) >= 0 ? cur : '';
      };
      fill('sku-tienda','Todas las tiendas', j.opciones.tiendas);
      fill('sku-marca','Todas las marcas', j.opciones.marcas);
      fill('sku-cat','Todas las categorías', j.opciones.categorias);
    }
    gridSku.setGridOption('columnDefs', skuCols());
    gridSku.setGridOption('rowData', j.rows || []);
    var f = function(x){ return Number(x).toLocaleString('es-PE',{maximumFractionDigits:0}); };
    elById('sku-info').textContent = (j.mostrando < j.total ? 'Mostrando los '+f(j.mostrando)+' de mayor venta de '+f(j.total)+'. ' : f(j.total)+' '+(skuNivel==='sku'?'SKU':'modelos')+'. ')
      + 'Total: S/ '+f(j.totales.venta)+' · '+f(j.totales.unds)+' unid. · Stock al '+(j.fecha_stock||'—')+' (solo tiendas). '
      + '% vendido = unidades vendidas / (vendidas + stock). El CSV trae el detalle diario por tienda y SKU de todo el rango.';
    skuKey = activeIni+'|'+activeFin;
  } catch(e){
    console.error(e); elById('sku-info').textContent = 'No se pudo cargar el detalle por SKU.';
  } finally { if(seq === skuSeq) elById('sku-loader').classList.remove('show'); }
}
function skuActivo(){ return elById('btn-tab-sku').classList.contains('active'); }
elById('btn-tab-sku').addEventListener('click', function(){ if(skuKey !== activeIni+'|'+activeFin) loadSku(true); });
document.querySelectorAll('#sku-nivel button').forEach(function(b){
  b.addEventListener('click', function(){
    document.querySelectorAll('#sku-nivel button').forEach(function(x){ x.classList.remove('active'); });
    this.classList.add('active'); skuNivel = this.dataset.n; loadSku(false);
  });
});
['sku-tienda','sku-marca','sku-cat'].forEach(function(id){ elById(id).addEventListener('change', function(){ loadSku(false); }); });
elById('sku-q').addEventListener('input', function(){ clearTimeout(skuTimer); skuTimer = setTimeout(function(){ loadSku(false); }, 350); });

/* ══════════════ INIT ══════════════ */
document.addEventListener('DOMContentLoaded', function(){
  // El panel y su botón se cuelgan de <body>: así 'fixed' se mide contra la ventana y no contra un contenedor con scroll/transform del layout
  document.body.appendChild(elById('sd-drawer'));
  document.body.appendChild(elById('sd-tab'));
  try { if(localStorage.getItem('seguimiento_sd_visto')==='1') elById('sd-tab').classList.add('visto'); } catch(e){}
  gridPivot = agGrid.createGrid(elById('grid-pivot'), {
    columnDefs: [{field:'_label',headerName:'',pinned:'left',width:240}],
    rowData: [],
    defaultColDef:{ resizable:true, sortable:false, cellStyle:{fontSize:'12px'} },
    domLayout: 'normal',
    getRowStyle: rowStyleFn,
    suppressCellFocus: true,
    animateRows: false,
    onCellClicked: function(e){
      if(e.colDef && e.colDef.field==='_label' && e.data && e.data._isGroup){
        var k = e.data._rowKey;
        if(collapsed.has(k)) collapsed.delete(k); else collapsed.add(k);
        applyPivot(); saveConfig();
      }
    },
  });
  buildPanel(loadSaved() || JSON.parse(JSON.stringify(DEFAULT_CFG)));
  loadFilters();
  // "Configurar tabla" siempre arranca comprimido
  document.querySelector('.pv-panel').classList.add('collapsed');
  loadPivotData();
});
</script>
@endsection
