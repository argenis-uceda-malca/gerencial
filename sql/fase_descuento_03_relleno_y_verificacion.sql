-- =====================================================================
-- DESCUENTO (promociones) EN automatizacion_pla_ventas_diarias
-- PASO 3 de 3: relleno de filas YA existentes + verificación
-- ---------------------------------------------------------------------
-- Principio: SOLO se llena la columna importe_descuento_con_igv de filas que
-- ya existen. No se borra ni se reinserta nada; no se recalcula ninguna otra
-- columna (ventas, unidades, costo quedan exactamente como están).
--
-- Cómo se cruza cada fila de la tabla con el datamart:
--   (fecha_documento, nro_tickets = idtransaccion, codigo_hijo, motivo)
-- Verificado: esa clave es ÚNICA en la tabla (792,048 filas = 792,048 claves en 2026),
-- por eso el descuento no se duplica.
--
-- IMPORTANTE (fin de año): datamart_ventas_actual se reinicia en enero (2027).
-- Hacer el relleno de 2026 ANTES de ese cambio. Después habría que leer de
-- datamart_ventas_2026 (parámetro p_tabla).
-- =====================================================================

-- ---------------------------------------------------------------------
-- 0) Pre-chequeo (solo lectura). Debe dar 0 y 0.
-- ---------------------------------------------------------------------
SELECT COUNT(*) AS claves_duplicadas_en_tabla
FROM (SELECT fecha_documento, nro_tickets, codigo_hijo, motivo
      FROM public.automatizacion_pla_ventas_diarias
      WHERE fecha_documento >= '2026-01-01'
      GROUP BY 1,2,3,4 HAVING COUNT(*) > 1) x;

SELECT COUNT(*) AS pares_ticket_secuencia_repetidos_en_datamart
FROM (SELECT idtransaccion, secuencia FROM public.datamart_ventas_actual
      GROUP BY 1,2 HAVING COUNT(*) > 1) x;

-- ---------------------------------------------------------------------
-- 1) Función de relleno (temporal; se borra al final)
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.automatizacion_tmp_relleno_descuento(
    p_ini date, p_fin date, p_tabla text DEFAULT 'public.datamart_ventas_actual')
RETURNS integer
LANGUAGE plpgsql
AS $f$
DECLARE
    v_n integer;
BEGIN
    -- Mismo candado que usan los SPs del ETL: no se pisa con una corrida en curso.
    PERFORM pg_advisory_xact_lock(613200);

    EXECUTE format($q$
        UPDATE public.automatizacion_pla_ventas_diarias t
        SET importe_descuento_con_igv = s.d
        FROM (
            SELECT x.f, x.idtransaccion, x.codigo_hijo, x.motivo, SUM(x.desc_linea) AS d
            FROM (
                SELECT
                    v.fecha_documento AS f,
                    v.idtransaccion,
                    upper(v.codigo_producto) AS codigo_hijo,
                    v.motivo,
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
                FROM %s v
                LEFT JOIN public.datamart_logistica_productos b
                    ON upper(v.codigo_producto) = b.codigo_producto
                WHERE v.fecha_documento BETWEEN %L AND %L
                  AND b.idcategoria NOT IN (7, 10)
                WINDOW w AS (PARTITION BY v.idtransaccion)
            ) x
            GROUP BY x.f, x.idtransaccion, x.codigo_hijo, x.motivo
        ) s
        WHERE t.fecha_documento = s.f
          AND t.nro_tickets     = s.idtransaccion
          AND t.codigo_hijo     = s.codigo_hijo
          AND t.motivo IS NOT DISTINCT FROM s.motivo
          AND t.fecha_documento BETWEEN %L AND %L
          AND t.importe_descuento_con_igv IS DISTINCT FROM s.d
    $q$, p_tabla, p_ini, p_fin, p_ini, p_fin);

    GET DIAGNOSTICS v_n = ROW_COUNT;
    RETURN v_n;
END;
$f$;

-- ---------------------------------------------------------------------
-- 2) Relleno 2026, UN MES A LA VEZ (ejecutar cada línea por separado y
--    anotar las filas actualizadas). Es idempotente: repetirlo no daña.
-- ---------------------------------------------------------------------
SELECT public.automatizacion_tmp_relleno_descuento('2026-01-01', '2026-01-31');
SELECT public.automatizacion_tmp_relleno_descuento('2026-02-01', '2026-02-28');
SELECT public.automatizacion_tmp_relleno_descuento('2026-03-01', '2026-03-31');
SELECT public.automatizacion_tmp_relleno_descuento('2026-04-01', '2026-04-30');
SELECT public.automatizacion_tmp_relleno_descuento('2026-05-01', '2026-05-31');
SELECT public.automatizacion_tmp_relleno_descuento('2026-06-01', '2026-06-30');
SELECT public.automatizacion_tmp_relleno_descuento('2026-07-01', '2026-07-31');
SELECT public.automatizacion_tmp_relleno_descuento('2026-08-01', '2026-08-31');
SELECT public.automatizacion_tmp_relleno_descuento('2026-09-01', '2026-09-30');
SELECT public.automatizacion_tmp_relleno_descuento('2026-10-01', '2026-10-31');
SELECT public.automatizacion_tmp_relleno_descuento('2026-11-01', '2026-11-30');
SELECT public.automatizacion_tmp_relleno_descuento('2026-12-01', current_date);

