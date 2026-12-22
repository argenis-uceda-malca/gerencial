<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

/**
 * Seguimiento diario por tienda (pedido de Cesar): una fila por día × tienda
 * con venta, unidades, tickets, devoluciones, descuentos, costo, margen, meta,
 * tráfico (FF), conversión y stock. Exportable a CSV.
 *
 * Regla de datos: lo que no existe se devuelve NULL (celda vacía en el CSV),
 * nunca 0. Ej.: tienda sin meta cargada, sin contador de tráfico o sin stock.
 */
class DashboardSeguimientoController extends Controller
{
    /** IGV: el PVP (vta_retail_act) viene con IGV; el importe_subtotal no. */
    const IGV = 1.18;

    /** Tope de días por consulta en pantalla / export. */
    const MAX_DIAS_PANTALLA = 93;
    const MAX_DIAS_EXPORT   = 400;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            // Ruta pública (slug secreto): sin login ni permisos
            $ruta = $request->route() ? $request->route()->getName() : '';
            if (strpos((string) $ruta, 'seguimiento.publico') === 0) {
                return $next($request);
            }
            if (!in_array('acceso_reporte_ventas', session('permisos', []))) {
                return redirect('/')->with('error', 'No tienes permiso para acceder.');
            }
            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $publica = strpos((string) optional($request->route())->getName(), 'seguimiento.publico') === 0;
        $p = $publica ? 'seguimiento.publico' : 'dashboard.seguimiento';
        $ayer = Carbon::yesterday();
        $meses = [];
        for ($m = 1; $m <= $ayer->month; $m++) {
            $ini = Carbon::create($ayer->year, $m, 1)->startOfMonth();
            $fin = $ini->copy()->endOfMonth();
            $meses[] = [
                'nom' => ucfirst($ini->locale('es')->translatedFormat('F')),
                'ini' => $ini->toDateString(),
                'fin' => $fin->gt($ayer) ? $ayer->toDateString() : $fin->toDateString(),
            ];
        }
        return view('dashboard.seguimiento', [
            'ayer'   => $ayer->toDateString(),
            'mesIni' => $ayer->copy()->startOfMonth()->toDateString(),
            'meses'  => $meses,
            'urls'   => [
                'pivot'      => route($p . '.pivot'),
                'data'       => route($p . '.data'),
                'export'     => route($p . '.export'),
                'sucursales' => route($p . '.sucursales'),
                'sku'        => route($p . '.sku'),
                'sku_export' => route($p . '.sku.export'),
            ],
        ]);
    }

    public function data(Request $request)
    {
        list($ini, $fin) = $this->rango($request, self::MAX_DIAS_PANTALLA);
        $rows = $this->filas($ini, $fin);

        return response()->json([
            'ini'  => $ini,
            'fin'  => $fin,
            'rows' => $rows,
            'kpi'  => $this->kpis($rows),
        ]);
    }

    /**
     * Datos planos para la tabla dinámica (PivotEngine, igual que /dashboard/reporte).
     * Son filas de "hechos" con las mismas dimensiones; cada tipo trae solo sus medidas:
     *  - venta:   fecha × tienda × marca × categoría  (venta, margen, unidades, tickets, devoluciones, costo)
     *  - meta:    fecha × tienda × marca × categoría  (meta_vta)
     *  - dscto:   fecha × tienda × marca × categoría  (descuento promociones, sin IGV)
     *  - tráfico: fecha × tienda                       (ff)  → Marca/Categoría = '—'
     *  - stock:   fecha × tienda × marca × categoría  (inv_unds_act, inv_costo_act; saldo)
     * vta_cm y tickets_cf son la venta/tickets de los días-tienda que SÍ tienen meta / tráfico,
     * para que %Cumpl y Conversión no se diluyan con tiendas sin ese dato.
     */
    public function pivot(Request $request)
    {
        list($ini, $fin) = $this->rango($request, self::MAX_DIAS_PANTALLA);
        $db = DB::connection('pgsql');
        $igv = self::IGV;
        $rep = 'automatizacion_pla_reporte_ventas';
        $codigos = $db->table('automatizacion_dm_sucursales_activas')->pluck('idsucursal', 'sucursal')->all();
        $porId = array_flip($codigos);

        $info = [];      // tienda → [canal, subcanal, localidad, sss]
        $fechaInfo = []; // fecha  → [mes, semana, dia]

        $dims = function ($r) use ($codigos) {
            return [
                'Fecha'       => $r->f,
                'Mes'         => $r->mes,
                'Semana'      => $r->semana,
                'Día'         => $r->dia_semana,
                'Canal'       => $r->canal,
                'Subcanal'    => $r->subcanal,
                'Cód. tienda' => isset($codigos[$r->sucursal]) ? (string) $codigos[$r->sucursal] : 'Sin código',
                'Tienda'      => $r->sucursal,
                'Marca'       => $r->marca,
                'Categoría'   => $r->categoria,
                'Localidad'   => $r->localidad,
                'SSS'         => $r->filtro_sss,
            ];
        };
        $reg = function ($r) use (&$info, &$fechaInfo) {
            if (!isset($info[$r->sucursal])) {
                $info[$r->sucursal] = [$r->canal, $r->subcanal, $r->localidad, $r->filtro_sss];
            }
            if (!isset($fechaInfo[$r->f])) {
                $fechaInfo[$r->f] = [$r->mes, $r->semana, $r->dia_semana];
            }
        };
        $cols = "fecha_documento::text AS f, mes, semana::text AS semana, dia_semana, sucursal,
                 sucursal_3_1 AS canal, sucursal_2_1 AS subcanal, marca, categoria, localidad, filtro_sss";
        $grp = "fecha_documento::text, mes, semana, dia_semana, sucursal, sucursal_3_1, sucursal_2_1,
                 marca, categoria, localidad, filtro_sss";

        // Combos tienda|marca con actividad (venta o meta): el stock solo se muestra para esos
        $conActividad = [];

        // Metas
        $metaDia = [];
        $metaRows = [];
        foreach ($db->table($rep)->selectRaw($cols . ', SUM(meta_venta) AS meta')
            ->where('tipo_fila', 'metas_std')->whereBetween('fecha_documento', [$ini, $fin])
            ->groupBy(DB::raw($grp))->havingRaw('SUM(meta_venta) > 0')->cursor() as $r) {
            $reg($r);
            $metaDia[$r->f . '|' . $r->sucursal] = true;
            $conActividad[$r->sucursal . '|' . $r->marca] = true;
            $metaRows[] = $dims($r) + ['meta_vta' => round((float) $r->meta, 2)];
        }

        // Tráfico por tienda-día (conteo > 0: 0 = contador caído, no "cero visitas")
        $ffDia = [];
        foreach ($db->table('tbretail_conteos as t')
            ->join('location_id_tienda as l', 'l.idtienda', '=', 't.entidad_id')
            ->join('automatizacion_dm_sucursales_activas as s', 's.idsucursal', '=', 'l.idtienda')
            ->where('t.tipo', 'tienda')->where('t.conteo', '>', 0)
            ->whereBetween('t.fecha', [$ini, $fin])
            ->groupBy(DB::raw('t.fecha::date'), 's.sucursal')
            ->selectRaw('t.fecha::date::text AS f, s.sucursal, SUM(t.conteo) AS ff')
            ->cursor() as $r) {
            $ffDia[$r->f . '|' . $r->sucursal] = (float) $r->ff;
        }

        // Ventas
        $ventaRows = [];
        foreach ($db->table($rep)->selectRaw($cols . ",
                SUM(importe_subtotal) AS vta,
                SUM(importe_subtotal - costo_venta_neta) AS gm,
                SUM(costo_venta_neta) AS costo,
                SUM(unidades) AS unds,
                SUM(flag_tickets_act) AS tk,
                SUM(CASE WHEN tipo_doc LIKE 'NC%' THEN -importe_subtotal ELSE 0 END) AS devol")
            ->where('tipo_fila', 'ventas_act')->whereBetween('fecha_documento', [$ini, $fin])
            ->groupBy(DB::raw($grp))->cursor() as $r) {
            $reg($r);
            $k = $r->f . '|' . $r->sucursal;
            $vta = round((float) $r->vta, 2);
            if (abs($vta) > 0.004 || (int) $r->unds !== 0) {
                $conActividad[$r->sucursal . '|' . $r->marca] = true;
                            } else {
                continue; // fila sin venta ni unidades
            }
            $tk  = (int) $r->tk;
            $ventaRows[] = $dims($r) + [
                'vta26'     => $vta,
                'gm26'      => round((float) $r->gm, 2),
                'costo'     => round((float) $r->costo, 2),
                'unds26'    => (int) $r->unds,
                'tickets26' => $tk,
                'devol'     => round((float) $r->devol, 2),
                'vta_cm'    => isset($metaDia[$k]) ? $vta : 0,
                'tickets_cf'=> isset($ffDia[$k]) ? $tk : 0,
            ];
        }

        // Tráfico (una fila por tienda-día)
        $ffRows = [];
        foreach ($ffDia as $k => $ff) {
            list($f, $suc) = explode('|', $k, 2);
            if (!isset($info[$suc]) || !isset($fechaInfo[$f])) continue;
            $o = (object) [
                'f' => $f, 'mes' => $fechaInfo[$f][0], 'semana' => $fechaInfo[$f][1], 'dia_semana' => $fechaInfo[$f][2],
                'sucursal' => $suc, 'canal' => $info[$suc][0], 'subcanal' => $info[$suc][1],
                'marca' => 'MULTIMARCA',
                'categoria' => '—', 'localidad' => $info[$suc][2], 'filtro_sss' => $info[$suc][3],
            ];
            $ffRows[] = $dims($o) + ['ff' => (int) round($ff)];
        }

        // Descuentos de promociones (ya prorrateados por línea en el ETL; con IGV; NC en negativo)
        $dsctoRows = [];
        foreach ($db->table('automatizacion_pla_ventas_diarias')
            ->whereBetween('fecha_documento', [$ini, $fin])
            ->groupBy(DB::raw('fecha_documento::text'), 'idsucursal', 'marca', 'categoria')
            ->selectRaw('fecha_documento::text AS f, idsucursal, marca, categoria, SUM(importe_descuento_con_igv) AS d')
            ->cursor() as $r) {
            if ($r->d === null || abs((float) $r->d) < 0.005 || !isset($porId[$r->idsucursal])) continue;
            $suc = $porId[$r->idsucursal];
            if (!isset($info[$suc]) || !isset($fechaInfo[$r->f])) continue;
            $o = (object) [
                'f' => $r->f, 'mes' => $fechaInfo[$r->f][0], 'semana' => $fechaInfo[$r->f][1], 'dia_semana' => $fechaInfo[$r->f][2],
                'sucursal' => $suc, 'canal' => $info[$suc][0], 'subcanal' => $info[$suc][1],
                'marca' => $r->marca, 'categoria' => $r->categoria, 'localidad' => $info[$suc][2], 'filtro_sss' => $info[$suc][3],
            ];
            $dsctoRows[] = $dims($o) + ['dscto' => round((float) $r->d / $igv, 2)];
        }

        // Stock de cierre (saldo: no se suma entre días)
        $stockRows = [];
        $fechasStock = $this->fechasStock($db, $ini, $fin);
        if ($fechasStock) {
            $dias = [1 => 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
            foreach ($db->table('automatizacion_stock_diario_resumen as r')
                ->join('automatizacion_dm_almacen_tipo as t', 't.idalmacen', '=', 'r.idalmacen')
                ->leftJoin('datamart_calendario as c', 'c.fecha', '=', 'r.fecha')
                ->whereIn('t.tipo_almacen', ['TIENDA', 'ECOMMERCE', 'CONSIGNACION EN TIENDA'])
                ->whereIn('r.fecha', $fechasStock)
                ->groupBy(DB::raw('r.fecha, r.semana, r.sucursal, r.sucursal_3_1, r.sucursal_2_1, r.marca, r.categoria, r.filtro_sss, r.localidad'))
                ->selectRaw('r.fecha::text AS f, MAX(c.mes_nombre) AS mes, r.semana::text AS semana, r.sucursal,
                    r.sucursal_3_1 AS canal, r.sucursal_2_1 AS subcanal, r.marca, r.categoria, r.filtro_sss, r.localidad,
                    SUM(r.inv_unds) AS u, SUM(r.inv_costo) AS c')
                ->cursor() as $r) {
                if ((int) $r->u === 0 && abs((float) $r->c) < 0.005) continue;           // stock vacío
                if (!isset($conActividad[$r->sucursal . '|' . $r->marca])) continue;    // marca sin venta/meta en la tienda
                $r->dia_semana = $dias[Carbon::parse($r->f)->dayOfWeekIso];
                $stockRows[] = $dims($r) + [
                    'inv_unds_act'  => (int) $r->u,
                    'inv_costo_act' => round((float) $r->c, 2),
                    '_stk_fecha'    => $r->f,
                ];
            }
        }

        return response()->json([
            'ini'  => $ini,
            'fin'  => $fin,
            'rows' => array_merge($ventaRows, $metaRows, $dsctoRows, $ffRows, $stockRows),
        ]);
    }

    /** Fechas de stock a enviar: todas si ≤62 días; si no, solo cierres de semana y mes. */
    private function fechasStock($db, string $ini, string $fin): array
    {
        $fechas = $db->table('automatizacion_stock_diario_fechas')
            ->whereBetween('fecha', [$ini, $fin])->orderBy('fecha')->pluck('fecha')
            ->map(function ($d) { return Carbon::parse($d)->toDateString(); })->all();
        if (!$fechas) return [];
        if (count($fechas) <= 62) return $fechas;
        $cierres = [];
        foreach ($fechas as $f) {
            $c = Carbon::parse($f);
            $cierres['s' . $c->format('o-W')] = $f;
            $cierres['m' . $c->format('Y-m')] = $f;
        }
        return array_values(array_unique($cierres));
    }

    /* ─────────────────────────────────────────────────────────
       DETALLE POR SKU (modelo = codigo_padre, o SKU = codigo_hijo)
       Fuente: automatizacion_pla_ventas_diarias (única con codigo_hijo) limitada a las
       sucursales activas. Puede diferir ~0.1% de la pestaña Tabla Dinámica (que sale
       del reporte) y, a diferencia de ella, incluye los suministros sin modelo.
    ───────────────────────────────────────────────────────── */
    private function filtrosSku(Request $request): array
    {
        return [
            'tienda'    => trim((string) $request->input('tienda')),
            'marca'     => trim((string) $request->input('marca')),
            'categoria' => trim((string) $request->input('categoria')),
            'q'         => trim((string) $request->input('q')),
        ];
    }

    /** Consulta base de ventas por SKU con los filtros aplicados. */
    private function baseSku($db, string $ini, string $fin, array $f)
    {
        $q = $db->table('automatizacion_pla_ventas_diarias as p')
            ->join('automatizacion_dm_sucursales_activas as s', 's.idsucursal', '=', 'p.idsucursal')
            ->where('s.activa', true) // igual que el SP del reporte: ECOMMERCE OFF (activa=false) queda fuera
            ->whereBetween('p.fecha_documento', [$ini, $fin]);
        if ($f['tienda'] !== '')    $q->where('s.sucursal', $f['tienda']);
        if ($f['marca'] !== '')     $q->where('p.marca', $f['marca']);
        if ($f['categoria'] !== '') $q->where('p.categoria', $f['categoria']);
        if ($f['q'] !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $f['q']) . '%';
            $q->where(function ($w) use ($like) {
                $w->where('p.codigo_hijo', 'ilike', $like)
                  ->orWhere('p.codigo_padre', 'ilike', $like)
                  ->orWhere('p.descripcion_hijo', 'ilike', $like)
                  ->orWhere('p.descripcion_padre', 'ilike', $like);
            });
        }
        return $q;
    }

    public function sku(Request $request)
    {
        list($ini, $fin) = $this->rango($request, self::MAX_DIAS_PANTALLA);
        $nivel = $request->input('nivel') === 'sku' ? 'sku' : 'modelo';
        $f = $this->filtrosSku($request);
        $db = DB::connection('pgsql');
        $igv = self::IGV;
        $limite = 3000;

        // Ventas agregadas en el rango
        if ($nivel === 'sku') {
            $grp  = ['p.codigo_hijo', 'p.descripcion_hijo', 'p.codigo_padre', 'p.descripcion_padre', 'p.marca', 'p.categoria'];
            $sel  = 'p.codigo_hijo AS cod, p.descripcion_hijo AS descr, p.codigo_padre AS modelo, p.descripcion_padre AS modelo_descr, p.marca, p.categoria';
        } else {
            $grp  = ['p.codigo_padre', 'p.descripcion_padre', 'p.marca', 'p.categoria'];
            $sel  = 'p.codigo_padre AS cod, p.descripcion_padre AS descr, p.marca, p.categoria';
        }
        $ventas = $this->baseSku($db, $ini, $fin, $f)
            ->selectRaw($sel . ",
                SUM(p.importe_subtotal) AS vta,
                SUM(p.unidades) AS unds,
                SUM(p.costo_venta_neta) AS costo,
                SUM(p.importe_descuento_con_igv) AS dscto,
                SUM(CASE WHEN p.tipo_doc LIKE 'NC%' THEN -p.importe_subtotal ELSE 0 END) AS devol,
                COUNT(DISTINCT p.idsucursal) AS tiendas")
            ->groupBy($grp)
            ->orderByRaw('SUM(p.importe_subtotal) DESC NULLS LAST')
            ->get();

        $total = $ventas->count();
        $tot = ['vta' => 0.0, 'unds' => 0.0, 'costo' => 0.0];
        foreach ($ventas as $r) {
            $tot['vta'] += (float) $r->vta; $tot['unds'] += (float) $r->unds; $tot['costo'] += (float) $r->costo;
        }
        $ventas = $ventas->slice(0, $limite)->values();

        // Stock al cierre del rango (último día cargado <= fin), solo sucursales activas y filtros
        $fStock = $db->table('automatizacion_stock_semanal')->where('fecha', '<=', $fin)->max('fecha');
        $stock = [];
        $tallas = [];
        if ($fStock && $ventas->count()) {
            $claves = $ventas->pluck('cod')->filter()->unique()->values()->all();
            $col = $nivel === 'sku' ? 't.codigo_hijo' : 't.codigo_padre';
            $qs = $db->table('automatizacion_stock_semanal as t')
                ->join('automatizacion_dm_sucursales_activas as s', 's.idsucursal', '=', 't.idsucursal')
                ->where('s.activa', true)
                ->where('t.fecha', $fStock)
                ->whereIn($col, $claves);
            if ($f['tienda'] !== '') $qs->where('s.sucursal', $f['tienda']);
            foreach ($qs->groupBy($col)->selectRaw($col . ' AS cod, SUM(t.stock) AS u, SUM(t.costo_mn) AS c')->cursor() as $r) {
                $stock[$r->cod] = [(float) $r->u, (float) $r->c];
            }
            if ($nivel === 'sku') {
                foreach ($db->table('automatizacion_stock_semanal')->where('fecha', $fStock)
                    ->whereIn('codigo_hijo', $claves)->groupBy('codigo_hijo', 'talla', 'color')
                    ->selectRaw('codigo_hijo AS cod, talla, color')->cursor() as $r) {
                    if (!isset($tallas[$r->cod])) $tallas[$r->cod] = [$r->talla, $r->color];
                }
            }
        }

        $rows = [];
        foreach ($ventas as $r) {
            $vta = (float) $r->vta; $unds = (float) $r->unds; $costo = (float) $r->costo;
            $st = isset($stock[$r->cod]) ? $stock[$r->cod] : null;
            $row = [
                'cod'        => $r->cod !== null ? $r->cod : 'SIN CÓDIGO',
                'descr'      => $r->descr,
                'marca'      => $r->marca,
                'categoria'  => $r->categoria,
                'venta'      => round($vta, 2),
                'devol'      => round((float) $r->devol, 2),
                'unds'       => round($unds, 0),
                'costo'      => round($costo, 2),
                'margen'     => round($vta - $costo, 2),
                'margen_pct' => $vta > 0 ? round(($vta - $costo) / $vta * 100, 1) : null,
                'dscto'      => $r->dscto === null ? null : round((float) $r->dscto / $igv, 2),
                'pprom'      => $unds > 0 ? round($vta / $unds, 2) : null,
                'tiendas'    => (int) $r->tiendas,
                'stock'      => $st ? round($st[0], 0) : null,
                'stock_costo'=> $st ? round($st[1], 2) : null,
                // % vendido = unidades vendidas / (vendidas + stock actual)
                'pct_vendido'=> ($st && ($unds + $st[0]) > 0) ? round($unds / ($unds + $st[0]) * 100, 1) : null,
            ];
            if ($nivel === 'sku') {
                $row['modelo'] = $r->modelo;
                $row['talla']  = isset($tallas[$r->cod]) ? $tallas[$r->cod][0] : null;
                $row['color']  = isset($tallas[$r->cod]) ? $tallas[$r->cod][1] : null;
            }
            $rows[] = $row;
        }

        $resp = [
            'ini' => $ini, 'fin' => $fin, 'nivel' => $nivel,
            'total' => $total, 'mostrando' => count($rows),
            'fecha_stock' => $fStock ? Carbon::parse($fStock)->toDateString() : null,
            'totales' => ['venta' => round($tot['vta'], 2), 'unds' => round($tot['unds'], 0), 'costo' => round($tot['costo'], 2)],
            'rows' => $rows,
        ];

        if ($request->input('opc')) {
            $o = $db->table('automatizacion_pla_ventas_diarias as p')
                ->join('automatizacion_dm_sucursales_activas as s', 's.idsucursal', '=', 'p.idsucursal')
                ->where('s.activa', true)
                ->whereBetween('p.fecha_documento', [$ini, $fin]);
            $resp['opciones'] = [
                'tiendas'    => (clone $o)->distinct()->orderBy('s.sucursal')->pluck('s.sucursal')->all(),
                'marcas'     => (clone $o)->whereNotNull('p.marca')->distinct()->orderBy('p.marca')->pluck('p.marca')->all(),
                'categorias' => (clone $o)->whereNotNull('p.categoria')->distinct()->orderBy('p.categoria')->pluck('p.categoria')->all(),
            ];
        }
        return response()->json($resp);
    }

    /** CSV por SKU: una fila por fecha × tienda × SKU (o modelo). */
    public function skuExport(Request $request)
    {
        list($ini, $fin) = $this->rango($request, self::MAX_DIAS_EXPORT);
        $nivel = $request->input('nivel') === 'sku' ? 'sku' : 'modelo';
        $f = $this->filtrosSku($request);
        $igv = self::IGV;
        $nombre = "seguimiento_{$nivel}_{$ini}_{$fin}.csv";

        return response()->streamDownload(function () use ($ini, $fin, $nivel, $f, $igv) {
            $db = DB::connection('pgsql');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $cab = ['fecha', 'cod_tienda', 'tienda', 'marca', 'categoria', 'subcategoria', 'codigo_padre', 'descripcion_padre'];
            if ($nivel === 'sku') { $cab[] = 'codigo_hijo'; $cab[] = 'descripcion_hijo'; }
            $cab = array_merge($cab, ['venta_neta', 'devoluciones', 'unidades_netas', 'costo_mercaderia', 'margen_bruto', 'descuentos_promociones']);
            fputcsv($out, $cab);

            $grp = ['p.fecha_documento', 'p.idsucursal', 's.sucursal', 'p.marca', 'p.categoria', 'p.subcategoria', 'p.codigo_padre', 'p.descripcion_padre'];
            $sel = "p.fecha_documento::text AS f, p.idsucursal, s.sucursal, p.marca, p.categoria, p.subcategoria, p.codigo_padre, p.descripcion_padre";
            if ($nivel === 'sku') { $grp[] = 'p.codigo_hijo'; $grp[] = 'p.descripcion_hijo'; $sel .= ', p.codigo_hijo, p.descripcion_hijo'; }
            $q = $this->baseSku($db, $ini, $fin, $f)
                ->selectRaw($sel . ",
                    SUM(p.importe_subtotal) AS vta, SUM(p.unidades) AS unds, SUM(p.costo_venta_neta) AS costo,
                    SUM(p.importe_descuento_con_igv) AS dscto,
                    SUM(CASE WHEN p.tipo_doc LIKE 'NC%' THEN -p.importe_subtotal ELSE 0 END) AS devol")
                ->groupBy($grp)
                ->orderBy('p.fecha_documento')->orderBy('s.sucursal');
            foreach ($q->cursor() as $r) {
                $vta = (float) $r->vta; $costo = (float) $r->costo;
                $linea = [$r->f, $r->idsucursal, $r->sucursal, $r->marca, $r->categoria, $r->subcategoria, $r->codigo_padre, $r->descripcion_padre];
                if ($nivel === 'sku') { $linea[] = $r->codigo_hijo; $linea[] = $r->descripcion_hijo; }
                $linea[] = round($vta, 2);
                $linea[] = round((float) $r->devol, 2);
                $linea[] = round((float) $r->unds, 0);
                $linea[] = round($costo, 2);
                $linea[] = round($vta - $costo, 2);
                $linea[] = $r->dscto === null ? '' : round((float) $r->dscto / $igv, 2);
                fputcsv($out, $linea);
            }
            fclose($out);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Detalle por sucursal (FF · TO · Tickets · ATV · CR vs 2025): mismo cálculo que la vista Follow-up FF vs TO. */
    public function sucursales(Request $request)
    {
        return app(DashboardFfToController::class)->data($request, app(\App\Services\TbRetailService::class));
    }

    public function export(Request $request)
    {
        list($ini, $fin) = $this->rango($request, self::MAX_DIAS_EXPORT);
        $nivel = $request->input('nivel') === 'categoria' ? 'categoria' : 'tienda';
        $nombre = "seguimiento_tiendas_{$nivel}_{$ini}_{$fin}.csv";

        return response()->streamDownload(function () use ($ini, $fin, $nivel) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para Excel
            if ($nivel === 'categoria') {
                $this->csvCategoria($out, $ini, $fin);
            } else {
                $cols = $this->columnas();
                fputcsv($out, array_values($cols));
                foreach ($this->filas($ini, $fin) as $r) {
                    $linea = [];
                    foreach (array_keys($cols) as $k) {
                        $linea[] = $r[$k] === null ? '' : $r[$k];
                    }
                    fputcsv($out, $linea);
                }
            }
            fclose($out);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Orden y encabezados del CSV a nivel tienda. */
    private function columnas(): array
    {
        return [
            'fecha' => 'fecha', 'cod_tienda' => 'cod_tienda', 'tienda' => 'tienda',
            'marca' => 'marca', 'canal' => 'canal', 'subcanal' => 'subcanal',
            'venta_neta' => 'venta_neta', 'venta_bruta' => 'venta_bruta',
            'devoluciones' => 'devoluciones', 'unidades' => 'unidades_netas',
            'tickets' => 'tickets', 'descuentos' => 'descuentos_promociones',
            'costo' => 'costo_mercaderia', 'margen' => 'margen_bruto',
            'margen_pct' => 'margen_pct', 'meta' => 'meta_venta',
            'cumplimiento' => 'cumplimiento_pct', 'ff' => 'trafico_ff',
            'conversion' => 'conversion_pct', 'stock_unds' => 'stock_unidades',
            'stock_costo' => 'stock_costo', 'observacion' => 'observacion',
        ];
    }

    private function rango(Request $request, int $maxDias): array
    {
        $ayer = Carbon::yesterday();
        $ini = $this->fecha($request->input('ini'), $ayer->copy()->startOfMonth());
        $fin = $this->fecha($request->input('fin'), $ayer);
        if ($ini->gt($fin)) { $t = $ini; $ini = $fin; $fin = $t; }
        // Solo días cerrados: hoy es parcial.
        if ($fin->gt($ayer)) $fin = $ayer->copy();
        if ($ini->gt($fin)) $ini = $fin->copy();
        if ($ini->diffInDays($fin) + 1 > $maxDias) $ini = $fin->copy()->subDays($maxDias - 1);
        return [$ini->toDateString(), $fin->toDateString()];
    }

    private function fecha($v, Carbon $def): Carbon
    {
        if (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            try { return Carbon::createFromFormat('Y-m-d', $v)->startOfDay(); } catch (\Exception $e) {}
        }
        return $def->copy()->startOfDay();
    }

    /**
     * Filas día × tienda.
     * @return array[]
     */
    private function filas(string $ini, string $fin): array
    {
        $db = DB::connection('pgsql');
        $igv = self::IGV;

        $ventas = $db->table('automatizacion_pla_reporte_ventas')
            ->selectRaw("
                fecha_documento::date AS f, sucursal,
                MAX(sucursal_3_1) AS canal, MAX(sucursal_2_1) AS subcanal,
                STRING_AGG(DISTINCT marca, ' / ') AS marca,
                SUM(importe_subtotal) AS neta,
                SUM(CASE WHEN tipo_doc LIKE 'NC%' THEN 0 ELSE importe_subtotal END) AS bruta,
                SUM(CASE WHEN tipo_doc LIKE 'NC%' THEN -importe_subtotal ELSE 0 END) AS devol,
                SUM(unidades) AS unds,
                SUM(flag_tickets_act) AS tickets,
                SUM(costo_venta_neta) AS costo
            ")
            ->where('tipo_fila', 'ventas_act')
            ->whereBetween('fecha_documento', [$ini, $fin])
            ->groupBy(DB::raw('fecha_documento::date'), 'sucursal')
            ->get();

        $metas = [];
        foreach ($db->table('automatizacion_pla_reporte_ventas')
            ->selectRaw("fecha_documento::date AS f, sucursal, MAX(sucursal_3_1) AS canal, MAX(sucursal_2_1) AS subcanal,
                STRING_AGG(DISTINCT marca, ' / ') AS marca, SUM(meta_venta) AS meta")
            ->where('tipo_fila', 'metas_std')
            ->whereBetween('fecha_documento', [$ini, $fin])
            ->groupBy(DB::raw('fecha_documento::date'), 'sucursal')
            ->havingRaw('SUM(meta_venta) > 0')
            ->cursor() as $m) {
            $metas[$m->f . '|' . $m->sucursal] = $m;
        }

        $codigos = $db->table('automatizacion_dm_sucursales_activas')
            ->pluck('idsucursal', 'sucursal')->all();

        // Descuentos de promociones: ya viene prorrateado por línea (ETL), con IGV,
        // notas de crédito en negativo. NULL = sin dato (no se convierte en 0).
        $nombrePorId = array_flip($codigos);
        $descMap = [];
        foreach ($db->table('automatizacion_pla_ventas_diarias')
            ->whereBetween('fecha_documento', [$ini, $fin])
            ->groupBy(DB::raw('fecha_documento::date'), 'idsucursal')
            ->selectRaw('fecha_documento::date AS f, idsucursal, SUM(importe_descuento_con_igv) AS d')
            ->cursor() as $r) {
            if ($r->d === null || !isset($nombrePorId[$r->idsucursal])) continue;
            $descMap[$r->f . '|' . $nombrePorId[$r->idsucursal]] = (float) $r->d / $igv;
        }

        // Tráfico: solo conteos > 0 (0 = contador caído, no "cero visitas").
        $ffMap = [];
        foreach ($db->table('tbretail_conteos as t')
            ->join('location_id_tienda as l', 'l.idtienda', '=', 't.entidad_id')
            ->join('automatizacion_dm_sucursales_activas as s', 's.idsucursal', '=', 'l.idtienda')
            ->where('t.tipo', 'tienda')->where('t.conteo', '>', 0)
            ->whereBetween('t.fecha', [$ini, $fin])
            ->groupBy(DB::raw('t.fecha::date'), 's.sucursal')
            ->selectRaw('t.fecha::date AS f, s.sucursal, SUM(t.conteo) AS ff')
            ->cursor() as $r) {
            $ffMap[$r->f . '|' . $r->sucursal] = (float) $r->ff;
        }

        // Stock de cierre del día en almacenes de venta.
        $stockMap = [];
        foreach ($db->table('automatizacion_stock_diario_resumen as r')
            ->join('automatizacion_dm_almacen_tipo as t', 't.idalmacen', '=', 'r.idalmacen')
            ->whereIn('t.tipo_almacen', ['TIENDA', 'ECOMMERCE', 'CONSIGNACION EN TIENDA'])
            ->whereBetween('r.fecha', [$ini, $fin])
            ->groupBy(DB::raw('r.fecha::date'), 'r.sucursal')
            ->selectRaw('r.fecha::date AS f, r.sucursal, SUM(r.inv_unds) AS u, SUM(r.inv_costo) AS c')
            ->cursor() as $r) {
            $stockMap[$r->f . '|' . $r->sucursal] = [(float) $r->u, (float) $r->c];
        }
        $fechasStock = $db->table('automatizacion_stock_diario_fechas')
            ->whereBetween('fecha', [$ini, $fin])->pluck('fecha')
            ->map(function ($d) { return Carbon::parse($d)->toDateString(); })->flip()->all();

        $rows = [];
        $usadas = [];
        foreach ($ventas as $v) {
            $k = $v->f . '|' . $v->sucursal;
            $usadas[$k] = true;
            $rows[] = $this->armarFila(
                $v->f, $v->sucursal, $codigos, $v, isset($metas[$k]) ? (float) $metas[$k]->meta : null,
                isset($ffMap[$k]) ? $ffMap[$k] : null,
                isset($stockMap[$k]) ? $stockMap[$k] : null,
                isset($fechasStock[$v->f]), $igv, '', isset($descMap[$k]) ? $descMap[$k] : null
            );
        }
        // Días con meta pero sin ninguna venta registrada: venta 0 real, se marca.
        foreach ($metas as $k => $m) {
            if (isset($usadas[$k])) continue;
            $z = (object) ['canal' => $m->canal, 'subcanal' => $m->subcanal, 'marca' => $m->marca,
                'neta' => 0, 'bruta' => 0, 'devol' => 0, 'unds' => 0, 'tickets' => 0, 'costo' => 0];
            $rows[] = $this->armarFila(
                $m->f, $m->sucursal, $codigos, $z, (float) $m->meta,
                isset($ffMap[$k]) ? $ffMap[$k] : null,
                isset($stockMap[$k]) ? $stockMap[$k] : null,
                isset($fechasStock[$m->f]), $igv, 'Sin ventas en el día', null
            );
        }

        usort($rows, function ($a, $b) {
            return [$a['fecha'], $a['tienda']] <=> [$b['fecha'], $b['tienda']];
        });
        return $rows;
    }

    private function armarFila($f, $sucursal, array $codigos, $v, $meta, $ff, $stock, bool $hayStockEseDia, float $igv, string $obs = '', $desc = null): array
    {
        $neta  = (float) $v->neta;
        $bruta = (float) $v->bruta;
        $costo = (float) $v->costo;
        $tk    = (int) $v->tickets;

        $obsList = $obs !== '' ? [$obs] : [];
        if ($meta === null) $obsList[] = 'Sin meta cargada';
        if ($ff === null)   $obsList[] = 'Sin tráfico (contador)';
        if ($stock === null && $hayStockEseDia) $obsList[] = 'Sin stock';
        if (!isset($codigos[$sucursal])) $obsList[] = 'Sin código de tienda';

        // Descuento de promociones (sin IGV). null = sin datos del datamart.
        $desc = $desc !== null ? round($desc, 2) : null;

        return [
            'fecha'        => $f,
            'cod_tienda'   => isset($codigos[$sucursal]) ? (int) $codigos[$sucursal] : null,
            'tienda'       => $sucursal,
            'marca'        => $v->marca,
            'canal'        => $v->canal,
            'subcanal'     => $v->subcanal,
            'venta_neta'   => round($neta, 2),
            'venta_bruta'  => round($bruta, 2),
            'devoluciones' => round((float) $v->devol, 2),
            'unidades'     => (int) $v->unds,
            'tickets'      => $tk,
            'descuentos'   => $desc,
            'costo'        => round($costo, 2),
            'margen'       => round($neta - $costo, 2),
            'margen_pct'   => $neta > 0 ? round(($neta - $costo) / $neta * 100, 1) : null,
            'meta'         => $meta !== null ? round($meta, 2) : null,
            'cumplimiento' => ($meta !== null && $meta > 0) ? round($neta / $meta * 100, 1) : null,
            'ff'           => $ff !== null ? (int) round($ff) : null,
            'conversion'   => ($ff !== null && $ff > 0) ? round($tk / $ff * 100, 2) : null,
            'stock_unds'   => $stock !== null ? (int) round($stock[0]) : null,
            'stock_costo'  => $stock !== null ? round($stock[1], 2) : null,
            'observacion'  => implode('; ', $obsList),
        ];
    }

    private function kpis(array $rows): array
    {
        $neta = $meta = $tk = $ffTk = $ff = $metaVta = 0.0;
        $costo = 0.0; $devol = 0.0; $bajoMeta = 0; $sinMeta = 0; $sinFf = 0;
        $tiendas = [];
        foreach ($rows as $r) {
            $neta += $r['venta_neta']; $costo += $r['costo']; $devol += $r['devoluciones'];
            $tk += $r['tickets'];
            $tiendas[$r['tienda']] = true;
            if ($r['meta'] !== null) { $metaVta += $r['meta']; $meta += $r['venta_neta']; }
            if ($r['ff'] !== null)   { $ff += $r['ff']; $ffTk += $r['tickets']; }
        }
        // Alertas por tienda en el rango: acumulado contra meta.
        $porTienda = [];
        foreach ($rows as $r) {
            $t = $r['tienda'];
            if (!isset($porTienda[$t])) $porTienda[$t] = ['v' => 0.0, 'm' => 0.0, 'conMeta' => false, 'conFf' => false];
            if ($r['meta'] !== null) { $porTienda[$t]['conMeta'] = true; $porTienda[$t]['v'] += $r['venta_neta']; $porTienda[$t]['m'] += $r['meta']; }
            if ($r['ff'] !== null) $porTienda[$t]['conFf'] = true;
        }
        foreach ($porTienda as $p) {
            if (!$p['conMeta']) $sinMeta++;
            elseif ($p['m'] > 0 && $p['v'] / $p['m'] < 0.9) $bajoMeta++;
            if (!$p['conFf']) $sinFf++;
        }
        return [
            'tiendas'     => count($tiendas),
            'venta_neta'  => round($neta, 2),
            'devoluciones'=> round($devol, 2),
            'margen_pct'  => $neta > 0 ? round(($neta - $costo) / $neta * 100, 1) : null,
            'cumplimiento'=> $metaVta > 0 ? round($meta / $metaVta * 100, 1) : null,
            'conversion'  => $ff > 0 ? round($ffTk / $ff * 100, 2) : null,
            'bajo_meta'   => $bajoMeta,
            'sin_meta'    => $sinMeta,
            'sin_ff'      => $sinFf,
        ];
    }

    /** CSV con el detalle por categoría (día × tienda × marca × categoría). */
    private function csvCategoria($out, string $ini, string $fin): void
    {
        $db = DB::connection('pgsql');
        $codigos = $db->table('automatizacion_dm_sucursales_activas')->pluck('idsucursal', 'sucursal')->all();
        fputcsv($out, ['fecha', 'cod_tienda', 'tienda', 'marca', 'categoria', 'subcategoria', 'venta_neta',
            'devoluciones', 'unidades_netas', 'costo_mercaderia', 'meta_venta']);

        $q = $db->table('automatizacion_pla_reporte_ventas')
            ->selectRaw("
                fecha_documento::date AS f, sucursal, marca, categoria, subcategoria,
                SUM(CASE WHEN tipo_fila = 'ventas_act' THEN importe_subtotal ELSE 0 END) AS neta,
                SUM(CASE WHEN tipo_fila = 'ventas_act' AND tipo_doc LIKE 'NC%' THEN -importe_subtotal ELSE 0 END) AS devol,
                SUM(CASE WHEN tipo_fila = 'ventas_act' THEN unidades ELSE 0 END) AS unds,
                SUM(CASE WHEN tipo_fila = 'ventas_act' THEN costo_venta_neta ELSE 0 END) AS costo,
                SUM(CASE WHEN tipo_fila = 'metas_std' THEN meta_venta ELSE 0 END) AS meta,
                BOOL_OR(tipo_fila = 'ventas_act') AS hay_venta,
                BOOL_OR(tipo_fila = 'metas_std' AND meta_venta > 0) AS hay_meta
            ")
            ->whereIn('tipo_fila', ['ventas_act', 'metas_std'])
            ->whereBetween('fecha_documento', [$ini, $fin])
            ->groupBy(DB::raw('fecha_documento::date'), 'sucursal', 'marca', 'categoria', 'subcategoria')
            ->orderBy(DB::raw('fecha_documento::date'))->orderBy('sucursal')
            ->cursor();

        foreach ($q as $r) {
            fputcsv($out, [
                $r->f,
                isset($codigos[$r->sucursal]) ? $codigos[$r->sucursal] : '',
                $r->sucursal, $r->marca, $r->categoria, $r->subcategoria,
                $r->hay_venta ? round((float) $r->neta, 2) : '',
                $r->hay_venta ? round((float) $r->devol, 2) : '',
                $r->hay_venta ? (int) $r->unds : '',
                $r->hay_venta ? round((float) $r->costo, 2) : '',
                $r->hay_meta ? round((float) $r->meta, 2) : '',
            ]);
        }
    }
}
