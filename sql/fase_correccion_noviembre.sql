-- =====================================================================
-- CORRECCION DE NOVIEMBRE 2026 (8 dias)
-- Recarga solo los dias de noviembre donde automatizacion_pla_ventas_diarias
-- NO coincide con datamart_ventas_actual:
--   2026-11-04  tabla VACIA        datamart  230,354   (faltan ventas)
--   2026-11-05  tabla 370,983      datamart   92,746   (~4x inflada)
--   2026-11-21  tabla 622,873      datamart  156,658   (~4x inflada)
--   11-07 / 11-12 / 11-14 / 11-19 / 11-27: diferencias chicas (lineas tardias o cambiadas)
-- Efecto esperado: Noviembre baja unos S/ 511,929 (de 3,455,011 a ~2,943,082).
-- pla_reporte_ventas (original) coincide con el datamart en 11-05 y 11-21.
-- Por cada dia: SP diario (DELETE+INSERT del dia) y luego el SP del reporte.
-- Respalda todo antes de reemplazar. Rollback incluido (comentado).
-- Requiere fase_descuento_02 ya ejecutado (los dias recargados traen descuento).
-- Los otros 39 dias con diferencias (abril, junio, julio, sept, oct, dic) NO se tocan
-- aqui: ver sql/fase_recarga_dias_diferentes.sql si se decide corregirlos.
-- Ejecutar con autocommit; cada llamada es independiente.
-- =====================================================================

-- ---------------------------------------------------------------------
-- 0) Dias a recargar
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS public.automatizacion_tmp_nov_dias;
CREATE TABLE public.automatizacion_tmp_nov_dias AS
SELECT fecha FROM (VALUES
    ('2026-11-04'::date),
    ('2026-11-05'::date),
    ('2026-11-07'::date),
    ('2026-11-12'::date),
    ('2026-11-14'::date),
    ('2026-11-19'::date),
    ('2026-11-21'::date),
    ('2026-11-27'::date)
) v(fecha);

-- ---------------------------------------------------------------------
-- 1) Respaldos (para poder volver atras)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS public.automatizacion_respaldo_nov_pvd;
CREATE TABLE public.automatizacion_respaldo_nov_pvd AS
SELECT * FROM public.automatizacion_pla_ventas_diarias
WHERE fecha_documento IN (SELECT fecha FROM public.automatizacion_tmp_nov_dias);

-- El SP de reporte (p_forzar_todo = FALSE) reemplaza: ventas_act y poken_act de los dias,
-- y ventas_hst y poken_hst de esos mismos dias menos 1 anio.
DROP TABLE IF EXISTS public.automatizacion_respaldo_nov_rv;
CREATE TABLE public.automatizacion_respaldo_nov_rv AS
SELECT * FROM public.automatizacion_pla_reporte_ventas
WHERE (tipo_fila IN ('ventas_act','poken_act')
       AND fecha_documento IN (SELECT fecha FROM public.automatizacion_tmp_nov_dias))
   OR (tipo_fila IN ('ventas_hst','poken_hst')
       AND fecha_documento IN (SELECT (fecha - INTERVAL '1 year')::date FROM public.automatizacion_tmp_nov_dias));

-- Totales por dia ANTES (de toda la tabla, para probar que el resto no cambia)
DROP TABLE IF EXISTS public.automatizacion_tmp_nov_antes;
CREATE TABLE public.automatizacion_tmp_nov_antes AS
SELECT 'pvd'::text AS origen, fecha_documento, COUNT(*) AS filas,
       SUM(importe_subtotal) AS importe, SUM(unidades) AS unidades
FROM public.automatizacion_pla_ventas_diarias GROUP BY fecha_documento
UNION ALL
SELECT 'rv_ventas_act', fecha_documento, COUNT(*), SUM(importe_subtotal), SUM(unidades)
FROM public.automatizacion_pla_reporte_ventas WHERE tipo_fila = 'ventas_act' GROUP BY fecha_documento;

SELECT (SELECT COUNT(*) FROM public.automatizacion_respaldo_nov_pvd) AS filas_respaldo_pvd,
       (SELECT COUNT(*) FROM public.automatizacion_respaldo_nov_rv)  AS filas_respaldo_reporte;

