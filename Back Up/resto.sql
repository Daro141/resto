/*
 Navicat Premium Dump SQL

 Source Server         : adad
 Source Server Type    : MySQL
 Source Server Version : 100432 (10.4.32-MariaDB)
 Source Host           : localhost:3306
 Source Schema         : resto

 Target Server Type    : MySQL
 Target Server Version : 100432 (10.4.32-MariaDB)
 File Encoding         : 65001

 Date: 20/05/2026 12:54:28
*/

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------
-- Table structure for arca_tokens
-- ----------------------------
DROP TABLE IF EXISTS `arca_tokens`;
CREATE TABLE `arca_tokens`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `service` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `modo` enum('homologacion','produccion') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'homologacion',
  `token` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `sign` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `expiration_time` datetime NOT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_arca_token_vigente`(`service` ASC, `modo` ASC, `expiration_time` ASC) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of arca_tokens
-- ----------------------------

-- ----------------------------
-- Table structure for auditoria
-- ----------------------------
DROP TABLE IF EXISTS `auditoria`;
CREATE TABLE `auditoria`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `usuario_id` int NULL DEFAULT NULL,
  `accion` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `detalles` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  `fecha` datetime NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 32 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of auditoria
-- ----------------------------
INSERT INTO `auditoria` VALUES (1, 1, 'ALTA_MESA', 'Agregó la mesa #1', '2026-05-18 22:12:22');
INSERT INTO `auditoria` VALUES (2, 1, 'ALTA_MESA', 'Agregó la mesa #2', '2026-05-18 22:12:27');
INSERT INTO `auditoria` VALUES (3, 1, 'ALTA_MESA', 'Agregó la mesa #3', '2026-05-18 22:12:31');
INSERT INTO `auditoria` VALUES (4, 1, 'ALTA_MESA', 'Agregó la mesa #4', '2026-05-18 22:12:35');
INSERT INTO `auditoria` VALUES (5, 1, 'ALTA_MESA', 'Agregó la mesa #5', '2026-05-18 22:12:50');
INSERT INTO `auditoria` VALUES (6, 1, 'ALTA_MESA', 'Agregó la mesa #7', '2026-05-18 22:12:55');
INSERT INTO `auditoria` VALUES (7, 1, 'ALTA_MESA', 'Agregó la mesa #6', '2026-05-18 22:13:06');
INSERT INTO `auditoria` VALUES (8, 1, 'ELIMINAR_MESA', 'Ocultó (borrado lógico) la mesa ID 25.', '2026-05-18 22:13:20');
INSERT INTO `auditoria` VALUES (9, 1, 'ELIMINAR_MESA', 'Eliminó definitivamente la mesa ID 21.', '2026-05-18 22:15:35');
INSERT INTO `auditoria` VALUES (10, 1, 'ELIMINAR_MESA', 'Eliminó definitivamente la mesa ID 22.', '2026-05-18 22:15:37');
INSERT INTO `auditoria` VALUES (11, 1, 'ALTA_MESA', 'Agregó la mesa #1', '2026-05-18 22:15:41');
INSERT INTO `auditoria` VALUES (12, 1, 'ALTA_MESA', 'Agregó la mesa #2', '2026-05-18 22:15:45');
INSERT INTO `auditoria` VALUES (13, 1, 'ELIMINAR_MESA', 'Eliminó definitivamente la mesa ID 27.', '2026-05-18 22:15:49');
INSERT INTO `auditoria` VALUES (14, 1, 'ALTA_MESA', 'Agregó la mesa #6', '2026-05-18 22:15:54');
INSERT INTO `auditoria` VALUES (15, 1, 'ALTA_MESA', 'Agregó la mesa #5', '2026-05-18 22:16:03');
INSERT INTO `auditoria` VALUES (16, 1, 'ELIMINAR_MESA', 'Eliminó definitivamente la mesa ID 26.', '2026-05-18 22:16:06');
INSERT INTO `auditoria` VALUES (17, 1, 'ALTA_MESA', 'Agregó la mesa #7', '2026-05-18 22:16:09');
INSERT INTO `auditoria` VALUES (18, 1, 'ABRIR_MESA', 'Abrió la Mesa 1 (Pedido #114)', '2026-05-18 22:20:54');
INSERT INTO `auditoria` VALUES (19, 1, 'NUEVO_DELIVERY', 'Pedido #115 para Dario Correa', '2026-05-18 22:21:29');
INSERT INTO `auditoria` VALUES (20, 1, 'CONFIG_SISTEMA', 'Actualizó las credenciales de pago y configuración del local.', '2026-05-18 22:25:51');
INSERT INTO `auditoria` VALUES (21, 1, 'CONFIG_SISTEMA', 'Actualizó las credenciales de pago y configuración del local.', '2026-05-18 22:25:57');
INSERT INTO `auditoria` VALUES (22, 1, 'COBRO_MESA', 'Cobró ticket #114 (efectivo). Total: $0 (Prop: $0)', '2026-05-18 22:42:29');
INSERT INTO `auditoria` VALUES (23, 1, 'ABRIR_MESA', 'Abrió la Mesa 1 (Pedido #116)', '2026-05-20 09:48:07');
INSERT INTO `auditoria` VALUES (24, 1, 'ENVIO_COCINA', 'Envió comanda a cocina. Pedido #116', '2026-05-20 09:48:45');
INSERT INTO `auditoria` VALUES (25, 1, 'BACKUP_DB', 'El administrador descargó una copia de seguridad de la base de datos.', '2026-05-20 09:48:57');
INSERT INTO `auditoria` VALUES (26, 1, 'DESPACHAR_DELIVERY', 'Despachó el pedido #115', '2026-05-20 12:24:15');
INSERT INTO `auditoria` VALUES (27, 1, 'PEDIDO_ENTREGADO', 'Despachó completo el pedido #116', '2026-05-20 12:28:22');
INSERT INTO `auditoria` VALUES (28, 1, 'CUENTA_SOLICITADA', 'Solicitó la cuenta del pedido #116', '2026-05-20 12:28:27');
INSERT INTO `auditoria` VALUES (29, 1, 'COBRO_MESA', 'Cobró ticket #116 (efectivo). Total: $42.900 (Prop: $0)', '2026-05-20 12:28:33');
INSERT INTO `auditoria` VALUES (30, 1, 'ABRIR_MESA', 'Abrió la Mesa 2 (Pedido #117)', '2026-05-20 12:28:39');
INSERT INTO `auditoria` VALUES (31, 1, 'ENVIO_COCINA', 'Envió comanda a cocina. Pedido #117', '2026-05-20 12:28:59');

-- ----------------------------
-- Table structure for caja_movimientos
-- ----------------------------
DROP TABLE IF EXISTS `caja_movimientos`;
CREATE TABLE `caja_movimientos`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `turno_id` int NOT NULL,
  `tipo` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `monto` decimal(10, 2) NOT NULL,
  `descripcion` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `usuario_id` int NULL DEFAULT NULL,
  `fecha` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of caja_movimientos
-- ----------------------------

-- ----------------------------
-- Table structure for categorias
-- ----------------------------
DROP TABLE IF EXISTS `categorias`;
CREATE TABLE `categorias`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `nombre`(`nombre` ASC) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 16 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of categorias
-- ----------------------------
INSERT INTO `categorias` VALUES (2, 'Bebidas Fuertes');
INSERT INTO `categorias` VALUES (3, 'Cervezas');
INSERT INTO `categorias` VALUES (4, 'Empanadas');
INSERT INTO `categorias` VALUES (6, 'Espumantes y Energizantes');
INSERT INTO `categorias` VALUES (7, 'Jugos y Gaseoses');
INSERT INTO `categorias` VALUES (12, 'lahsr');
INSERT INTO `categorias` VALUES (8, 'Menu del Dia');
INSERT INTO `categorias` VALUES (9, 'Minutas');
INSERT INTO `categorias` VALUES (5, 'Pizzas');
INSERT INTO `categorias` VALUES (10, 'Postres');
INSERT INTO `categorias` VALUES (11, 'trhrr');
INSERT INTO `categorias` VALUES (1, 'Vinos');

-- ----------------------------
-- Table structure for clientes
-- ----------------------------
DROP TABLE IF EXISTS `clientes`;
CREATE TABLE `clientes`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `telefono` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `direccion` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 4 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of clientes
-- ----------------------------

-- ----------------------------
-- Table structure for configuracion_sistema
-- ----------------------------
DROP TABLE IF EXISTS `configuracion_sistema`;
CREATE TABLE `configuracion_sistema`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre_local` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'RestoPOS',
  `mp_access_token` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `mp_public_key` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `fiscal_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `fiscal_modo` enum('homologacion','produccion') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'homologacion',
  `fiscal_razon_social` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `fiscal_cuit` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `fiscal_condicion_iva` enum('responsable_inscripto','monotributo','exento') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'responsable_inscripto',
  `fiscal_punto_venta` int NOT NULL DEFAULT 1,
  `fiscal_tipo_cbte_default` int NOT NULL DEFAULT 6,
  `fiscal_iva_alicuota` decimal(5, 2) NOT NULL DEFAULT 21.00,
  `fiscal_cert_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'private/arca/certificado.crt',
  `fiscal_key_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'private/arca/privada.key',
  `fiscal_key_pass` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `fiscal_domicilio` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `fiscal_iibb` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `fiscal_inicio_actividades` date NULL DEFAULT NULL,
  `fiscal_fail_mode` enum('bloquear','permitir_ticket_interno') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'bloquear',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 2 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of configuracion_sistema
-- ----------------------------
INSERT INTO `configuracion_sistema` VALUES (1, 'Cieberlab_Daro', '', '', 0, 'homologacion', NULL, NULL, 'responsable_inscripto', 1, 6, 21.00, 'private/arca/certificado.crt', 'private/arca/privada.key', NULL, NULL, NULL, NULL, 'bloquear');

-- ----------------------------
-- Table structure for detalle_pedidos
-- ----------------------------
DROP TABLE IF EXISTS `detalle_pedidos`;
CREATE TABLE `detalle_pedidos`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `pedido_id` int NOT NULL,
  `producto_id` int NOT NULL,
  `cantidad` int NOT NULL DEFAULT 1,
  `precio_unitario` decimal(10, 2) NOT NULL,
  `estado_cocina` enum('pendiente','preparando','entregado','cancelado') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'pendiente',
  `notas_cocina` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `pedido_id`(`pedido_id` ASC) USING BTREE,
  INDEX `producto_id`(`producto_id` ASC) USING BTREE,
  CONSTRAINT `detalle_pedidos_ibfk_1` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `detalle_pedidos_ibfk_2` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE = InnoDB AUTO_INCREMENT = 9 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of detalle_pedidos
-- ----------------------------
INSERT INTO `detalle_pedidos` VALUES (1, 116, 22, 1, 6000.00, 'entregado', '');
INSERT INTO `detalle_pedidos` VALUES (2, 116, 44, 1, 19900.00, 'entregado', '');
INSERT INTO `detalle_pedidos` VALUES (3, 116, 55, 1, 9000.00, 'entregado', 'chupala gato');
INSERT INTO `detalle_pedidos` VALUES (4, 116, 54, 1, 8000.00, 'pendiente', '');
INSERT INTO `detalle_pedidos` VALUES (5, 117, 19, 2, 22300.00, 'preparando', '');
INSERT INTO `detalle_pedidos` VALUES (6, 117, 29, 3, 800.00, 'preparando', '');
INSERT INTO `detalle_pedidos` VALUES (7, 117, 33, 2, 800.00, 'preparando', '');
INSERT INTO `detalle_pedidos` VALUES (8, 117, 54, 1, 8000.00, 'preparando', '');

-- ----------------------------
-- Table structure for facturas_arca
-- ----------------------------
DROP TABLE IF EXISTS `facturas_arca`;
CREATE TABLE `facturas_arca`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `pedido_id` int NOT NULL,
  `modo` enum('homologacion','produccion') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'homologacion',
  `pto_venta` int NOT NULL,
  `cbte_tipo` int NOT NULL,
  `cbte_nro` int NOT NULL,
  `importe_total` decimal(10, 2) NOT NULL,
  `estado` enum('autorizado','rechazado','error') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'error',
  `cae` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `vto_cae` date NULL DEFAULT NULL,
  `request_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  `response_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  `error_mensaje` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  `qr_url` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `uq_factura_pedido`(`pedido_id` ASC) USING BTREE,
  UNIQUE INDEX `uq_factura_numero`(`modo` ASC, `pto_venta` ASC, `cbte_tipo` ASC, `cbte_nro` ASC) USING BTREE,
  INDEX `idx_facturas_arca_fecha`(`creado_en` ASC) USING BTREE,
  INDEX `idx_facturas_arca_estado`(`estado` ASC) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of facturas_arca
-- ----------------------------

-- ----------------------------
-- Table structure for gastos
-- ----------------------------
DROP TABLE IF EXISTS `gastos`;
CREATE TABLE `gastos`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `concepto` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `monto` decimal(10, 2) NOT NULL,
  `categoria` enum('Proveedores','Servicios','Sueldos','Mantenimiento','Otros') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'Otros',
  `usuario_id` int NOT NULL,
  `fecha_gasto` datetime NULL DEFAULT current_timestamp(),
  `fecha` datetime NULL DEFAULT current_timestamp(),
  `origen_fondo` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'Caja Efectivo',
  `turno_id` int NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `usuario_id`(`usuario_id` ASC) USING BTREE,
  CONSTRAINT `gastos_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of gastos
