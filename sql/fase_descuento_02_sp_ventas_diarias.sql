-- =====================================================================
-- DESCUENTO (promociones) EN automatizacion_pla_ventas_diarias
-- PASO 2 de 3: SPs que cargan la columna nueva
-- ---------------------------------------------------------------------
-- Cambios respecto a las versiones vigentes (todo lo demás es idéntico):
--   a) CTE nueva temp_dscto: reparte el descuento de CABECERA del ticket
--      entre sus líneas (proporcional a importe_subtotal; si el ticket suma 0,
--      proporcional a cantidad). La suma de las líneas = descuento del ticket.
--      Notas de crédito (flag_notacredito='S') van en NEGATIVO.
--   b) temp2 trae la columna (LEFT JOIN temp_dscto por idtransaccion+secuencia).
--   c) INSERT/SELECT final agregan importe_descuento_con_igv = SUM(...).
-- Requiere haber corrido el PASO 1 (columna creada).
-- Se actualizan los DOS SPs que escriben en la tabla (diario e histórico) para
-- que una recarga histórica no vuelva a dejar la columna en NULL.
-- Antes de pisarlos, guarda el texto actual:
--   SELECT pg_get_functiondef('automatizacion_sp_pla_ventas_diarias(date,date)'::regprocedure);
--   SELECT pg_get_functiondef('automatizacion_sp_pla_ventas_diarias_historico(integer,date,date)'::regprocedure);
-- =====================================================================

-- ---------------------------------------------------------------------
-- A) Diario
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.automatizacion_sp_pla_ventas_diarias(p_fecha_ini date DEFAULT NULL::date, p_fecha_fin date DEFAULT NULL::date)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
DECLARE
    v_fecha_ini     DATE;
    v_fecha_fin     DATE;
    v_ts_inicio     TIMESTAMP;
    v_filas         INTEGER;
