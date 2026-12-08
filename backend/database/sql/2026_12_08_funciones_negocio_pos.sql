-- =====================================================================
-- Funciones de negocio del punto de venta (MySQL 8)
--
--  - Categorías de productos, costo, IVA y stock mínimo
--  - Descuentos, impuestos, utilidad y cancelación de ventas
--  - Pagos por método (efectivo, tarjeta, transferencia, mixto)
--  - Entradas y salidas de efectivo durante el turno
--  - Concepto de inventario "Cancelación de venta"
--  - Nuevos permisos: CANCELACIONES, REPORTES y ESTACIONES
--
-- Se puede ejecutar más de una vez: cada cambio revisa primero si ya
-- existe, así que sirve igual para producción (sin cambios) y para una
-- base que ya los tenga (no hace nada).
--
-- Uso:
--   mysql -u USUARIO -p NOMBRE_BD < 2026_12_08_funciones_negocio_pos.sql
--   (o ábrelo en HeidiSQL / Workbench y ejecuta todo el script)
--
-- Haz un respaldo antes de ejecutarlo en producción.
-- =====================================================================

-- Procedimientos auxiliares temporales (se eliminan al final)
DROP PROCEDURE IF EXISTS pos_add_column;
DROP PROCEDURE IF EXISTS pos_add_fk;

DELIMITER $$

CREATE PROCEDURE pos_add_column(IN p_tabla VARCHAR(64), IN p_columna VARCHAR(64), IN p_definicion TEXT)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_tabla AND COLUMN_NAME = p_columna
    ) THEN
        SET @sql = CONCAT('ALTER TABLE `', p_tabla, '` ADD COLUMN `', p_columna, '` ', p_definicion);
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$

CREATE PROCEDURE pos_add_fk(IN p_tabla VARCHAR(64), IN p_nombre VARCHAR(64), IN p_definicion TEXT)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_tabla
          AND CONSTRAINT_NAME = p_nombre AND CONSTRAINT_TYPE = 'FOREIGN KEY'
    ) THEN
        SET @sql = CONCAT('ALTER TABLE `', p_tabla, '` ADD CONSTRAINT `', p_nombre, '` ', p_definicion);
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$

DELIMITER ;


-- ---------------------------------------------------------------------
-- 1. Categorías de productos
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categorias` (
  `categoria_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `color` varchar(20) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`categoria_id`),
  UNIQUE KEY `categorias_nombre_unique` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ---------------------------------------------------------------------
-- 2. Productos: categoría, costo, IVA y stock mínimo
--    El precio de venta se captura con IVA incluido; iva_porcentaje
--    solo sirve para desglosarlo.
-- ---------------------------------------------------------------------
CALL pos_add_column('productos', 'categoria_id',   'bigint unsigned NULL DEFAULT NULL AFTER `nombre`');
CALL pos_add_column('productos', 'costo',          'decimal(10,2) NOT NULL DEFAULT ''0.00'' AFTER `precio`');
CALL pos_add_column('productos', 'iva_porcentaje', 'decimal(5,2) NOT NULL DEFAULT ''16.00'' AFTER `costo`');
CALL pos_add_column('productos', 'stock_minimo',   'int unsigned NOT NULL DEFAULT ''0'' AFTER `iva_porcentaje`');
CALL pos_add_fk('productos', 'fk_producto_categoria',
    'FOREIGN KEY (`categoria_id`) REFERENCES `categorias` (`categoria_id`) ON DELETE SET NULL');


