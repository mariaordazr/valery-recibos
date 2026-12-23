CREATE DATABASE IF NOT EXISTS valery_recibos
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE valery_recibos;

CREATE TABLE IF NOT EXISTS usuarios_visor (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(50) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notas_recibo (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    valery_uid VARCHAR(80) NOT NULL UNIQUE COMMENT 'Clave única del registro en Firebird',
    numero_nota VARCHAR(40) NOT NULL,
    tipo_documento VARCHAR(40) NOT NULL DEFAULT 'NOTA_RECIBO',
    fecha_emision DATETIME NOT NULL,
    tercero_nombre VARCHAR(180) NOT NULL,
    tercero_rif VARCHAR(30) DEFAULT NULL,
    tercero_telefono VARCHAR(40) DEFAULT NULL,
    moneda VARCHAR(10) NOT NULL DEFAULT 'USD',
    tasa_cambio DECIMAL(14,4) NOT NULL DEFAULT 1.0000,
    subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    impuesto DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    forma_pago VARCHAR(80) DEFAULT NULL,
    estatus ENUM('EMITIDA', 'ANULADA') NOT NULL DEFAULT 'EMITIDA',
    observaciones TEXT DEFAULT NULL,
    usuario_valery VARCHAR(60) DEFAULT NULL,
    actualizado_valery DATETIME DEFAULT NULL,
    sincronizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_fecha_emision (fecha_emision),
    INDEX idx_numero_nota (numero_nota),
    INDEX idx_tercero_nombre (tercero_nombre),
    INDEX idx_tercero_rif (tercero_rif),
    INDEX idx_estatus (estatus)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notas_recibo_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nota_recibo_id INT UNSIGNED NOT NULL,
    codigo VARCHAR(60) DEFAULT NULL,
    descripcion VARCHAR(255) NOT NULL,
    cantidad DECIMAL(12,3) NOT NULL DEFAULT 1.000,
    precio_unitario DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    INDEX idx_nota_recibo_id (nota_recibo_id),
    CONSTRAINT fk_items_nota_recibo
        FOREIGN KEY (nota_recibo_id) REFERENCES notas_recibo(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sync_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    estado ENUM('OK', 'ERROR') NOT NULL,
    recibidos INT UNSIGNED NOT NULL DEFAULT 0,
    insertados INT UNSIGNED NOT NULL DEFAULT 0,
    actualizados INT UNSIGNED NOT NULL DEFAULT 0,
    mensaje VARCHAR(255) DEFAULT NULL,
    ejecutado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_estado_fecha (estado, ejecutado_en)
) ENGINE=InnoDB;