BEGIN
    PERFORM pg_advisory_xact_lock(613200);
    v_ts_inicio := clock_timestamp();

    ANALYZE public.datamart_ventas_actual;

    v_fecha_ini := COALESCE(p_fecha_ini, current_date - INTERVAL '7 days');
    v_fecha_fin := COALESCE(p_fecha_fin, current_date);

    DELETE FROM public.automatizacion_pla_ventas_diarias
    WHERE fecha_documento BETWEEN v_fecha_ini AND v_fecha_fin;

    INSERT INTO public.automatizacion_pla_ventas_diarias (
        empresa, codigo_hijo, descripcion_hijo, grupo_canal,
        fecha_documento, dia_semana, semana, dia_equivalente, mes,
        categoria, subcategoria, linea, sublinea,
        codigo_padre, descripcion_padre, coleccion,
        marca, proveedor, tipo_producto, origen, temporada,
        sucursal, tipo_doc, serie, documento, serie_documento,
        unidades, importe_subtotal, costo_venta_neta,
        mall, condicion, nro_tickets, pvp,
        idpersona, persona, motivo, idsucursal,
        grupo_origen_venta, vendedor,
        importe_descuento_con_igv
    )
    WITH temp_fec_obsoleto AS (
        SELECT
            v.fecha_documento,
            v.codigo_producto,
            MAX(pc3.fecha) AS fecha_obs
        FROM public.datamart_ventas_actual v
        INNER JOIN public.datamart_logistica_movimientos_actual pc3
            ON pc3.codigo_producto = v.codigo_producto
        WHERE v.fecha_documento BETWEEN v_fecha_ini AND v_fecha_fin
          AND pc3.IDMOVIMIENTO = 57
        GROUP BY v.fecha_documento, v.codigo_producto
    ),
    temp_costo AS (
        SELECT
            v.idtransaccion,
            v.secuencia,
            v.fecha_documento,
            v.codigo_producto,
            v.idempresa,
            v.idpersona,
            v.importe_subtotal,
            v.cantidad,
            b.iditem_obsolescencia,
            b.TIPO_COMPRA,
            v.motivo,
            v.FLAG_NOTACREDITO,
            obs.fecha_obs,
            COALESCE((
                SELECT x1.porc_asegurado / 100.0
                FROM public.dm_consignacion_parametro_persona x1
                WHERE b.idpersona = x1.idpersona
                LIMIT 1
            ), 0) AS porc_asegurado,
            COALESCE((
                SELECT pc.costo_unitario_mn
                FROM public.dm_productos_costos pc
                WHERE pc.idempresa = v.idempresa
                  AND pc.codigo_producto = b.codigo_producto
                LIMIT 1
            ), 0) AS costo_unitario_mn
        FROM public.datamart_ventas_actual v
        LEFT JOIN public.datamart_logistica_productos b
            ON upper(v.codigo_producto) = b.codigo_producto
        LEFT JOIN temp_fec_obsoleto obs
            ON v.fecha_documento = obs.fecha_documento
           AND v.codigo_producto = obs.codigo_producto
        WHERE v.fecha_documento BETWEEN v_fecha_ini AND v_fecha_fin
          AND b.idcategoria NOT IN (7, 10)
    ),
    -- NUEVO: descuento de cabecera del ticket prorrateado por línea
    temp_dscto AS (
        SELECT
            v.idtransaccion,
            v.secuencia,
            CASE
                WHEN v.importe_descuento IS NULL THEN NULL
                WHEN v.importe_descuento = 0     THEN 0
                ELSE (CASE WHEN COALESCE(v.flag_notacredito, 'N') = 'S' THEN -1 ELSE 1 END)
                     * CASE
                         WHEN SUM(v.importe_subtotal) OVER w <> 0
                             THEN v.importe_descuento * v.importe_subtotal / SUM(v.importe_subtotal) OVER w
                         WHEN SUM(v.cantidad) OVER w <> 0
                             THEN v.importe_descuento * v.cantidad / SUM(v.cantidad) OVER w
                         ELSE NULL
                       END
            END AS desc_linea
        FROM public.datamart_ventas_actual v
        LEFT JOIN public.datamart_logistica_productos b
            ON upper(v.codigo_producto) = b.codigo_producto
        WHERE v.fecha_documento BETWEEN v_fecha_ini AND v_fecha_fin
          AND b.idcategoria NOT IN (7, 10)
        WINDOW w AS (PARTITION BY v.idtransaccion)
    ),
    temp2 AS (
        SELECT
            e.empresa,
            CASE WHEN v.canal = 'BOUTIQUE' THEN 'PUBLICO GENERAL'
                 ELSE v.canal END                               AS grupo_canal,
            v.fecha_documento,
            f.dia_semana,
            f.semana,
            to_char(v.fecha_documento, 'dd')                   AS dia_equivalente,
            f.mes_nombre                                        AS mes,
            upper(v.codigo_producto)                           AS codigo_hijo,
            b.producto                                         AS descripcion_hijo,
            b.categoria,
            b.subcategoria,
            b.linea,
            b.sublinea,
            b.codigo_padre,
            b.descripcion_padre,
            b.coleccion,
            b.marca,
            b.proveedor,
            b.tipo_producto,
            b.hecho_en                                         AS origen,
            CASE WHEN b.linea = 'BOLSAS' THEN 'BOLSAS'
                 ELSE b.temporada END                          AS temporada,
            v.sucursal,
            v.tipo_doc,
            v.numero_serie,
            v.numero_documento,
            v.idpersona,
            v.persona,
            v.numero_serie || '-' || v.numero_documento        AS serie_documento,
            v.idsucursal,
            CASE WHEN v.motivo IN (
                     'DESCUENTO DE PRECIO','DESCUENTO POR PRONTO PAGO')
                 THEN 0 ELSE v.cantidad END                    AS unidades,
            v.importe_subtotal,
            (CASE
                WHEN tc.iditem_obsolescencia = 'OBSOLETO'
                 AND tc.fecha_obs <= v.fecha_documento          THEN 0
                WHEN tc.TIPO_COMPRA = 'MUESTRA'                 THEN 0
                WHEN tc.motivo IN (
                     'REBATE TXD','DESCUENTO DE PRECIO')        THEN 0
                WHEN tc.porc_asegurado = 0
                 THEN tc.costo_unitario_mn
                ELSE (COALESCE(v.importe_subtotal, 0)
                      / CASE v.cantidad WHEN 0 THEN 1
                                        ELSE v.cantidad END)
                     * tc.porc_asegurado
             END) * v.cantidad                                 AS costo_venta_neta,
            su.centro_comercial                                AS mall,
            v.motivo,
            CASE WHEN b.proveedor = 'YOBEL SCM COSTUME JEWELRY S.A.'
                   OR b.marca IN ('BOHOO','HERSCHEL','JOIN','SUPERGA')
                 THEN 'consignación' ELSE 'compra' END         AS condicion,
            v.idtransaccion                                    AS flag_ticket,
            v.grupo_origen_venta,
            v.vendedor,
            td.desc_linea                                      AS importe_descuento_con_igv
        FROM public.datamart_ventas_actual v
        LEFT JOIN public.datamart_logistica_productos b
            ON upper(v.codigo_producto) = b.codigo_producto
        LEFT JOIN temp_costo tc
            ON v.idtransaccion = tc.idtransaccion
           AND v.secuencia     = tc.secuencia
        LEFT JOIN temp_dscto td
            ON v.idtransaccion = td.idtransaccion
           AND v.secuencia     = td.secuencia
        LEFT JOIN public.dm_empresas e
            ON v.idempresa = e.idempresa
        LEFT JOIN public.datamart_calendario f
            ON v.fecha_documento = f.fecha
        LEFT JOIN public.dm_comercial_sucursales su
            ON v.idsucursal = su.idsucursal AND su.idempresa = 1
        WHERE v.fecha_documento BETWEEN v_fecha_ini AND v_fecha_fin
          AND b.idcategoria NOT IN (7, 10)
    )
    SELECT
        t2.empresa,
        t2.codigo_hijo,
        t2.descripcion_hijo,
        t2.grupo_canal,
        t2.fecha_documento,
        t2.dia_semana,
        t2.semana,
        t2.dia_equivalente,
        t2.mes,
        t2.categoria,
        t2.subcategoria,
        t2.linea,
        t2.sublinea,
        t2.codigo_padre,
        t2.descripcion_padre,
        t2.coleccion,
        t2.marca,
        t2.proveedor,
        t2.tipo_producto,
        t2.origen,
        t2.temporada,
        t2.sucursal,
        t2.tipo_doc,
        t2.numero_serie                     AS serie,
        t2.numero_documento                 AS documento,
        t2.serie_documento,
        SUM(t2.unidades)                    AS unidades,
        SUM(t2.importe_subtotal)            AS importe_subtotal,
        SUM(t2.costo_venta_neta)            AS costo_venta_neta,
        t2.mall,
        t2.condicion,
        t2.flag_ticket                      AS nro_tickets,
        pv.precio                           AS pvp,
        t2.idpersona,
        t2.persona,
        t2.motivo,
        t2.idsucursal,
        t2.grupo_origen_venta,
        t2.vendedor,
        SUM(t2.importe_descuento_con_igv)   AS importe_descuento_con_igv
    FROM temp2 t2
    LEFT JOIN public.lista_precios_detalle_item pv
        ON t2.codigo_padre = pv.codigo_producto AND pv.idlista = 27
    LEFT JOIN public.sfx_costo_unitario d
        ON d.codigo = t2.codigo_hijo
    GROUP BY
        t2.empresa, t2.codigo_hijo, t2.descripcion_hijo, t2.grupo_canal,
        t2.fecha_documento, t2.dia_semana, t2.semana, t2.dia_equivalente,
        t2.mes, t2.categoria, t2.subcategoria, t2.linea, t2.sublinea,
        t2.codigo_padre, t2.descripcion_padre, t2.coleccion, t2.marca,
        t2.proveedor, t2.tipo_producto, t2.origen, t2.temporada,
        t2.sucursal, t2.tipo_doc, t2.numero_serie, t2.numero_documento,
        t2.serie_documento, t2.mall, t2.condicion, t2.flag_ticket,
        pv.precio, t2.idpersona, t2.persona, t2.motivo,
        t2.idsucursal, t2.grupo_origen_venta, t2.vendedor;

    GET DIAGNOSTICS v_filas = ROW_COUNT;

    INSERT INTO public.automatizacion_control_ejecucion (
        tipo_ejecucion, p_fecha_ini, p_fecha_fin,
        filas_ventas_act, duracion_segundos, estado
    ) VALUES (
        CASE WHEN p_fecha_ini IS NULL THEN 'incremental' ELSE 'manual' END,
        v_fecha_ini,
        v_fecha_fin,
        v_filas,
        EXTRACT(EPOCH FROM (clock_timestamp() - v_ts_inicio)),
        'OK'
    );