-- ----------------------------

-- ----------------------------
-- Table structure for login_intentos
-- ----------------------------
DROP TABLE IF EXISTS `login_intentos`;
CREATE TABLE `login_intentos`  (
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `intentos` int NULL DEFAULT 1,
  `ultimo_intento` datetime NULL DEFAULT current_timestamp() ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`ip_address`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of login_intentos
-- ----------------------------

-- ----------------------------
-- Table structure for logs_auditoria
-- ----------------------------
DROP TABLE IF EXISTS `logs_auditoria`;
CREATE TABLE `logs_auditoria`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `usuario_id` int NOT NULL,
  `evento` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `descripcion` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `fecha_hora` datetime NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `usuario_id`(`usuario_id` ASC) USING BTREE,
  CONSTRAINT `logs_auditoria_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of logs_auditoria
-- ----------------------------

-- ----------------------------
-- Table structure for mesas
-- ----------------------------
DROP TABLE IF EXISTS `mesas`;
CREATE TABLE `mesas`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `numero` int NOT NULL,
  `capacidad` int NOT NULL,
  `estado` enum('libre','ocupada','cerrando','inactiva') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'libre',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `numero`(`numero` ASC) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 34 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of mesas
-- ----------------------------
INSERT INTO `mesas` VALUES (23, 3, 4, 'libre');
INSERT INTO `mesas` VALUES (24, 4, 4, 'libre');
INSERT INTO `mesas` VALUES (29, 1, 2, 'libre');
INSERT INTO `mesas` VALUES (30, 2, 2, 'ocupada');
INSERT INTO `mesas` VALUES (31, 6, 6, 'libre');
INSERT INTO `mesas` VALUES (32, 5, 6, 'libre');
INSERT INTO `mesas` VALUES (33, 7, 8, 'libre');

-- ----------------------------
-- Table structure for movimientos_financieros
-- ----------------------------
DROP TABLE IF EXISTS `movimientos_financieros`;
CREATE TABLE `movimientos_financieros`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `usuario_id` int NOT NULL,
  `tipo_movimiento` enum('ingreso','egreso','propina','ajuste') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `metodo_pago` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `monto` decimal(10, 2) NOT NULL,
  `referencia_id` int NULL DEFAULT NULL COMMENT 'ID del pedido o gasto',
  `referencia_tipo` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT 'pedido, gasto',
  `descripcion` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `fecha` datetime NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_fecha`(`fecha` ASC) USING BTREE,
  INDEX `idx_metodo`(`metodo_pago` ASC) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 2 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of movimientos_financieros
-- ----------------------------
INSERT INTO `movimientos_financieros` VALUES (1, 1, 'ingreso', 'efectivo', 42900.00, 116, 'pedido', 'Venta de salón Ticket #116', '2026-05-20 12:28:33');

-- ----------------------------
-- Table structure for pagos
-- ----------------------------
DROP TABLE IF EXISTS `pagos`;
CREATE TABLE `pagos`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `pedido_id` int NOT NULL,
  `metodo_pago` enum('efectivo','tarjeta','transferencia') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `monto_pago` decimal(10, 2) NOT NULL,
  `propina` decimal(10, 2) NULL DEFAULT 0.00,
  `fecha_pago` datetime NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `pedido_id`(`pedido_id` ASC) USING BTREE,
  CONSTRAINT `pagos_ibfk_1` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of pagos
-- ----------------------------

-- ----------------------------
-- Table structure for pedidos
-- ----------------------------
DROP TABLE IF EXISTS `pedidos`;
CREATE TABLE `pedidos`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `mesa_id` int NULL DEFAULT NULL,
  `mozo_id` int NOT NULL,
  `estado` enum('abierto','cobrado','cerrado','en_camino','cancelado') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'abierto',
  `fecha_apertura` datetime NULL DEFAULT current_timestamp(),
  `fecha_cierre` datetime NULL DEFAULT NULL,
  `total` decimal(10, 2) NULL DEFAULT 0.00,
  `nro_factura` int NULL DEFAULT NULL,
  `cae` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `vto_cae` date NULL DEFAULT NULL,
  `tipo_factura` varchar(2) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'B',
  `tipo_pedido` enum('salon','delivery','mostrador') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'salon',
  `cliente_nombre` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `cliente_telefono` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `cliente_direccion` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `metodo_pago` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'efectivo',
  `propina` decimal(10, 2) NULL DEFAULT 0.00,
  `propina_para` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'comun',
  `telefono` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `direccion` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  `estado_pago_delivery` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'A COBRAR EN DOMICILIO',
  `cajero_id` int NULL DEFAULT NULL,
  `factura_arca_id` int NULL DEFAULT NULL,
  `fiscal_estado` enum('pendiente','autorizado','rechazado','error','desactivado','no_configurado','sin_importe') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pendiente',
  `fiscal_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  `fiscal_cbte_tipo` int NULL DEFAULT NULL,
  `fiscal_pto_venta` int NULL DEFAULT NULL,
  `fiscal_imp_neto` decimal(10, 2) NULL DEFAULT NULL,
  `fiscal_imp_iva` decimal(10, 2) NULL DEFAULT NULL,
  `fiscal_imp_total` decimal(10, 2) NULL DEFAULT NULL,
  `fiscal_qr_url` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  `fiscal_doc_tipo` int NULL DEFAULT 99,
  `fiscal_doc_nro` bigint NULL DEFAULT 0,
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `pedidos_ibfk_1`(`mesa_id` ASC) USING BTREE,
  CONSTRAINT `pedidos_ibfk_1` FOREIGN KEY (`mesa_id`) REFERENCES `mesas` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE = InnoDB AUTO_INCREMENT = 118 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of pedidos
-- ----------------------------
INSERT INTO `pedidos` VALUES (114, 29, 1, 'cerrado', '2026-05-18 22:20:54', '2026-05-18 22:42:29', 0.00, NULL, NULL, NULL, 'B', 'salon', NULL, NULL, NULL, 'efectivo', 0.00, 'comun', NULL, NULL, 'A COBRAR EN DOMICILIO', 1, NULL, 'pendiente', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 99, 0);
INSERT INTO `pedidos` VALUES (115, NULL, 1, 'en_camino', '2026-05-18 22:21:29', NULL, 0.00, NULL, NULL, NULL, 'B', 'delivery', 'Dario Correa', '1157465451', '', 'efectivo', 0.00, 'comun', NULL, NULL, 'A COBRAR EN DOMICILIO', NULL, NULL, 'pendiente', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 99, 0);
INSERT INTO `pedidos` VALUES (116, 29, 1, 'cerrado', '2026-05-20 09:48:07', '2026-05-20 12:28:33', 42900.00, NULL, NULL, NULL, 'B', 'salon', NULL, NULL, NULL, 'efectivo', 0.00, 'comun', NULL, NULL, 'A COBRAR EN DOMICILIO', 1, NULL, 'pendiente', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 99, 0);
INSERT INTO `pedidos` VALUES (117, 30, 1, 'abierto', '2026-05-20 12:28:39', NULL, 56600.00, NULL, NULL, NULL, 'B', 'salon', NULL, NULL, NULL, 'efectivo', 0.00, 'comun', NULL, NULL, 'A COBRAR EN DOMICILIO', NULL, NULL, 'pendiente', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 99, 0);

-- ----------------------------
-- Table structure for productos
-- ----------------------------
DROP TABLE IF EXISTS `productos`;
CREATE TABLE `productos`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `precio` decimal(10, 2) NOT NULL,
  `categoria` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `stock` int NOT NULL DEFAULT 100,
  `va_a_cocina` tinyint(1) NULL DEFAULT 1,
  `estado` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'activo',
  `costo_produccion` decimal(10, 2) NULL DEFAULT 0.00,
  `margen_ganancia` decimal(5, 2) NULL DEFAULT 0.00,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 69 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of productos
-- ----------------------------
INSERT INTO `productos` VALUES (11, 'Viñas de Balbo (Tinto)', 2600.00, 'Vinos', 100, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (12, 'Don Melchor (Malvec Tinto)', 3200.00, 'Vinos', 100, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (13, 'Diablo (Cavernet  Tinto)', 2800.00, 'Vinos', 100, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (14, 'Santa Julia (Blanco)', 2400.00, 'Vinos', 100, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (15, 'Cielo (Blanco)', 2400.00, 'Vinos', 99, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (16, 'Fernet Branca ( 700 mm)', 15800.00, 'Bebidas Fuertes', 156, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (17, 'Fernet Branca ( 900 mm)', 18500.00, 'Bebidas Fuertes', 100, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (18, 'Sky', 8000.00, 'Bebidas Fuertes', 100, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (19, 'Bacardi', 22300.00, 'Bebidas Fuertes', 84, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (20, 'Campari', 8000.00, 'Bebidas Fuertes', 86, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (21, 'smirnoff (frutos rojos)', 16100.00, 'Bebidas Fuertes', 104, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (22, 'Budweiser', 6000.00, 'Cervezas', 99, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (23, 'Heineken', 5800.00, 'Cervezas', 98, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (24, 'Lagger', 6500.00, 'Cervezas', 98, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (25, 'Quilmes', 6300.00, 'Cervezas', 100, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (26, 'Bramha', 6500.00, 'Bebidas Fuertes', 17, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (27, 'Jamon y Queso', 800.00, 'Empanadas', 106, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (28, 'Queso y Cebolla', 800.00, 'Empanadas', 100, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (29, 'Capresse', 800.00, 'Empanadas', 63, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (30, 'Roquefort', 800.00, 'Empanadas', 100, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (31, 'Humita', 800.00, 'Empanadas', 175, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (32, 'Carne a Cuchillo', 800.00, 'Empanadas', 105, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (33, 'Carne Picante', 800.00, 'Empanadas', 104, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (34, 'Pollo', 800.00, 'Empanadas', 98, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (35, 'Muzzarella', 10000.00, 'Pizzas', 100, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (36, 'Fugazetta', 12000.00, 'Pizzas', 97, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (37, 'Jamon y Morron', 15000.00, 'Pizzas', 100, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (38, 'Cochina', 16000.00, 'Pizzas', 85, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (39, 'Napolitana', 16000.00, 'Pizzas', 98, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (40, 'Anchoas', 19300.00, 'Pizzas', 95, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (41, 'Roquefort', 18600.00, 'Pizzas', 100, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (42, 'Speed', 3500.00, 'Espumantes y Energizantes', 100, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (43, 'Monster', 5000.00, 'Espumantes y Energizantes', 99, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (44, 'Chandon', 19900.00, 'Espumantes y Energizantes', 97, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (45, 'Sidra', 5200.00, 'Espumantes y Energizantes', 100, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (46, 'Fresita', 18600.00, 'Espumantes y Energizantes', 89, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (47, 'Placer (500 Cc)', 800.00, 'Jugos y Gaseoses', 100, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (48, 'Placer 1 Litro', 1500.00, 'Jugos y Gaseoses', 100, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (49, 'Baggio ', 2300.00, 'Jugos y Gaseoses', 100, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (50, 'Coca Cola 500ml', 1600.00, 'Jugos y Gaseoses', 99, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (51, 'Coca Cola 2 Ltr 1/4', 6000.00, 'Jugos y Gaseoses', 94, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (52, 'Fanta', 5500.00, 'Jugos y Gaseoses', 100, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (53, 'Paso de los Toros', 2200.00, 'Jugos y Gaseoses', 100, 0, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (54, 'Noquis Con Boloñesa', 8000.00, 'Menu del Dia', 19, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (55, 'Costillas de cerdo con pure', 9000.00, 'Menu del Dia', 98, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (56, 'filet de merluza con  pure Mixto', 9000.00, 'Menu del Dia', 25, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (57, 'Sand de mila completo', 12000.00, 'Minutas', 19, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (58, 'Sand de mila L y T', 12000.00, 'Minutas', 10, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (59, 'Sand de mila Pollo L y T', 12000.00, 'Minutas', 9, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (60, 'Pancho', 2000.00, 'Minutas', 93, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (61, 'Hamburguesa Completa', 5000.00, 'Minutas', 99, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (62, 'Pebetes', 3500.00, 'Minutas', 99, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (63, 'Flan', 2500.00, 'Postres', 100, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (64, 'Choco Torta', 3200.00, 'Postres', 100, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (65, 'Lemon Pie', 3200.00, 'Postres', 100, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (66, 'Kukies de almendras', 1200.00, 'Postres', 100, 1, 'activo', 0.00, 0.00);
INSERT INTO `productos` VALUES (67, 'ñkñk', 5000.00, 'trhrr', 100, 1, 'inactivo', 0.00, 0.00);
INSERT INTO `productos` VALUES (68, 'ñlklñklñ', 50000.00, 'lahsr', 100, 1, 'inactivo', 0.00, 0.00);

-- ----------------------------
-- Table structure for reservas
-- ----------------------------
DROP TABLE IF EXISTS `reservas`;
CREATE TABLE `reservas`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `mesa_id` int NULL DEFAULT NULL,
  `cliente_nombre` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `cliente_telefono` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `fecha_reserva` date NOT NULL,
  `hora_reserva` time NOT NULL,
  `cantidad_personas` int NOT NULL DEFAULT 1,
  `estado` enum('pendiente','confirmada','cancelada','cumplida') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pendiente',
  `creada_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_reservas_fecha_estado`(`fecha_reserva` ASC, `estado` ASC) USING BTREE,
  INDEX `idx_reservas_mesa_fecha`(`mesa_id` ASC, `fecha_reserva` ASC) USING BTREE,
  CONSTRAINT `reservas_mesa_fk` FOREIGN KEY (`mesa_id`) REFERENCES `mesas` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of reservas
-- ----------------------------

-- ----------------------------
-- Table structure for roles
-- ----------------------------
DROP TABLE IF EXISTS `roles`;
CREATE TABLE `roles`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `nombre`(`nombre` ASC) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 5 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of roles
-- ----------------------------
INSERT INTO `roles` VALUES (1, 'Administrador');
INSERT INTO `roles` VALUES (2, 'Cajero');
INSERT INTO `roles` VALUES (4, 'Cocina');
INSERT INTO `roles` VALUES (3, 'Mozo');

-- ----------------------------
-- Table structure for turnos_caja
-- ----------------------------
DROP TABLE IF EXISTS `turnos_caja`;
CREATE TABLE `turnos_caja`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `usuario_id` int NULL DEFAULT NULL,
  `usuario_id_cierre` int NULL DEFAULT NULL,
  `fecha_apertura` datetime NULL DEFAULT current_timestamp(),
  `monto_inicial` decimal(10, 2) NOT NULL,
  `fecha_cierre` datetime NULL DEFAULT NULL,
  `monto_final_teorico` decimal(10, 2) NULL DEFAULT NULL,
  `monto_final_real` decimal(10, 2) NULL DEFAULT NULL,
  `diferencia` decimal(10, 2) NULL DEFAULT NULL,
  `estado` enum('abierto','cerrado') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'abierto',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of turnos_caja
-- ----------------------------

-- ----------------------------
-- Table structure for usuarios
-- ----------------------------
DROP TABLE IF EXISTS `usuarios`;
CREATE TABLE `usuarios`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `password_hash` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `rol_id` int NOT NULL,
  `estado` enum('activo','inactivo') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'activo',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `username`(`username` ASC) USING BTREE,
  INDEX `rol_id`(`rol_id` ASC) USING BTREE,
  CONSTRAINT `usuarios_ibfk_1` FOREIGN KEY (`rol_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE = InnoDB AUTO_INCREMENT = 9 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of usuarios
-- ----------------------------
INSERT INTO `usuarios` VALUES (1, 'admin', '$2y$10$S2Ms1NX/dgAZXXmyQFedle0NMJ5QPX3UsjjSANAan8LJ/BuhZtBtC', 1, 'activo');

SET FOREIGN_KEY_CHECKS = 1;
