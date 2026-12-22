-- =====================================================================
-- RECARGA DE LOS DIAS DONDE automatizacion_pla_ventas_diarias NO COINCIDE
-- CON datamart_ventas_actual  (47 dias de 2026)
-- ---------------------------------------------------------------------
-- POR QUE: se comparo dia por dia la tabla contra el datamart (mismo filtro del SP:
-- categorias 7 y 10 fuera). 47 dias difieren. Los 3 graves:
--   2026-11-04  tabla VACIA        datamart  230,354   (faltan ventas)
--   2026-11-05  tabla 370,983      datamart   92,746   (tabla ~4x inflada)
--   2026-11-21  tabla 622,873      datamart  156,658   (tabla ~4x inflada)
-- En 11-05 y 11-21 el mismo ticket tiene el MISMO numero de lineas pero importe y
-- unidades x4 => la carga de esos dias (fecha_carga 2026-11-09 y 2026-11-25) multiplico
-- las lineas (JOIN duplicado en ese momento; hoy los JOIN ya no duplican).
-- pla_reporte_ventas (original) coincide con el datamart: 11-05 = 90,391 ; 11-21 = 156,594.
-- Los otros 44 dias difieren en montos chicos (lineas que llegaron tarde o cambiaron).
-- automatizacion_pla_reporte_ventas (la que consumen los dashboards) hereda el error.
--
-- QUE HACE: por cada dia, el SP diario (DELETE+INSERT del dia) y luego el reporte.
-- Solo se tocan esos 47 dias. Se respalda todo lo que se va a reemplazar.
-- IMPORTANTE: esto SI cambia cifras ya cargadas (corrige Noviembre: -S/ 511,929).
-- Requiere haber ejecutado fase_descuento_02 (SP con descuento) para que los dias
-- recargados tambien traigan importe_descuento_con_igv.
-- Ejecutar con autocommit; cada llamada es independiente.
-- =====================================================================

-- ---------------------------------------------------------------------
-- 0) Dias a recargar
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS public.automatizacion_tmp_recarga_dias;
CREATE TABLE public.automatizacion_tmp_recarga_dias AS
SELECT fecha FROM (VALUES
    ('2026-04-29'::date),
    ('2026-06-04'::date),
    ('2026-06-15'::date),
    ('2026-06-18'::date),
    ('2026-06-19'::date),
    ('2026-06-21'::date),
    ('2026-06-22'::date),
    ('2026-06-25'::date),
    ('2026-06-26'::date),
    ('2026-06-27'::date),
    ('2026-06-28'::date),
    ('2026-06-29'::date),
    ('2026-06-30'::date),
    ('2026-07-01'::date),
    ('2026-07-02'::date),
    ('2026-07-03'::date),
    ('2026-07-04'::date),
    ('2026-07-05'::date),
    ('2026-07-10'::date),
    ('2026-07-14'::date),
    ('2026-07-16'::date),
    ('2026-07-20'::date),
    ('2026-07-21'::date),
    ('2026-07-25'::date),
    ('2026-07-30'::date),
    ('2026-09-07'::date),
    ('2026-09-14'::date),
    ('2026-09-17'::date),
    ('2026-09-19'::date),
    ('2026-10-16'::date),
    ('2026-10-21'::date),
    ('2026-10-22'::date),
    ('2026-10-23'::date),
    ('2026-10-29'::date),
    ('2026-10-31'::date),
    ('2026-11-04'::date),
    ('2026-11-05'::date),
    ('2026-11-07'::date),
    ('2026-11-12'::date),
    ('2026-11-14'::date),
    ('2026-11-19'::date),
    ('2026-11-21'::date),
    ('2026-11-27'::date),
    ('2026-12-01'::date),
    ('2026-12-03'::date),
    ('2026-12-05'::date),
    ('2026-12-13'::date)
) v(fecha);

