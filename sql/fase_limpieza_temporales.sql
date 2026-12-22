-- =====================================================================
-- LIMPIEZA de objetos temporales creados en la fase DESCUENTO + CORRECCION NOVIEMBRE
-- ---------------------------------------------------------------------
-- Se borran SOLO objetos con prefijo automatizacion_tmp_* / automatizacion_respaldo_nov_* /
-- automatizacion_respaldo_recarga_*
-- y la funcion temporal de relleno. No se toca ninguna tabla de datos del ETL.
-- NO se tocan los respaldos de mes_coleccion_1 (mes_coleccion_1_respaldo_2026*): son de
-- fases anteriores; borrarlos es decision aparte.
--
-- Estado verificado antes de escribir esto (solo lectura):
--   automatizacion_tmp_checksum_descuento   136 kB   foto del PASO 1 (ya usada: 0 diferencias)
--   automatizacion_tmp_nov_dias             8 kB     lista de dias de noviembre
--   automatizacion_tmp_nov_antes            112 kB   totales por dia antes de la correccion
--   automatizacion_respaldo_nov_pvd         7 MB     respaldo de ventas_diarias (13,051 filas)
--   automatizacion_respaldo_nov_rv          15 MB    respaldo del reporte (23,027 filas)
--   funcion automatizacion_tmp_relleno_descuento(date,date,text)
-- Recarga de 47 dias (fase_recarga_dias_diferentes.sql, verificada A/B/C/D en 0 diferencias):
--   automatizacion_tmp_recarga_dias         lista de los 47 dias
--   automatizacion_tmp_recarga_antes        totales por dia antes de la recarga
--   automatizacion_respaldo_recarga_pvd     respaldo de ventas_diarias (99,981 filas)
--   automatizacion_respaldo_recarga_rv      respaldo del reporte (148,706 filas)
-- =====================================================================

-- ---------------------------------------------------------------------
-- A) Temporales sin riesgo (ya cumplieron: verificaciones A/B/C/D en 0 diferencias)
-- ---------------------------------------------------------------------
DROP FUNCTION IF EXISTS public.automatizacion_tmp_relleno_descuento(date, date, text);
DROP TABLE IF EXISTS public.automatizacion_tmp_checksum_descuento;
DROP TABLE IF EXISTS public.automatizacion_tmp_nov_antes;
DROP TABLE IF EXISTS public.automatizacion_tmp_nov_dias;
DROP TABLE IF EXISTS public.automatizacion_tmp_recarga_antes;
DROP TABLE IF EXISTS public.automatizacion_tmp_recarga_dias;

-- ---------------------------------------------------------------------
-- B) Respaldos de la correccion de noviembre y de la recarga de 47 dias.
--    ATENCION: al borrarlos se pierde el ROLLBACK de esas correcciones (irreversible).
--    Ya cuadran con datamart y con el reporte original al centavo.
--    Si prefieres esperar unos dias con los de la recarga, comenta sus 2 lineas.
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS public.automatizacion_respaldo_nov_pvd;
DROP TABLE IF EXISTS public.automatizacion_respaldo_nov_rv;
DROP TABLE IF EXISTS public.automatizacion_respaldo_recarga_pvd;
DROP TABLE IF EXISTS public.automatizacion_respaldo_recarga_rv;

-- ---------------------------------------------------------------------
-- C) Verificacion: no debe quedar nada. Esperado: 0 filas.
-- ---------------------------------------------------------------------
SELECT c.relname AS pendiente, 'tabla' AS tipo
FROM pg_class c
WHERE c.relnamespace = 'public'::regnamespace AND c.relkind IN ('r','v','m')
  AND (c.relname LIKE 'automatizacion\_tmp\_%' OR c.relname LIKE 'automatizacion\_respaldo\_nov\_%'
       OR c.relname LIKE 'automatizacion\_respaldo\_recarga\_%')
UNION ALL
SELECT p.proname, 'funcion'
FROM pg_proc p
WHERE p.pronamespace = 'public'::regnamespace AND p.proname LIKE 'automatizacion\_tmp\_%';

-- ---------------------------------------------------------------------
-- D) VACUUM (ANALYZE). Ejecutar cada linea POR SEPARADO y fuera de una transaccion.
--    Si hace falta: el 2026-12-21 habia 815,224 filas muertas (31.6%) en ventas_diarias
--    y 351,089 (11.7%) en reporte_ventas, por los UPDATE del relleno y las recargas.
--    VACUUM normal no bloquea lecturas ni al ETL. NO usar VACUUM FULL (bloquea la tabla).
-- ---------------------------------------------------------------------
VACUUM (ANALYZE, VERBOSE) public.automatizacion_pla_ventas_diarias;
VACUUM (ANALYZE, VERBOSE) public.automatizacion_pla_reporte_ventas;

-- E) Despues del VACUUM, revisar:
-- SELECT relname, n_live_tup, n_dead_tup, last_vacuum::text, pg_size_pretty(pg_total_relation_size(relid)) tam
-- FROM pg_stat_user_tables
-- WHERE relname IN ('automatizacion_pla_ventas_diarias','automatizacion_pla_reporte_ventas');