-- ---------------------------------------------------------------------
-- 3. Ventas: subtotal, descuento, impuestos, costo y cancelación
-- ---------------------------------------------------------------------
CALL pos_add_column('ventas', 'subtotal',           'decimal(10,2) NOT NULL DEFAULT ''0.00'' AFTER `fecha`');
CALL pos_add_column('ventas', 'descuento',          'decimal(10,2) NOT NULL DEFAULT ''0.00'' AFTER `subtotal`');
CALL pos_add_column('ventas', 'impuestos',          'decimal(10,2) NOT NULL DEFAULT ''0.00'' AFTER `descuento`');
CALL pos_add_column('ventas', 'costo_total',        'decimal(10,2) NOT NULL DEFAULT ''0.00'' AFTER `total`');
CALL pos_add_column('ventas', 'estado',             'enum(''COMPLETADA'',''CANCELADA'') NOT NULL DEFAULT ''COMPLETADA'' AFTER `cambio`');
CALL pos_add_column('ventas', 'fecha_cancelacion',  'timestamp NULL DEFAULT NULL AFTER `estado`');
CALL pos_add_column('ventas', 'cancelado_por',      'bigint NULL DEFAULT NULL AFTER `fecha_cancelacion`');
CALL pos_add_column('ventas', 'motivo_cancelacion', 'varchar(255) NULL DEFAULT NULL AFTER `cancelado_por`');

-- Ventas anteriores: el subtotal era igual al total (no había descuentos)
UPDATE `ventas` SET `subtotal` = `total` WHERE `subtotal` = 0 AND `total` <> 0;


-- ---------------------------------------------------------------------
-- 4. Detalle de venta: descuento, IVA y costo por línea
-- ---------------------------------------------------------------------
CALL pos_add_column('venta_detalles', 'descuento',      'decimal(10,2) NOT NULL DEFAULT ''0.00'' AFTER `precio_unitario`');
CALL pos_add_column('venta_detalles', 'iva_porcentaje', 'decimal(5,2) NOT NULL DEFAULT ''0.00'' AFTER `descuento`');
CALL pos_add_column('venta_detalles', 'impuesto',       'decimal(10,2) NOT NULL DEFAULT ''0.00'' AFTER `iva_porcentaje`');
CALL pos_add_column('venta_detalles', 'costo_unitario', 'decimal(10,2) NOT NULL DEFAULT ''0.00'' AFTER `impuesto`');