-- 2025 (opcional, solo si quieren comparar descuentos año contra año):
-- SELECT public.automatizacion_tmp_relleno_descuento('2025-01-01', '2025-12-31', 'public.datamart_ventas_2025');

-- Después de los UPDATE, FUERA de una transacción:
-- VACUUM (ANALYZE) public.automatizacion_pla_ventas_diarias;

-- ---------------------------------------------------------------------
-- 3) VERIFICACIÓN A: NO se alteró ningún dato existente.
--    Compara contra la foto del PASO 1. Resultado esperado: 0 filas.
--    (Se excluyen los últimos 8 días: el ETL los reprocesa legítimamente.)
-- ---------------------------------------------------------------------
WITH ahora AS (
    SELECT
        fecha_documento,
        COUNT(*) AS filas,
        SUM(unidades) AS unidades,
        SUM(importe_subtotal) AS importe_subtotal,
        SUM(costo_venta_neta) AS costo_venta_neta,
        md5(string_agg(h, '' ORDER BY h)) AS hash_dia
    FROM (
        SELECT fecha_documento, unidades, importe_subtotal, costo_venta_neta,
            md5(concat_ws('|',
                empresa, codigo_hijo, descripcion_hijo, grupo_canal, fecha_documento,
                dia_semana, semana, dia_equivalente, mes, categoria, subcategoria,
                linea, sublinea, codigo_padre, descripcion_padre, coleccion, marca,
                proveedor, tipo_producto, origen, temporada, sucursal, tipo_doc,
                serie, documento, serie_documento, unidades, importe_subtotal,
                costo_venta_neta, mall, condicion, nro_tickets, pvp, idpersona,
                persona, motivo, idsucursal, grupo_origen_venta, vendedor, fecha_carga
            )) AS h
        FROM public.automatizacion_pla_ventas_diarias
    ) x
    GROUP BY fecha_documento
)
SELECT COALESCE(a.fecha_documento, b.fecha_documento) AS fecha,
       b.filas AS filas_antes, a.filas AS filas_ahora,
       b.importe_subtotal AS importe_antes, a.importe_subtotal AS importe_ahora
FROM ahora a
FULL JOIN public.automatizacion_tmp_checksum_descuento b USING (fecha_documento)
WHERE COALESCE(a.fecha_documento, b.fecha_documento) < current_date - 8
  AND (a.hash_dia IS DISTINCT FROM b.hash_dia
       OR a.filas IS DISTINCT FROM b.filas
       OR a.importe_subtotal IS DISTINCT FROM b.importe_subtotal);

-- ---------------------------------------------------------------------
-- 4) VERIFICACIÓN B: el descuento cargado cuadra con el datamart.
--    dif = (datamart) - (tabla). Se espera dif ≈ 0 salvo los meses donde el
--    datamart tiene líneas que la tabla NUNCA cargó (ver nota abajo).
-- ---------------------------------------------------------------------
SELECT m.mes, m.dscto_tabla, d.dscto_datamart,
       ROUND(d.dscto_datamart - m.dscto_tabla, 2) AS dif
FROM (SELECT to_char(fecha_documento,'YYYY-MM') mes,
             ROUND(SUM(importe_descuento_con_igv)::numeric, 2) dscto_tabla
      FROM public.automatizacion_pla_ventas_diarias
      WHERE fecha_documento >= '2026-01-01' GROUP BY 1) m
JOIN (SELECT mes, ROUND(SUM(d_ticket * signo)::numeric, 2) dscto_datamart
      FROM (SELECT to_char(MIN(fecha_documento),'YYYY-MM') mes, idtransaccion,
                   MAX(importe_descuento) d_ticket,
                   CASE WHEN MAX(flag_notacredito) = 'S' THEN -1 ELSE 1 END signo
            FROM public.datamart_ventas_actual GROUP BY idtransaccion) q
      GROUP BY mes) d USING (mes)
ORDER BY 1;

-- Filas existentes que quedaron sin dato (esperado: solo claves que ya no
-- están en el datamart, o días futuros/hoy).
SELECT to_char(fecha_documento,'YYYY-MM') mes, COUNT(*) filas_sin_descuento
FROM public.automatizacion_pla_ventas_diarias
WHERE fecha_documento >= '2026-01-01' AND importe_descuento_con_igv IS NULL
GROUP BY 1 ORDER BY 1;

-- ---------------------------------------------------------------------
-- 5) Limpieza (solo cuando A y B estén conformes)
-- ---------------------------------------------------------------------
-- DROP FUNCTION public.automatizacion_tmp_relleno_descuento(date, date, text);
-- DROP TABLE public.automatizacion_tmp_checksum_descuento;