-- ---------------------------------------------------------------------
-- 1) Respaldos (para poder volver atras)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS public.automatizacion_respaldo_recarga_pvd;
CREATE TABLE public.automatizacion_respaldo_recarga_pvd AS
SELECT * FROM public.automatizacion_pla_ventas_diarias
WHERE fecha_documento IN (SELECT fecha FROM public.automatizacion_tmp_recarga_dias);

-- El SP de reporte (p_forzar_todo = FALSE) reemplaza: ventas_act y poken_act de los dias,
-- y ventas_hst y poken_hst de esos mismos dias menos 1 anio.
DROP TABLE IF EXISTS public.automatizacion_respaldo_recarga_rv;
CREATE TABLE public.automatizacion_respaldo_recarga_rv AS
SELECT * FROM public.automatizacion_pla_reporte_ventas
WHERE (tipo_fila IN ('ventas_act','poken_act')
       AND fecha_documento IN (SELECT fecha FROM public.automatizacion_tmp_recarga_dias))
   OR (tipo_fila IN ('ventas_hst','poken_hst')
       AND fecha_documento IN (SELECT (fecha - INTERVAL '1 year')::date FROM public.automatizacion_tmp_recarga_dias));

-- Totales por dia ANTES (de toda la tabla, para probar que el resto no cambia)
DROP TABLE IF EXISTS public.automatizacion_tmp_recarga_antes;
CREATE TABLE public.automatizacion_tmp_recarga_antes AS
SELECT 'pvd'::text AS origen, fecha_documento, COUNT(*) AS filas,
       SUM(importe_subtotal) AS importe, SUM(unidades) AS unidades
FROM public.automatizacion_pla_ventas_diarias GROUP BY fecha_documento
UNION ALL
SELECT 'rv_ventas_act', fecha_documento, COUNT(*), SUM(importe_subtotal), SUM(unidades)
FROM public.automatizacion_pla_reporte_ventas WHERE tipo_fila = 'ventas_act' GROUP BY fecha_documento;

SELECT (SELECT COUNT(*) FROM public.automatizacion_respaldo_recarga_pvd) AS filas_respaldo_pvd,
       (SELECT COUNT(*) FROM public.automatizacion_respaldo_recarga_rv)  AS filas_respaldo_reporte;