-- ---------------------------------------------------------------------
-- 2) Recarga (16 llamadas: SP diario + reporte por cada dia). Anotar cualquier ERROR.
--    Cada SP toma el candado del ETL (613200): no choca con la corrida de 30 min.
-- ---------------------------------------------------------------------
SELECT automatizacion_sp_pla_ventas_diarias('2026-11-04','2026-11-04');
SELECT automatizacion_sp_reporte_ventas('2026-11-04','2026-11-04', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-11-05','2026-11-05');
SELECT automatizacion_sp_reporte_ventas('2026-11-05','2026-11-05', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-11-07','2026-11-07');
SELECT automatizacion_sp_reporte_ventas('2026-11-07','2026-11-07', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-11-12','2026-11-12');
SELECT automatizacion_sp_reporte_ventas('2026-11-12','2026-11-12', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-11-14','2026-11-14');
SELECT automatizacion_sp_reporte_ventas('2026-11-14','2026-11-14', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-11-19','2026-11-19');
SELECT automatizacion_sp_reporte_ventas('2026-11-19','2026-11-19', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-11-21','2026-11-21');
SELECT automatizacion_sp_reporte_ventas('2026-11-21','2026-11-21', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-11-27','2026-11-27');
SELECT automatizacion_sp_reporte_ventas('2026-11-27','2026-11-27', FALSE);

-- Despues, FUERA de transaccion:
-- VACUUM (ANALYZE) public.automatizacion_pla_ventas_diarias;
-- VACUUM (ANALYZE) public.automatizacion_pla_reporte_ventas;

-- ---------------------------------------------------------------------
-- 3) VERIFICACION A: noviembre ya coincide con el datamart. Esperado: 0 filas
--    (tolerancia 0.01; hoy/ayer pueden diferir si llegaron lineas nuevas).
-- ---------------------------------------------------------------------
WITH d AS (SELECT v.fecha_documento f, SUM(v.importe_subtotal) imp
           FROM public.datamart_ventas_actual v
           JOIN public.datamart_logistica_productos b ON upper(v.codigo_producto) = b.codigo_producto
           WHERE b.idcategoria NOT IN (7, 10) AND v.fecha_documento BETWEEN '2026-11-01' AND '2026-11-30' GROUP BY 1),
     t AS (SELECT fecha_documento f, SUM(importe_subtotal) imp
           FROM public.automatizacion_pla_ventas_diarias WHERE fecha_documento BETWEEN '2026-11-01' AND '2026-11-30' GROUP BY 1)
SELECT COALESCE(d.f, t.f) AS fecha, ROUND(t.imp::numeric, 2) AS tabla, ROUND(d.imp::numeric, 2) AS datamart
FROM d FULL JOIN t ON d.f = t.f
WHERE ABS(COALESCE(d.imp, 0) - COALESCE(t.imp, 0)) > 0.01
ORDER BY 1;

-- VERIFICACION B: los dias que NO estaban en la lista no cambiaron. Esperado: 0 filas.
-- (se excluyen los ultimos 8 dias: el ETL los reprocesa por su cuenta)
SELECT a.origen, a.fecha_documento, a.filas AS filas_antes, n.filas AS filas_ahora,
       ROUND(a.importe::numeric, 2) AS importe_antes, ROUND(n.importe::numeric, 2) AS importe_ahora
FROM public.automatizacion_tmp_nov_antes a
JOIN (SELECT 'pvd'::text AS origen, fecha_documento, COUNT(*) AS filas, SUM(importe_subtotal) AS importe
      FROM public.automatizacion_pla_ventas_diarias GROUP BY fecha_documento
      UNION ALL
      SELECT 'rv_ventas_act', fecha_documento, COUNT(*), SUM(importe_subtotal)
      FROM public.automatizacion_pla_reporte_ventas WHERE tipo_fila = 'ventas_act' GROUP BY fecha_documento) n
  USING (origen, fecha_documento)
WHERE a.fecha_documento < current_date - 8
  AND a.fecha_documento NOT IN (SELECT fecha FROM public.automatizacion_tmp_nov_dias)
  AND (a.filas <> n.filas OR ABS(a.importe - n.importe) > 0.01);

-- VERIFICACION C: el reporte (dashboards) ya coincide con el reporte original.
SELECT n.fecha_documento, ROUND(n.imp::numeric, 2) AS reporte_nuevo, ROUND(o.imp::numeric, 2) AS reporte_original
FROM (SELECT fecha_documento, SUM(importe_subtotal) imp FROM public.automatizacion_pla_reporte_ventas
      WHERE tipo_fila = 'ventas_act' AND fecha_documento IN ('2026-11-04','2026-11-05','2026-11-21') GROUP BY 1) n
LEFT JOIN (SELECT fecha_documento, SUM(importe_subtotal) imp FROM public.pla_reporte_ventas
           WHERE fecha_documento IN ('2026-11-04','2026-11-05','2026-11-21') GROUP BY 1) o USING (fecha_documento)
ORDER BY 1;

-- VERIFICACION D: descuento en los dias recargados.
SELECT COUNT(*) AS filas, COUNT(importe_descuento_con_igv) AS con_descuento
FROM public.automatizacion_pla_ventas_diarias
WHERE fecha_documento IN (SELECT fecha FROM public.automatizacion_tmp_nov_dias);

-- ---------------------------------------------------------------------
-- 4) ROLLBACK (solo si algo salio mal; ejecutar completo)
-- ---------------------------------------------------------------------
-- DELETE FROM public.automatizacion_pla_ventas_diarias
--  WHERE fecha_documento IN (SELECT fecha FROM public.automatizacion_tmp_nov_dias);
-- INSERT INTO public.automatizacion_pla_ventas_diarias SELECT * FROM public.automatizacion_respaldo_nov_pvd;
-- DELETE FROM public.automatizacion_pla_reporte_ventas
--  WHERE (tipo_fila IN ('ventas_act','poken_act') AND fecha_documento IN (SELECT fecha FROM public.automatizacion_tmp_nov_dias))
--     OR (tipo_fila IN ('ventas_hst','poken_hst') AND fecha_documento IN (SELECT (fecha - INTERVAL '1 year')::date FROM public.automatizacion_tmp_nov_dias));
-- INSERT INTO public.automatizacion_pla_reporte_ventas SELECT * FROM public.automatizacion_respaldo_nov_rv;

-- ---------------------------------------------------------------------
-- 5) LIMPIEZA (cuando A, B, C y D esten conformes y hayan pasado unos dias)
-- ---------------------------------------------------------------------
-- DROP TABLE public.automatizacion_tmp_nov_dias;
-- DROP TABLE public.automatizacion_tmp_nov_antes;
-- DROP TABLE public.automatizacion_respaldo_nov_pvd;
-- DROP TABLE public.automatizacion_respaldo_nov_rv;
