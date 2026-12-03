-- ============================================================================
-- Portal Operativo y de Producción — Grupo LG SRL
-- Esquema relacional MySQL 8.0 / MariaDB 10.4+
-- Alcance: Exclusivamente operativo y de producción (sin datos financieros)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Usuarios (sin registro público; gestionados únicamente por rol admin)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuarios (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre_completo VARCHAR(150) NOT NULL,
    usuario VARCHAR(60) NOT NULL,
    email VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('admin', 'supervisor', 'operador', 'visualizador') NOT NULL DEFAULT 'visualizador',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    ultimo_acceso DATETIME NULL,
    creado_por BIGINT UNSIGNED NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_usuarios_usuario (usuario),
    UNIQUE KEY uk_usuarios_email (email),
    KEY idx_usuarios_rol_activo (rol, activo),
    CONSTRAINT fk_usuarios_creado_por
        FOREIGN KEY (creado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Proyectos operativos (estado modificable únicamente por rol admin)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS proyectos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    codigo VARCHAR(40) NOT NULL,
    ubicacion VARCHAR(150) NOT NULL,
    estado ENUM('activo', 'pendiente', 'pausado', 'cerrado') NOT NULL DEFAULT 'pendiente',
    fecha_inicio DATE NULL,
    fecha_fin_estimada DATE NULL,
    creado_por BIGINT UNSIGNED NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_proyectos_codigo (codigo),
    KEY idx_proyectos_estado (estado),
    CONSTRAINT fk_proyectos_creado_por
        FOREIGN KEY (creado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Asignación de usuarios (supervisor/operador) a proyectos permitidos
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuario_proyectos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    proyecto_id BIGINT UNSIGNED NOT NULL,
    asignado_por BIGINT UNSIGNED NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_usuario_proyecto (usuario_id, proyecto_id),
    KEY idx_up_proyecto (proyecto_id),
    CONSTRAINT fk_up_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_up_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_up_asignado_por
        FOREIGN KEY (asignado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Catálogo de equipos y maquinaria
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS equipos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT UNSIGNED NULL,
    codigo_interno VARCHAR(50) NOT NULL,
    nombre_modelo VARCHAR(150) NOT NULL,
    tipo_equipo ENUM('maquinaria_pesada', 'transporte', 'chancado', 'auxiliar') NOT NULL,
    requiere_telemetria TINYINT(1) NOT NULL DEFAULT 0,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_equipos_codigo_interno (codigo_interno),
    KEY idx_equipos_proyecto_activo (proyecto_id, activo),
    KEY idx_equipos_tipo (tipo_equipo),
    CONSTRAINT fk_equipos_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Cargas opcionales de telemetría (.csv / .xlsx)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cargas_telemetria (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT UNSIGNED NOT NULL,
    equipo_id BIGINT UNSIGNED NOT NULL,
    nombre_archivo VARCHAR(255) NOT NULL,
    extension_archivo ENUM('csv', 'xlsx') NOT NULL,
    ruta_archivo VARCHAR(255) NOT NULL,
    tamano_bytes INT UNSIGNED NOT NULL DEFAULT 0,
    fecha_carga DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    subido_por BIGINT UNSIGNED NOT NULL,
    estado_procesamiento ENUM('pendiente', 'procesado', 'con_advertencias', 'error') NOT NULL DEFAULT 'pendiente',
    resumen_procesamiento TEXT NULL,
    KEY idx_ct_proyecto_equipo (proyecto_id, equipo_id),
    KEY idx_ct_fecha (fecha_carga),
    CONSTRAINT fk_ct_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_ct_equipo
        FOREIGN KEY (equipo_id) REFERENCES equipos(id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_ct_subido_por
        FOREIGN KEY (subido_por) REFERENCES usuarios(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Registros parseados de telemetría (opcional al procesar CSV/XLSX)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS telemetria_registros (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    carga_id BIGINT UNSIGNED NOT NULL,
    fecha_hora DATETIME NULL,
    variable_nombre VARCHAR(80) NOT NULL,
    valor_numerico DECIMAL(14, 4) NULL,
    valor_texto VARCHAR(255) NULL,
    KEY idx_tr_carga_var (carga_id, variable_nombre),
    KEY idx_tr_fecha_hora (fecha_hora),
    CONSTRAINT fk_tr_carga
        FOREIGN KEY (carga_id) REFERENCES cargas_telemetria(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Reportes diarios de producción y operación
--    archivo_telemetria_id es NULLABLE: el ingreso manual funciona siempre
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS reportes_produccion (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT UNSIGNED NOT NULL,
    equipo_id BIGINT UNSIGNED NOT NULL,
    fecha_reporte DATE NOT NULL,
    turno VARCHAR(40) NOT NULL DEFAULT 'Dia',
    ciclo_semana VARCHAR(40) NULL,
    horometro_inicial DECIMAL(12, 2) NULL,
    horometro_final DECIMAL(12, 2) NULL,
    horas_operacion DECIMAL(8, 2) NULL,
    kilometraje_inicial DECIMAL(12, 2) NULL,
    kilometraje_final DECIMAL(12, 2) NULL,
    observaciones_operativas TEXT NULL,
    observaciones_mecanicas TEXT NULL,
    viajes INT UNSIGNED NULL,
    toneladas_abastecidas DECIMAL(12, 3) NULL,
    unidad_produccion ENUM('toneladas', 'm3') NOT NULL DEFAULT 'toneladas',
    tipo_lumina VARCHAR(120) NULL,
    porcentaje_humedad DECIMAL(5, 2) NULL,
    campos_extra JSON NULL,
    archivo_telemetria_id BIGINT UNSIGNED NULL,
    registrado_por BIGINT UNSIGNED NOT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_rp_proyecto_fecha (proyecto_id, fecha_reporte),
    KEY idx_rp_equipo_fecha (equipo_id, fecha_reporte),
    KEY idx_rp_ciclo (ciclo_semana),
    KEY idx_rp_fecha (fecha_reporte),
    CONSTRAINT fk_rp_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_rp_equipo
        FOREIGN KEY (equipo_id) REFERENCES equipos(id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_rp_telemetria
        FOREIGN KEY (archivo_telemetria_id) REFERENCES cargas_telemetria(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_rp_registrado_por
        FOREIGN KEY (registrado_por) REFERENCES usuarios(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
