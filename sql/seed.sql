USE valery_recibos;

INSERT INTO notas_recibo (
    valery_uid, numero_nota, tipo_documento, fecha_emision,
    tercero_nombre, tercero_rif, tercero_telefono,
    moneda, tasa_cambio, subtotal, impuesto, total,
    forma_pago, estatus, observaciones, usuario_valery, actualizado_valery
) VALUES
(
    'VAL-RC-001045', 'RC-001045', 'NOTA_RECIBO', DATE_SUB(NOW(), INTERVAL 12 DAY),
    'Inversiones Guayana Tech C.A.', 'J-40123456-7', '0414-8001122',
    'USD', 1.0000, 100.00, 0.00, 100.00,
    'Transferencia / Zelle', 'EMITIDA', 'Entrega en mostrador con garantía de 6 meses.', 'CAJA01', DATE_SUB(NOW(), INTERVAL 12 DAY)
),
(
    'VAL-RC-001046', 'RC-001046', 'NOTA_RECIBO', DATE_SUB(NOW(), INTERVAL 8 DAY),
    'Carlos Eduardo Mendoza', 'V-19876543', '0424-9112233',
    'USD', 1.0000, 35.00, 0.00, 35.00,
    'Efectivo Divisas', 'EMITIDA', 'Equipo retirado probado y funcionando.', 'SOPORTE01', DATE_SUB(NOW(), INTERVAL 8 DAY)
),
(
    'VAL-RC-001047', 'RC-001047', 'NOTA_RECIBO', DATE_SUB(NOW(), INTERVAL 5 DAY),
    'Distribuidora Orinoco S.R.L.', 'J-30987654-1', '0286-9614455',
    'VES', 50.0000, 6800.00, 1088.00, 7888.00,
    'Pago Móvil', 'EMITIDA', 'Tasa referencial del día aplicada.', 'CAJA02', DATE_SUB(NOW(), INTERVAL 5 DAY)
),
(
    'VAL-RC-001048', 'RC-001048', 'NOTA_RECIBO', DATE_SUB(NOW(), INTERVAL 3 DAY),
    'María Fernanda Rojas', 'V-24555111', '0412-7778899',
    'USD', 1.0000, 260.00, 0.00, 260.00,
    'Transferencia', 'ANULADA', 'Anulada por cambio de modelo solicitado por el cliente.', 'CAJA01', DATE_SUB(NOW(), INTERVAL 3 DAY)
),
(
    'VAL-RC-001049', 'RC-001049', 'NOTA_RECIBO', DATE_SUB(NOW(), INTERVAL 1 DAY),
    'Clínica Dental Puerto Ordaz C.A.', 'J-40998877-2', '0414-8889900',
    'USD', 1.0000, 147.00, 0.00, 147.00,
    'Efectivo Divisas', 'EMITIDA', 'Respaldo eléctrico para consultorio principal.', 'CAJA01', DATE_SUB(NOW(), INTERVAL 1 DAY)
),
(
    'VAL-RC-001050', 'RC-001050', 'NOTA_RECIBO', NOW(),
    'Servicios Contables Caroní C.A.', 'J-50112233-4', '0424-9003344',
    'USD', 1.0000, 81.00, 12.96, 93.96,
    'Punto de Venta / Pago Móvil', 'EMITIDA', 'Periféricos para área administrativa.', 'CAJA02', NOW()
);

INSERT INTO notas_recibo_items (nota_recibo_id, codigo, descripcion, cantidad, precio_unitario, subtotal) VALUES
((SELECT id FROM notas_recibo WHERE valery_uid = 'VAL-RC-001045'), 'SSD-KING-480', 'Disco Sólido SSD Kingston 480GB SATA', 2.000, 38.00, 76.00),
((SELECT id FROM notas_recibo WHERE valery_uid = 'VAL-RC-001045'), 'MEM-DDR4-8G', 'Memoria RAM DDR4 8GB 3200MHz', 1.000, 24.00, 24.00),

((SELECT id FROM notas_recibo WHERE valery_uid = 'VAL-RC-001046'), 'SRV-MANT-PC', 'Mantenimiento preventivo de equipo de escritorio', 1.000, 25.00, 25.00),
((SELECT id FROM notas_recibo WHERE valery_uid = 'VAL-RC-001046'), 'PAS-TERM-MX4', 'Aplicación de pasta térmica Arctic MX-4', 1.000, 10.00, 10.00),

((SELECT id FROM notas_recibo WHERE valery_uid = 'VAL-RC-001047'), 'MON-24-IPS', 'Monitor LED 24 pulgadas Full HD IPS', 1.000, 6450.00, 6450.00),
((SELECT id FROM notas_recibo WHERE valery_uid = 'VAL-RC-001047'), 'CAB-HDMI-2M', 'Cable HDMI 2.0 Alta Velocidad 2m', 1.000, 350.00, 350.00),

((SELECT id FROM notas_recibo WHERE valery_uid = 'VAL-RC-001048'), 'IMP-EPS-L3250', 'Impresora Multifuncional Epson EcoTank L3250', 1.000, 260.00, 260.00),

((SELECT id FROM notas_recibo WHERE valery_uid = 'VAL-RC-001049'), 'UPS-APC-650', 'UPS Respaldo de Energía 650VA', 2.000, 62.50, 125.00),
((SELECT id FROM notas_recibo WHERE valery_uid = 'VAL-RC-001049'), 'REG-VOLT-8T', 'Regulador de Voltaje 8 Tomas', 1.000, 22.00, 22.00),

((SELECT id FROM notas_recibo WHERE valery_uid = 'VAL-RC-001050'), 'MOU-LOG-M185', 'Mouse Inalámbrico Logitech M185', 3.000, 15.00, 45.00),
((SELECT id FROM notas_recibo WHERE valery_uid = 'VAL-RC-001050'), 'TEC-USB-EST', 'Teclado USB Estándar Español', 3.000, 12.00, 36.00);

INSERT INTO sync_logs (estado, recibidos, insertados, actualizados, mensaje)
VALUES ('OK', 6, 6, 0, 'Carga inicial de datos de prueba');