-- ---------------------------------------------------------------------
-- 5. Pagos de cada venta (un renglón por método; varios = pago mixto)
--    En EFECTIVO se guarda lo aplicado a la venta, sin el cambio.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `venta_pagos` (
  `pago_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `venta_id` bigint unsigned NOT NULL,
  `metodo` enum('EFECTIVO','TARJETA','TRANSFERENCIA') NOT NULL,
  `monto` decimal(10,2) NOT NULL,
  `referencia` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`pago_id`),
  KEY `idx_pago_venta_metodo` (`venta_id`,`metodo`),
  CONSTRAINT `fk_pago_venta` FOREIGN KEY (`venta_id`) REFERENCES `ventas` (`venta_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Ventas anteriores: todas fueron en efectivo
INSERT INTO `venta_pagos` (`venta_id`, `metodo`, `monto`)
SELECT v.`venta_id`, 'EFECTIVO', v.`total`
FROM `ventas` v
WHERE NOT EXISTS (SELECT 1 FROM `venta_pagos` p WHERE p.`venta_id` = v.`venta_id`);


-- ---------------------------------------------------------------------
-- 6. Entradas y salidas de efectivo durante el turno
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `movimientos_caja` (
  `movimiento_caja_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `turno_id` bigint unsigned NOT NULL,
  `usuario_id` bigint NOT NULL,
  `tipo` enum('ENTRADA','SALIDA') NOT NULL,
  `monto` decimal(10,2) NOT NULL,
  `concepto` varchar(150) NOT NULL,
  `fecha` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`movimiento_caja_id`),
  KEY `idx_movcaja_turno` (`turno_id`),
  KEY `fk_movcaja_usuario` (`usuario_id`),
  CONSTRAINT `fk_movcaja_turno` FOREIGN KEY (`turno_id`) REFERENCES `turnos_caja` (`turno_id`),
  CONSTRAINT `fk_movcaja_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`usuario_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ---------------------------------------------------------------------
-- 7. Turnos de caja: desglose por método y movimientos de efectivo
-- ---------------------------------------------------------------------
CALL pos_add_column('turnos_caja', 'cantidad_canceladas',  'int unsigned NOT NULL DEFAULT ''0'' AFTER `cantidad_ventas`');
CALL pos_add_column('turnos_caja', 'efectivo_ventas',      'decimal(10,2) NOT NULL DEFAULT ''0.00'' AFTER `ventas_totales`');
CALL pos_add_column('turnos_caja', 'tarjeta_ventas',       'decimal(10,2) NOT NULL DEFAULT ''0.00'' AFTER `efectivo_ventas`');
CALL pos_add_column('turnos_caja', 'transferencia_ventas', 'decimal(10,2) NOT NULL DEFAULT ''0.00'' AFTER `tarjeta_ventas`');
CALL pos_add_column('turnos_caja', 'entradas_efectivo',    'decimal(10,2) NOT NULL DEFAULT ''0.00'' AFTER `transferencia_ventas`');
CALL pos_add_column('turnos_caja', 'salidas_efectivo',     'decimal(10,2) NOT NULL DEFAULT ''0.00'' AFTER `entradas_efectivo`');

-- Turnos cerrados anteriores: todo lo vendido fue en efectivo
UPDATE `turnos_caja`
SET `efectivo_ventas` = `ventas_totales`
WHERE `estado` = 'CERRADO'
  AND `efectivo_ventas` = 0 AND `tarjeta_ventas` = 0 AND `transferencia_ventas` = 0;


-- ---------------------------------------------------------------------
-- 8. Concepto de inventario para devolver stock al cancelar una venta
-- ---------------------------------------------------------------------
INSERT INTO `conceptos_movimiento` (`nombre`, `tipo`, `es_traspaso`, `activo`)
SELECT 'Cancelación de venta', 'ENTRADA', 0, 1
WHERE NOT EXISTS (SELECT 1 FROM `conceptos_movimiento` WHERE `nombre` = 'Cancelación de venta');


-- ---------------------------------------------------------------------
-- 9. Permisos nuevos
-- ---------------------------------------------------------------------
ALTER TABLE `usuarios_permisos`
  MODIFY `permiso` enum('USUARIOS','PRODUCTOS','VENTAS','ALMACENES','CONCEPTOS','MOVIMIENTOS',
                        'CANCELACIONES','REPORTES','ESTACIONES') DEFAULT NULL;

-- Quien ya administra usuarios recibe los permisos nuevos para no quedar bloqueado
INSERT INTO `usuarios_permisos` (`usuario_id`, `permiso`)
SELECT a.`usuario_id`, n.`permiso`
FROM (SELECT DISTINCT `usuario_id` FROM `usuarios_permisos` WHERE `permiso` = 'USUARIOS') a
CROSS JOIN (
    SELECT 'CANCELACIONES' AS permiso UNION ALL SELECT 'REPORTES' UNION ALL SELECT 'ESTACIONES'
) n
WHERE NOT EXISTS (
    SELECT 1 FROM `usuarios_permisos` up
    WHERE up.`usuario_id` = a.`usuario_id` AND up.`permiso` = n.`permiso`
);


-- ---------------------------------------------------------------------
-- 10. Misma intercalación (collation) que el resto de las tablas.
--     Solo cambia algo si las tablas se crearon antes con otra
--     (por ejemplo, desde una migración de Laravel).
-- ---------------------------------------------------------------------
ALTER TABLE `categorias`       CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `venta_pagos`      CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
ALTER TABLE `movimientos_caja` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;


-- ---------------------------------------------------------------------
-- Limpieza
-- ---------------------------------------------------------------------
DROP PROCEDURE IF EXISTS pos_add_column;
DROP PROCEDURE IF EXISTS pos_add_fk;