EXCEPTION WHEN OTHERS THEN
    INSERT INTO public.automatizacion_control_ejecucion (
        tipo_ejecucion, p_fecha_ini, p_fecha_fin,
        duracion_segundos, estado, mensaje_error
    ) VALUES (
        'error',
        v_fecha_ini,
        v_fecha_fin,
        EXTRACT(EPOCH FROM (clock_timestamp() - v_ts_inicio)),
        'ERROR',
        SQLERRM
    );
    RAISE;
END;
$function$;


-- ---------------------------------------------------------------------
-- B) Histórico (misma lógica; sólo se agrega la columna nueva)
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.automatizacion_sp_pla_ventas_diarias_historico(p_anio integer, p_fecha_ini date DEFAULT NULL::date, p_fecha_fin date DEFAULT NULL::date)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
DECLARE
    v_fecha_ini     DATE;
    v_fecha_fin     DATE;
    v_ts_inicio     TIMESTAMP;
    v_filas         INTEGER;
    v_tabla_ventas  TEXT;
    v_tabla_logist  TEXT;
    v_sql           TEXT;
BEGIN
    v_ts_inicio := clock_timestamp();

    -- Determinar tabla de ventas y logistica segun el año
    IF p_anio = 2026 THEN
        v_tabla_ventas := 'public.datamart_ventas_actual';
        v_tabla_logist := 'public.datamart_logistica_movimientos_actual';
    ELSIF p_anio BETWEEN 2021 AND 2025 THEN
        v_tabla_ventas := 'public.datamart_ventas_' || p_anio::text;
        v_tabla_logist := 'public.datamart_logistica_movimientos';
    ELSE
        RAISE EXCEPTION 'Año % no soportado. Usar entre 2021 y 2026.', p_anio;
    END IF;

    -- Rango de fechas: si no se especifica, todo el año
    v_fecha_ini := COALESCE(p_fecha_ini, make_date(p_anio, 1, 1));
    v_fecha_fin := COALESCE(p_fecha_fin, make_date(p_anio, 12, 31));

    -- Borrar el rango a recargar
    DELETE FROM public.automatizacion_pla_ventas_diarias
    WHERE fecha_documento BETWEEN v_fecha_ini AND v_fecha_fin;

    v_sql := REPLACE(REPLACE(REPLACE(REPLACE(
        $TEMPLATE$
        INSERT INTO public.automatizacion_pla_ventas_diarias (
            empresa, codigo_hijo, descripcion_hijo, grupo_canal,
            fecha_documento, dia_semana, semana, dia_equivalente, mes,
            categoria, subcategoria, linea, sublinea,
            codigo_padre, descripcion_padre, coleccion,
            marca, proveedor, tipo_producto, origen, temporada,
            sucursal, tipo_doc, serie, documento, serie_documento,
            unidades, importe_subtotal, costo_venta_neta,
            mall, condicion, nro_tickets, pvp,
            idpersona, persona, motivo, idsucursal,
            grupo_origen_venta, vendedor,
            importe_descuento_con_igv
        )
        WITH temp_fec_obsoleto AS (
            SELECT
                v.fecha_documento,
                v.codigo_producto,
                MAX(pc3.fecha) AS fecha_obs
            FROM ##TABLA_VENTAS## v
            INNER JOIN ##TABLA_LOGIST## pc3
                ON pc3.codigo_producto = v.codigo_producto
            WHERE v.fecha_documento BETWEEN '##FECHA_INI##' AND '##FECHA_FIN##'
              AND pc3.IDMOVIMIENTO = 57
            GROUP BY v.fecha_documento, v.codigo_producto
        ),
        temp_costo AS (
            SELECT
                v.idtransaccion, v.secuencia, v.fecha_documento,
                v.codigo_producto, v.idempresa, v.idpersona,
                v.importe_subtotal, v.cantidad,
                b.iditem_obsolescencia, b.TIPO_COMPRA,
                v.motivo, v.FLAG_NOTACREDITO, obs.fecha_obs,
                COALESCE((
                    SELECT x1.porc_asegurado / 100.0
                    FROM public.dm_consignacion_parametro_persona x1
                    WHERE b.idpersona = x1.idpersona LIMIT 1
                ), 0) AS porc_asegurado,
                COALESCE((
                    SELECT pc.costo_unitario_mn
                    FROM public.dm_productos_costos pc
                    WHERE pc.idempresa = v.idempresa
                      AND pc.codigo_producto = b.codigo_producto
                    LIMIT 1
                ), 0) AS costo_unitario_mn
            FROM ##TABLA_VENTAS## v
            LEFT JOIN public.datamart_logistica_productos b
                ON upper(v.codigo_producto) = b.codigo_producto
            LEFT JOIN temp_fec_obsoleto obs
                ON v.fecha_documento = obs.fecha_documento
               AND v.codigo_producto  = obs.codigo_producto
            WHERE v.fecha_documento BETWEEN '##FECHA_INI##' AND '##FECHA_FIN##'
              AND b.idcategoria NOT IN (7, 10)
        ),
        temp_dscto AS (
            SELECT
                v.idtransaccion,
                v.secuencia,
                CASE
                    WHEN v.importe_descuento IS NULL THEN NULL
                    WHEN v.importe_descuento = 0     THEN 0
                    ELSE (CASE WHEN COALESCE(v.flag_notacredito, 'N') = 'S' THEN -1 ELSE 1 END)
                         * CASE
                             WHEN SUM(v.importe_subtotal) OVER w <> 0
                                 THEN v.importe_descuento * v.importe_subtotal / SUM(v.importe_subtotal) OVER w
                             WHEN SUM(v.cantidad) OVER w <> 0
                                 THEN v.importe_descuento * v.cantidad / SUM(v.cantidad) OVER w
                             ELSE NULL
                           END
                END AS desc_linea
            FROM ##TABLA_VENTAS## v
            LEFT JOIN public.datamart_logistica_productos b
                ON upper(v.codigo_producto) = b.codigo_producto
            WHERE v.fecha_documento BETWEEN '##FECHA_INI##' AND '##FECHA_FIN##'
              AND b.idcategoria NOT IN (7, 10)
            WINDOW w AS (PARTITION BY v.idtransaccion)
        ),
        temp2 AS (
            SELECT
                e.empresa,
                CASE WHEN v.canal = 'BOUTIQUE' THEN 'PUBLICO GENERAL'
                     ELSE v.canal END AS grupo_canal,
                v.fecha_documento,
                f.dia_semana, f.semana,
                to_char(v.fecha_documento, 'dd') AS dia_equivalente,
                f.mes_nombre AS mes,
                upper(v.codigo_producto) AS codigo_hijo,
                b.producto   AS descripcion_hijo,
                b.categoria, b.subcategoria, b.linea, b.sublinea,
                b.codigo_padre, b.descripcion_padre, b.coleccion,
                b.marca, b.proveedor, b.tipo_producto,
                b.hecho_en   AS origen,
                CASE WHEN b.linea = 'BOLSAS' THEN 'BOLSAS'
                     ELSE b.temporada END AS temporada,
                v.sucursal, v.tipo_doc,
                v.numero_serie, v.numero_documento,
                v.idpersona,  v.persona,
                v.numero_serie || '-' || v.numero_documento AS serie_documento,
                v.idsucursal,
                CASE WHEN v.motivo IN (
                         'DESCUENTO DE PRECIO', 'DESCUENTO POR PRONTO PAGO')
                     THEN 0 ELSE v.cantidad END AS unidades,
                v.importe_subtotal,
                (CASE
                    WHEN tc.iditem_obsolescencia = 'OBSOLETO'
                     AND tc.fecha_obs <= v.fecha_documento THEN 0
                    WHEN tc.TIPO_COMPRA = 'MUESTRA'        THEN 0
                    WHEN tc.motivo IN (
                         'REBATE TXD', 'DESCUENTO DE PRECIO') THEN 0
                    WHEN tc.porc_asegurado = 0
                     THEN tc.costo_unitario_mn
                    ELSE (COALESCE(v.importe_subtotal, 0)
                          / CASE v.cantidad WHEN 0 THEN 1
                                            ELSE v.cantidad END)
                         * tc.porc_asegurado
                 END) * v.cantidad AS costo_venta_neta,
                su.centro_comercial AS mall,
                v.motivo,
                CASE WHEN b.proveedor = 'YOBEL SCM COSTUME JEWELRY S.A.'
                       OR b.marca IN ('BOHOO', 'HERSCHEL', 'JOIN', 'SUPERGA')
                     THEN 'consignación' ELSE 'compra' END AS condicion,
                v.idtransaccion AS flag_ticket,
                v.grupo_origen_venta, v.vendedor,
                td.desc_linea AS importe_descuento_con_igv
            FROM ##TABLA_VENTAS## v
            LEFT JOIN public.datamart_logistica_productos b
                ON upper(v.codigo_producto) = b.codigo_producto
            LEFT JOIN temp_costo tc
                ON v.idtransaccion = tc.idtransaccion
               AND v.secuencia     = tc.secuencia
            LEFT JOIN temp_dscto td
                ON v.idtransaccion = td.idtransaccion
               AND v.secuencia     = td.secuencia
            LEFT JOIN public.dm_empresas e
                ON v.idempresa = e.idempresa
            LEFT JOIN public.datamart_calendario f
                ON v.fecha_documento = f.fecha
            LEFT JOIN public.dm_comercial_sucursales su
                ON v.idsucursal = su.idsucursal AND su.idempresa = 1
            WHERE v.fecha_documento BETWEEN '##FECHA_INI##' AND '##FECHA_FIN##'
              AND b.idcategoria NOT IN (7, 10)
        )
        SELECT
            t2.empresa, t2.codigo_hijo, t2.descripcion_hijo, t2.grupo_canal,
            t2.fecha_documento, t2.dia_semana, t2.semana, t2.dia_equivalente,
            t2.mes, t2.categoria, t2.subcategoria, t2.linea, t2.sublinea,
            t2.codigo_padre, t2.descripcion_padre, t2.coleccion, t2.marca,
            t2.proveedor, t2.tipo_producto, t2.origen, t2.temporada,
            t2.sucursal, t2.tipo_doc,
            t2.numero_serie     AS serie,
            t2.numero_documento AS documento,
            t2.serie_documento,
            SUM(t2.unidades)            AS unidades,
            SUM(t2.importe_subtotal)    AS importe_subtotal,
            SUM(t2.costo_venta_neta)    AS costo_venta_neta,
            t2.mall, t2.condicion,
            t2.flag_ticket              AS nro_tickets,
            pv.precio                   AS pvp,
            t2.idpersona, t2.persona, t2.motivo, t2.idsucursal,
            t2.grupo_origen_venta, t2.vendedor,
            SUM(t2.importe_descuento_con_igv) AS importe_descuento_con_igv
        FROM temp2 t2
        LEFT JOIN public.lista_precios_detalle_item pv
            ON t2.codigo_padre = pv.codigo_producto AND pv.idlista = 27
        LEFT JOIN public.sfx_costo_unitario d
            ON d.codigo = t2.codigo_hijo
        GROUP BY
            t2.empresa, t2.codigo_hijo, t2.descripcion_hijo, t2.grupo_canal,
            t2.fecha_documento, t2.dia_semana, t2.semana, t2.dia_equivalente,
            t2.mes, t2.categoria, t2.subcategoria, t2.linea, t2.sublinea,
            t2.codigo_padre, t2.descripcion_padre, t2.coleccion, t2.marca,
            t2.proveedor, t2.tipo_producto, t2.origen, t2.temporada,
            t2.sucursal, t2.tipo_doc, t2.numero_serie, t2.numero_documento,
            t2.serie_documento, t2.mall, t2.condicion, t2.flag_ticket,
            pv.precio, t2.idpersona, t2.persona, t2.motivo,
            t2.idsucursal, t2.grupo_origen_venta, t2.vendedor
        $TEMPLATE$,
        '##TABLA_VENTAS##', v_tabla_ventas),
        '##TABLA_LOGIST##', v_tabla_logist),
        '##FECHA_INI##',    v_fecha_ini::text),
        '##FECHA_FIN##',    v_fecha_fin::text
    );

    EXECUTE v_sql;
    GET DIAGNOSTICS v_filas = ROW_COUNT;

    INSERT INTO public.automatizacion_control_ejecucion (
        tipo_ejecucion, p_fecha_ini, p_fecha_fin,
        filas_ventas_act, duracion_segundos, estado
    ) VALUES (
        'historico_' || p_anio::text,
        v_fecha_ini, v_fecha_fin,
        v_filas,
        EXTRACT(EPOCH FROM (clock_timestamp() - v_ts_inicio)),
        'OK'
    );

EXCEPTION WHEN OTHERS THEN
    INSERT INTO public.automatizacion_control_ejecucion (
        tipo_ejecucion, p_fecha_ini, p_fecha_fin,
        duracion_segundos, estado, mensaje_error
    ) VALUES (
        'historico_error_' || p_anio::text,
        v_fecha_ini, v_fecha_fin,
        EXTRACT(EPOCH FROM (clock_timestamp() - v_ts_inicio)),
        'ERROR', SQLERRM
    );
    RAISE;
END;
$function$;
