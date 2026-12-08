-- =====================================================================
-- REVERTIR "Funciones de negocio del punto de venta"
--
-- Deshace 2026_12_08_funciones_negocio_pos.sql.
-- ATENCIÓN: borra los datos de pagos, movimientos de caja, categorías,
-- descuentos, costos y cancelaciones. Haz un respaldo antes.
-- Las ventas canceladas volverán a verse como ventas normales.
-- =====================================================================

-- Permisos nuevos
DELETE FROM `usuarios_permisos` WHERE `permiso` IN ('CANCELACIONES', 'REPORTES', 'ESTACIONES');
ALTER TABLE `usuarios_permisos`
  MODIFY `permiso` enum('USUARIOS','PRODUCTOS','VENTAS','ALMACENES','CONCEPTOS','MOVIMIENTOS') DEFAULT NULL;

-- Concepto de cancelación (solo si no tiene movimientos)
DELETE c FROM `conceptos_movimiento` c
WHERE c.`nombre` = 'Cancelación de venta'
  AND NOT EXISTS (SELECT 1 FROM `movimientos_inventario` m WHERE m.`concepto_id` = c.`concepto_id`);

-- Turnos de caja
ALTER TABLE `turnos_caja`
  DROP COLUMN `efectivo_ventas`,
  DROP COLUMN `tarjeta_ventas`,
  DROP COLUMN `transferencia_ventas`,
  DROP COLUMN `entradas_efectivo`,
  DROP COLUMN `salidas_efectivo`,
  DROP COLUMN `cantidad_canceladas`;

DROP TABLE IF EXISTS `movimientos_caja`;
DROP TABLE IF EXISTS `venta_pagos`;

ALTER TABLE `venta_detalles`
  DROP COLUMN `descuento`,
  DROP COLUMN `iva_porcentaje`,
  DROP COLUMN `impuesto`,
  DROP COLUMN `costo_unitario`;

ALTER TABLE `ventas`
  DROP COLUMN `subtotal`,
  DROP COLUMN `descuento`,
  DROP COLUMN `impuestos`,
  DROP COLUMN `costo_total`,
  DROP COLUMN `estado`,
  DROP COLUMN `fecha_cancelacion`,
  DROP COLUMN `cancelado_por`,
  DROP COLUMN `motivo_cancelacion`;

ALTER TABLE `productos` DROP FOREIGN KEY `fk_producto_categoria`;
ALTER TABLE `productos`
  DROP INDEX `fk_producto_categoria`,
  DROP COLUMN `categoria_id`,
  DROP COLUMN `costo`,
  DROP COLUMN `iva_porcentaje`,
  DROP COLUMN `stock_minimo`;

DROP TABLE IF EXISTS `categorias`;