-- ---------------------------------------------------------------------
-- 2) Recarga (94 llamadas: SP diario + reporte por cada dia). Anotar cualquier ERROR.
--    Cada SP toma el candado del ETL (613200): no choca con la corrida de 30 min.
-- ---------------------------------------------------------------------
SELECT automatizacion_sp_pla_ventas_diarias('2026-04-29','2026-04-29');
SELECT automatizacion_sp_reporte_ventas('2026-04-29','2026-04-29', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-06-04','2026-06-04');
SELECT automatizacion_sp_reporte_ventas('2026-06-04','2026-06-04', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-06-15','2026-06-15');
SELECT automatizacion_sp_reporte_ventas('2026-06-15','2026-06-15', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-06-18','2026-06-18');
SELECT automatizacion_sp_reporte_ventas('2026-06-18','2026-06-18', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-06-19','2026-06-19');
SELECT automatizacion_sp_reporte_ventas('2026-06-19','2026-06-19', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-06-21','2026-06-21');
SELECT automatizacion_sp_reporte_ventas('2026-06-21','2026-06-21', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-06-22','2026-06-22');
SELECT automatizacion_sp_reporte_ventas('2026-06-22','2026-06-22', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-06-25','2026-06-25');
SELECT automatizacion_sp_reporte_ventas('2026-06-25','2026-06-25', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-06-26','2026-06-26');
SELECT automatizacion_sp_reporte_ventas('2026-06-26','2026-06-26', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-06-27','2026-06-27');
SELECT automatizacion_sp_reporte_ventas('2026-06-27','2026-06-27', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-06-28','2026-06-28');
SELECT automatizacion_sp_reporte_ventas('2026-06-28','2026-06-28', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-06-29','2026-06-29');
SELECT automatizacion_sp_reporte_ventas('2026-06-29','2026-06-29', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-06-30','2026-06-30');
SELECT automatizacion_sp_reporte_ventas('2026-06-30','2026-06-30', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-07-01','2026-07-01');
SELECT automatizacion_sp_reporte_ventas('2026-07-01','2026-07-01', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-07-02','2026-07-02');
SELECT automatizacion_sp_reporte_ventas('2026-07-02','2026-07-02', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-07-03','2026-07-03');
SELECT automatizacion_sp_reporte_ventas('2026-07-03','2026-07-03', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-07-04','2026-07-04');
SELECT automatizacion_sp_reporte_ventas('2026-07-04','2026-07-04', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-07-05','2026-07-05');
SELECT automatizacion_sp_reporte_ventas('2026-07-05','2026-07-05', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-07-10','2026-07-10');
SELECT automatizacion_sp_reporte_ventas('2026-07-10','2026-07-10', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-07-14','2026-07-14');
SELECT automatizacion_sp_reporte_ventas('2026-07-14','2026-07-14', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-07-16','2026-07-16');
SELECT automatizacion_sp_reporte_ventas('2026-07-16','2026-07-16', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-07-20','2026-07-20');
SELECT automatizacion_sp_reporte_ventas('2026-07-20','2026-07-20', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-07-21','2026-07-21');
SELECT automatizacion_sp_reporte_ventas('2026-07-21','2026-07-21', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-07-25','2026-07-25');
SELECT automatizacion_sp_reporte_ventas('2026-07-25','2026-07-25', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-07-30','2026-07-30');
SELECT automatizacion_sp_reporte_ventas('2026-07-30','2026-07-30', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-09-07','2026-09-07');
SELECT automatizacion_sp_reporte_ventas('2026-09-07','2026-09-07', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-09-14','2026-09-14');
SELECT automatizacion_sp_reporte_ventas('2026-09-14','2026-09-14', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-09-17','2026-09-17');
SELECT automatizacion_sp_reporte_ventas('2026-09-17','2026-09-17', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-09-19','2026-09-19');
SELECT automatizacion_sp_reporte_ventas('2026-09-19','2026-09-19', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-10-16','2026-10-16');
SELECT automatizacion_sp_reporte_ventas('2026-10-16','2026-10-16', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-10-21','2026-10-21');
SELECT automatizacion_sp_reporte_ventas('2026-10-21','2026-10-21', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-10-22','2026-10-22');
SELECT automatizacion_sp_reporte_ventas('2026-10-22','2026-10-22', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-10-23','2026-10-23');
SELECT automatizacion_sp_reporte_ventas('2026-10-23','2026-10-23', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-10-29','2026-10-29');
SELECT automatizacion_sp_reporte_ventas('2026-10-29','2026-10-29', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-10-31','2026-10-31');
SELECT automatizacion_sp_reporte_ventas('2026-10-31','2026-10-31', FALSE);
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
SELECT automatizacion_sp_pla_ventas_diarias('2026-12-01','2026-12-01');
SELECT automatizacion_sp_reporte_ventas('2026-12-01','2026-12-01', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-12-03','2026-12-03');
SELECT automatizacion_sp_reporte_ventas('2026-12-03','2026-12-03', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-12-05','2026-12-05');
SELECT automatizacion_sp_reporte_ventas('2026-12-05','2026-12-05', FALSE);
SELECT automatizacion_sp_pla_ventas_diarias('2026-12-13','2026-12-13');
SELECT automatizacion_sp_reporte_ventas('2026-12-13','2026-12-13', FALSE);

-- Despues, FUERA de transaccion:
-- VACUUM (ANALYZE) public.automatizacion_pla_ventas_diarias;
-- VACUUM (ANALYZE) public.automatizacion_pla_reporte_ventas;

-- ---------------------------------------------------------------------
-- 3) VERIFICACION A: la tabla ya coincide con el datamart. Esperado: 0 filas
--    (tolerancia 0.01; hoy/ayer pueden diferir si llegaron lineas nuevas).
-- ---------------------------------------------------------------------
WITH d AS (SELECT v.fecha_documento f, SUM(v.importe_subtotal) imp
           FROM public.datamart_ventas_actual v
           JOIN public.datamart_logistica_productos b ON upper(v.codigo_producto) = b.codigo_producto
           WHERE b.idcategoria NOT IN (7, 10) GROUP BY 1),
     t AS (SELECT fecha_documento f, SUM(importe_subtotal) imp
           FROM public.automatizacion_pla_ventas_diarias WHERE fecha_documento >= '2026-01-01' GROUP BY 1)
SELECT COALESCE(d.f, t.f) AS fecha, ROUND(t.imp::numeric, 2) AS tabla, ROUND(d.imp::numeric, 2) AS datamart
FROM d FULL JOIN t ON d.f = t.f
WHERE ABS(COALESCE(d.imp, 0) - COALESCE(t.imp, 0)) > 0.01
ORDER BY 1;

-- VERIFICACION B: los dias que NO estaban en la lista no cambiaron. Esperado: 0 filas.
-- (se excluyen los ultimos 8 dias: el ETL los reprocesa por su cuenta)
SELECT a.origen, a.fecha_documento, a.filas AS filas_antes, n.filas AS filas_ahora,
       ROUND(a.importe::numeric, 2) AS importe_antes, ROUND(n.importe::numeric, 2) AS importe_ahora
FROM public.automatizacion_tmp_recarga_antes a
JOIN (SELECT 'pvd'::text AS origen, fecha_documento, COUNT(*) AS filas, SUM(importe_subtotal) AS importe
      FROM public.automatizacion_pla_ventas_diarias GROUP BY fecha_documento
      UNION ALL
      SELECT 'rv_ventas_act', fecha_documento, COUNT(*), SUM(importe_subtotal)
      FROM public.automatizacion_pla_reporte_ventas WHERE tipo_fila = 'ventas_act' GROUP BY fecha_documento) n
  USING (origen, fecha_documento)
WHERE a.fecha_documento < current_date - 8
  AND a.fecha_documento NOT IN (SELECT fecha FROM public.automatizacion_tmp_recarga_dias)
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
WHERE fecha_documento IN (SELECT fecha FROM public.automatizacion_tmp_recarga_dias);

-- ---------------------------------------------------------------------
-- 4) ROLLBACK (solo si algo salio mal; ejecutar completo)
-- ---------------------------------------------------------------------
-- DELETE FROM public.automatizacion_pla_ventas_diarias
--  WHERE fecha_documento IN (SELECT fecha FROM public.automatizacion_tmp_recarga_dias);
-- INSERT INTO public.automatizacion_pla_ventas_diarias SELECT * FROM public.automatizacion_respaldo_recarga_pvd;
-- DELETE FROM public.automatizacion_pla_reporte_ventas
--  WHERE (tipo_fila IN ('ventas_act','poken_act') AND fecha_documento IN (SELECT fecha FROM public.automatizacion_tmp_recarga_dias))
--     OR (tipo_fila IN ('ventas_hst','poken_hst') AND fecha_documento IN (SELECT (fecha - INTERVAL '1 year')::date FROM public.automatizacion_tmp_recarga_dias));
-- INSERT INTO public.automatizacion_pla_reporte_ventas SELECT * FROM public.automatizacion_respaldo_recarga_rv;

-- ---------------------------------------------------------------------
-- 5) LIMPIEZA (cuando A, B, C y D esten conformes y hayan pasado unos dias)
-- ---------------------------------------------------------------------
-- DROP TABLE public.automatizacion_tmp_recarga_dias;
-- DROP TABLE public.automatizacion_tmp_recarga_antes;
-- DROP TABLE public.automatizacion_respaldo_recarga_pvd;
-- DROP TABLE public.automatizacion_respaldo_recarga_rv;
