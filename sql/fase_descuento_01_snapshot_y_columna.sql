-- =====================================================================
-- DESCUENTO (promociones) EN automatizacion_pla_ventas_diarias
-- PASO 1 de 3: foto de seguridad + columna nueva
-- ---------------------------------------------------------------------
-- Qué hace:
--   1. Guarda un checksum por día de TODAS las columnas actuales de la tabla
--      (para demostrar después que no se alteró ningún dato existente).
--   2. Agrega la columna importe_descuento_con_igv (NULL en filas existentes).
-- No modifica ninguna fila. No toca pla_ventas_diarias_2 ni tablas originales.
-- Ejecutar con el ETL quieto (no justo durante una corrida de 30 min).
-- =====================================================================

-- 1) Foto de seguridad (por día, hash de cada fila con todas sus columnas)
DROP TABLE IF EXISTS public.automatizacion_tmp_checksum_descuento;
CREATE TABLE public.automatizacion_tmp_checksum_descuento AS
SELECT
    fecha_documento,
    COUNT(*)                         AS filas,
    SUM(unidades)                    AS unidades,
    SUM(importe_subtotal)            AS importe_subtotal,
    SUM(costo_venta_neta)            AS costo_venta_neta,
    md5(string_agg(h, '' ORDER BY h)) AS hash_dia
FROM (
    SELECT
        fecha_documento, unidades, importe_subtotal, costo_venta_neta,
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
GROUP BY fecha_documento;

SELECT COUNT(*) AS dias, SUM(filas) AS filas_total, SUM(importe_subtotal) AS importe_total
FROM public.automatizacion_tmp_checksum_descuento;

-- 2) Columna nueva (instantáneo en Postgres: nullable, sin default => no reescribe la tabla)
SET lock_timeout = '10s';
ALTER TABLE public.automatizacion_pla_ventas_diarias
    ADD COLUMN IF NOT EXISTS importe_descuento_con_igv numeric;

COMMENT ON COLUMN public.automatizacion_pla_ventas_diarias.importe_descuento_con_igv IS
 'Descuento de cabecera (promoción) del ticket PRORRATEADO a la línea, CON IGV. Notas de crédito en negativo. NULL = sin dato (no es cero).';
RESET lock_timeout;

-- Verificación: la columna existe y está toda en NULL
SELECT COUNT(*) AS filas, COUNT(importe_descuento_con_igv) AS con_dato
FROM public.automatizacion_pla_ventas_diarias;
