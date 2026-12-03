-- ============================================================================
-- Datos iniciales de desarrollo/prueba — Portal Operativo Grupo LG SRL
-- IMPORTANTE: Cambiar la contraseña inicial del administrador al ingresar.
-- Contraseña temporal inicial de desarrollo: AdminLGSRL2026!
-- ============================================================================

SET NAMES utf8mb4;

INSERT INTO usuarios (nombre_completo, usuario, email, password_hash, rol, activo)
VALUES (
    'Administrador General LG SRL',
    'admin',
    'admin@grupolgsrl.com',
    '$2y$10$R46ajBCrsCYHKPrngxm5lOyQ/6x3PAySdwL4BO7.K1wuzRy1cCY/6',
    'admin',
    1
)
ON DUPLICATE KEY UPDATE nombre_completo = VALUES(nombre_completo);

-- Proyectos de referencia operativos
INSERT INTO proyectos (nombre, codigo, ubicacion, estado, fecha_inicio, creado_por)
SELECT 'Cantera El Pajonal', 'PRJ-PAJONAL', 'Rioja - San Martín', 'activo', '2026-01-15', u.id
FROM usuarios u WHERE u.usuario = 'admin'
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre);

INSERT INTO proyectos (nombre, codigo, ubicacion, estado, fecha_inicio, creado_por)
SELECT 'Rioja', 'PRJ-RIOJA', 'Rioja - San Martín', 'activo', '2026-02-01', u.id
FROM usuarios u WHERE u.usuario = 'admin'
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre);

INSERT INTO proyectos (nombre, codigo, ubicacion, estado, fecha_inicio, creado_por)
SELECT 'Goldfields', 'PRJ-GOLDFIELDS', 'Cajamarca', 'pendiente', NULL, u.id
FROM usuarios u WHERE u.usuario = 'admin'
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre);

INSERT INTO proyectos (nombre, codigo, ubicacion, estado, fecha_inicio, creado_por)
SELECT 'Minera Coimolache', 'PRJ-COIMOLACHE', 'Cajamarca', 'pendiente', NULL, u.id
FROM usuarios u WHERE u.usuario = 'admin'
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre);

-- Catálogo inicial de equipos (maquinaria_pesada, transporte, chancado, auxiliar)
INSERT INTO equipos (proyecto_id, codigo_interno, nombre_modelo, tipo_equipo, requiere_telemetria, activo)
VALUES
    ((SELECT id FROM proyectos WHERE codigo = 'PRJ-PAJONAL' LIMIT 1), 'TR-D8T-01', 'Tractor D8T', 'maquinaria_pesada', 0, 1),
    ((SELECT id FROM proyectos WHERE codigo = 'PRJ-PAJONAL' LIMIT 1), 'EX-326-01', 'Excavadora 326', 'maquinaria_pesada', 0, 1),
    ((SELECT id FROM proyectos WHERE codigo = 'PRJ-RIOJA'   LIMIT 1), 'EX-336-01', 'Excavadora 336', 'maquinaria_pesada', 0, 1),
    ((SELECT id FROM proyectos WHERE codigo = 'PRJ-RIOJA'   LIMIT 1), 'RD-18T-01', 'Rodillo 18T', 'maquinaria_pesada', 0, 1),
    ((SELECT id FROM proyectos WHERE codigo = 'PRJ-PAJONAL' LIMIT 1), 'CF-966L-01', 'Cargador Frontal 966L', 'maquinaria_pesada', 0, 1),
    ((SELECT id FROM proyectos WHERE codigo = 'PRJ-PAJONAL' LIMIT 1), 'MN-12M-01', 'Motoniveladora 12M', 'maquinaria_pesada', 0, 1),
    ((SELECT id FROM proyectos WHERE codigo = 'PRJ-PAJONAL' LIMIT 1), 'CH-LT106-01', 'Chancadora METSO / LT106', 'chancado', 0, 1),
    ((SELECT id FROM proyectos WHERE codigo = 'PRJ-RIOJA'   LIMIT 1), 'CS-VLV-01', 'Cisterna Volvo', 'transporte', 0, 1),
    ((SELECT id FROM proyectos WHERE codigo = 'PRJ-PAJONAL' LIMIT 1), 'VQ-ARC-01', 'Volquete Arocs / Mercedes', 'transporte', 0, 1),
    ((SELECT id FROM proyectos WHERE codigo = 'PRJ-RIOJA'   LIMIT 1), 'CM-HLX-01', 'Camioneta Hilux', 'transporte', 0, 1),
    ((SELECT id FROM proyectos WHERE codigo = 'PRJ-PAJONAL' LIMIT 1), 'GE-AUX-01', 'Grupo Electrógeno', 'auxiliar', 0, 1),
    ((SELECT id FROM proyectos WHERE codigo = 'PRJ-RIOJA'   LIMIT 1), 'CP-AUX-01', 'Compresora', 'auxiliar', 0, 1)
ON DUPLICATE KEY UPDATE nombre_modelo = VALUES(nombre_modelo);
