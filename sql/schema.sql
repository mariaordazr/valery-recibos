CREATE TABLE IF NOT EXISTS usuarios_visor (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(50) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recibos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    valery_uid VARCHAR(60) NOT NULL UNIQUE COMMENT 'Ej: VENTAS-2225 o CXC-232',
    origen_modulo ENUM('VENTAS', 'CXC', 'CAJA') NOT NULL,
    tipo_documento VARCHAR(10) NOT NULL COMMENT 'FAC, NET, DEV, ODD, ANT, PAG, NCR, RDD, RDC',
    categoria_operacion ENUM('SERVICIO', 'COMPRA', 'MIXTO') NOT NULL DEFAULT 'COMPRA',
    tiene_servicios TINYINT(1) NOT NULL DEFAULT 0,
    tiene_productos TINYINT(1) NOT NULL DEFAULT 0,
    correlativo_valery INT UNSIGNED NOT NULL,
    numero_documento VARCHAR(30) NOT NULL,
    numero_recibo_caja VARCHAR(30) DEFAULT NULL,
    tipo_doc_relacionado VARCHAR(10) DEFAULT NULL,
    numero_doc_relacionado VARCHAR(30) DEFAULT NULL,
    fecha_emision DATE NOT NULL,
    hora_emision TIME DEFAULT NULL,
    fecha_hora_emision DATETIME NOT NULL,
    cliente_codigo VARCHAR(40) DEFAULT NULL,
    cliente_nombre VARCHAR(180) NOT NULL,
    cliente_rif VARCHAR(30) DEFAULT NULL,
    cliente_telefono VARCHAR(60) DEFAULT NULL,
    cliente_direccion VARCHAR(255) DEFAULT NULL,
    moneda_codigo VARCHAR(5) NOT NULL DEFAULT '02',
    moneda_simbolo VARCHAR(10) NOT NULL DEFAULT '$',
    tasa_cambio DECIMAL(14,4) NOT NULL DEFAULT 1.0000,
    subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    descuento DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    impuesto DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total_operacion DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total_cancelado DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    vuelto DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    forma_pago_resumen VARCHAR(150) DEFAULT NULL,
    concepto TEXT DEFAULT NULL,
    vendedor_codigo VARCHAR(20) DEFAULT NULL,
    usuario_codigo VARCHAR(20) DEFAULT NULL,
    estacion VARCHAR(60) DEFAULT NULL,
    estatus ENUM('EMITIDA', 'ANULADA') NOT NULL DEFAULT 'EMITIDA',
    sincronizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_fecha (fecha_hora_emision),
    INDEX idx_categoria_fecha (categoria_operacion, fecha_hora_emision),
    INDEX idx_tipo_doc (tipo_documento, numero_documento),
    INDEX idx_num_recibo (numero_recibo_caja),
    INDEX idx_cliente_nombre (cliente_nombre),
    INDEX idx_cliente_rif (cliente_rif),
    INDEX idx_estatus (estatus)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recibos_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    recibo_id INT UNSIGNED NOT NULL,
    numero_linea INT UNSIGNED NOT NULL DEFAULT 1,
    producto_codigo VARCHAR(60) DEFAULT NULL,
    producto_tipo VARCHAR(5) NOT NULL DEFAULT 'T' COMMENT 'T=Terminado, S=Servicio, C=Compuesto',
    descripcion VARCHAR(255) NOT NULL,
    deposito_codigo VARCHAR(20) DEFAULT NULL,
    unidad VARCHAR(30) DEFAULT NULL,
    cantidad DECIMAL(12,3) NOT NULL DEFAULT 1.000,
    precio_unitario DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    descuento DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    impuesto DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    servidor_codigo VARCHAR(30) DEFAULT NULL,
    INDEX idx_recibo_id (recibo_id),
    CONSTRAINT fk_recibos_items_recibo
        FOREIGN KEY (recibo_id) REFERENCES recibos(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recibos_pagos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    recibo_id INT UNSIGNED NOT NULL,
    tipo_formapago VARCHAR(40) NOT NULL,
    monto DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    numero_referencia VARCHAR(60) DEFAULT NULL,
    banco_codigo VARCHAR(20) DEFAULT NULL,
    cuenta_bancaria VARCHAR(40) DEFAULT NULL,
    fecha_pago DATE DEFAULT NULL,
    INDEX idx_pago_recibo (recibo_id),
    CONSTRAINT fk_recibos_pagos_recibo
        FOREIGN KEY (recibo_id) REFERENCES recibos(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS productos_valery (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo_producto VARCHAR(60) NOT NULL UNIQUE,
    tipo_producto ENUM('T', 'S', 'C') NOT NULL DEFAULT 'T' COMMENT 'T=Terminado, S=Servicio, C=Compuesto',
    nombre VARCHAR(255) NOT NULL,
    nombre_corto VARCHAR(120) DEFAULT NULL,
    referencia VARCHAR(100) DEFAULT NULL,
    marca VARCHAR(80) DEFAULT NULL,
    modelo VARCHAR(80) DEFAULT NULL,
    departamento_codigo VARCHAR(30) DEFAULT NULL,
    departamento_nombre VARCHAR(120) DEFAULT NULL,
    unidad VARCHAR(40) DEFAULT NULL,
    moneda_codigo VARCHAR(5) NOT NULL DEFAULT '02',
    exento_impuesto TINYINT(1) NOT NULL DEFAULT 0,
    alicuota_impuesto DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    costo_unitario DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    costo_calculado DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    costo_promedio DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    precio_maximo DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    precio_oferta DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    precio_mayor DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    precio_minimo DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    stock_total DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    estatus VARCHAR(20) NOT NULL DEFAULT 'ACTIVO',
    fecha_creado DATE DEFAULT NULL,
    fecha_modificado DATE DEFAULT NULL,
    sincronizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_tipo_estatus (tipo_producto, estatus),
    INDEX idx_nombre (nombre),
    INDEX idx_departamento (departamento_codigo),
    INDEX idx_marca (marca),
    INDEX idx_stock (stock_total)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS productos_valery_depositos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo_producto VARCHAR(60) NOT NULL,
    deposito_codigo VARCHAR(20) NOT NULL,
    deposito_nombre VARCHAR(100) DEFAULT NULL,
    existencia_actual DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    UNIQUE KEY uk_prod_dep (codigo_producto, deposito_codigo),
    INDEX idx_deposito (deposito_codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sync_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    modulo ENUM('RECIBOS', 'PRODUCTOS') NOT NULL,
    estado ENUM('OK', 'ERROR') NOT NULL,
    recibidos INT UNSIGNED NOT NULL DEFAULT 0,
    insertados INT UNSIGNED NOT NULL DEFAULT 0,
    actualizados INT UNSIGNED NOT NULL DEFAULT 0,
    mensaje VARCHAR(255) DEFAULT NULL,
    ejecutado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_modulo_fecha (modulo, ejecutado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
