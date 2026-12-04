<?php

declare(strict_types=1);

namespace App\Reports;

use App\Auth\Roles;
use App\Telemetry\TelemetryService;
use PDO;
use Throwable;

/**
 * Servicio operativo de reportes diarios de producción y maquinaria.
 * Garantiza guardado manual siempre y procesa telemetría .csv/.xlsx de forma opcional.
 */
final class ReportService
{
    public const PRODUCTION_UNITS = ['toneladas', 'm3'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly ?TelemetryService $telemetry = null
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function activeProjectsForUser(array $user): array
    {
        if ($user['rol'] === Roles::ADMIN) {
            return $this->pdo->query(
                "SELECT id, codigo, nombre, ubicacion, estado
                 FROM proyectos
                 WHERE estado = 'activo'
                 ORDER BY nombre ASC"
            )->fetchAll();
        }

        $stmt = $this->pdo->prepare(
            "SELECT p.id, p.codigo, p.nombre, p.ubicacion, p.estado
             FROM proyectos p
             INNER JOIN usuario_proyectos up ON up.proyecto_id = p.id
             WHERE up.usuario_id = :uid AND p.estado = 'activo'
             ORDER BY p.nombre ASC"
        );
        $stmt->execute([':uid' => (int) $user['id']]);
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function accessibleProjectsForUser(array $user): array
    {
        if ($user['rol'] === Roles::ADMIN || $user['rol'] === Roles::VISUALIZADOR) {
            return $this->pdo->query(
                'SELECT id, codigo, nombre, ubicacion, estado FROM proyectos ORDER BY nombre ASC'
            )->fetchAll();
        }

        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.codigo, p.nombre, p.ubicacion, p.estado
             FROM proyectos p
             INNER JOIN usuario_proyectos up ON up.proyecto_id = p.id
             WHERE up.usuario_id = :uid
             ORDER BY p.nombre ASC'
        );
        $stmt->execute([':uid' => (int) $user['id']]);
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function activeEquipment(): array
    {
        return $this->pdo->query(
            'SELECT id, proyecto_id, codigo_interno, nombre_modelo, tipo_equipo, requiere_telemetria
             FROM equipos
             WHERE activo = 1
             ORDER BY codigo_interno ASC'
        )->fetchAll();
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed>|null $fileEntry
     * @param array<string, mixed> $user
     * @return array{ok: bool, message: string, id?: int}
     */
    public function createDailyReport(array $post, ?array $fileEntry, array $user): array
    {
        $proyectoId = (int) ($post['proyecto_id'] ?? 0);
        $equipoId = (int) ($post['equipo_id'] ?? 0);
        $fechaReporte = trim((string) ($post['fecha_reporte'] ?? ''));
        $turno = trim((string) ($post['turno'] ?? 'Dia'));
        $cicloSemana = trim((string) ($post['ciclo_semana'] ?? ''));

        if ($proyectoId <= 0 || $equipoId <= 0 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaReporte) !== 1) {
            return ['ok' => false, 'message' => 'Selecciona proyecto, equipo y una fecha válida de reporte.'];
        }

        if ($turno === '') {
            $turno = 'Dia';
        }

        // Validar proyecto activo y autorizado para el usuario
        $allowedProjects = $this->activeProjectsForUser($user);
        $allowedProjectIds = array_map(static fn (array $p): int => (int) $p['id'], $allowedProjects);
        if (!in_array($proyectoId, $allowedProjectIds, true)) {
            return ['ok' => false, 'message' => 'Solo puedes registrar reportes en proyectos activos asignados a tu cuenta.'];
        }

        // Validar equipo activo y compatible con el proyecto
        $eqStmt = $this->pdo->prepare('SELECT id, proyecto_id, activo FROM equipos WHERE id = :id LIMIT 1');
        $eqStmt->execute([':id' => $equipoId]);
        $equipment = $eqStmt->fetch();
        if (!$equipment || (int) $equipment['activo'] !== 1) {
            return ['ok' => false, 'message' => 'El equipo seleccionado no existe o está inactivo.'];
        }
        if ($equipment['proyecto_id'] !== null && (int) $equipment['proyecto_id'] !== $proyectoId) {
            return ['ok' => false, 'message' => 'El equipo seleccionado pertenece a otro proyecto.'];
        }

        // Parseo de campos manuales (todos configurables / nulos si no aplican)
        $hmIni = $this->toNullableFloat($post['horometro_inicial'] ?? null);
        $hmFin = $this->toNullableFloat($post['horometro_final'] ?? null);
        $horasOp = $this->toNullableFloat($post['horas_operacion'] ?? null);
        $kmIni = $this->toNullableFloat($post['kilometraje_inicial'] ?? null);
        $kmFin = $this->toNullableFloat($post['kilometraje_final'] ?? null);
        $obsOp = $this->toNullableText($post['observaciones_operativas'] ?? null);
        $obsMec = $this->toNullableText($post['observaciones_mecanicas'] ?? null);
        $viajes = $this->toNullableInt($post['viajes'] ?? null);
        $toneladas = $this->toNullableFloat($post['toneladas_abastecidas'] ?? null);
        $unidad = trim((string) ($post['unidad_produccion'] ?? 'toneladas'));
        $tipoLumina = $this->toNullableText($post['tipo_lumina'] ?? null);
        $humedad = $this->toNullableFloat($post['porcentaje_humedad'] ?? null);
        $camposExtraJson = $this->buildExtraFieldsJson($post);

        if (!in_array($unidad, self::PRODUCTION_UNITS, true)) {
            $unidad = 'toneladas';
        }
        if ($hmIni !== null && $hmFin !== null && $hmFin < $hmIni) {
            return ['ok' => false, 'message' => 'El horómetro final no puede ser menor al horómetro inicial.'];
        }
        if ($kmIni !== null && $kmFin !== null && $kmFin < $kmIni) {
            return ['ok' => false, 'message' => 'El kilometraje final no puede ser menor al kilometraje inicial.'];
        }
        if ($horasOp !== null && $horasOp < 0) {
            return ['ok' => false, 'message' => 'Las horas de operación no pueden ser negativas.'];
        }
        if ($viajes !== null && $viajes < 0) {
            return ['ok' => false, 'message' => 'El número de viajes no puede ser negativo.'];
        }
        if ($toneladas !== null && $toneladas < 0) {
            return ['ok' => false, 'message' => 'Las toneladas o volumen no pueden ser negativos.'];
        }
        if ($humedad !== null && ($humedad < 0 || $humedad > 100)) {
            return ['ok' => false, 'message' => 'El porcentaje de humedad debe estar entre 0 y 100.'];
        }

        if ($cicloSemana === '') {
            $ts = strtotime($fechaReporte);
            $cicloSemana = $ts !== false ? date('Y', $ts) . '-S' . date('W', $ts) : null;
        }

        $hasFile = is_array($fileEntry)
            && isset($fileEntry['error'])
            && (int) $fileEntry['error'] !== UPLOAD_ERR_NO_FILE;

        try {
            $this->pdo->beginTransaction();

            $archivoTelemetriaId = null;
            if ($hasFile) {
                $telemetryService = $this->telemetry ?? new TelemetryService($this->pdo);
                $telRes = $telemetryService->storeAndPersist(
                    $fileEntry,
                    $proyectoId,
                    $equipoId,
                    (int) $user['id']
                );

                if (!$telRes['ok']) {
                    if ($this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    return ['ok' => false, 'message' => $telRes['message']];
                }

                $archivoTelemetriaId = (int) ($telRes['carga_id'] ?? 0);
                $summary = $telRes['summary'] ?? [];

                // Prellenar solo si el operador dejó el campo manual vacío (sin sobrescribir ingreso manual)
                if ($hmIni === null && isset($summary['horometro_inicial']) && $summary['horometro_inicial'] !== null) {
                    $hmIni = (float) $summary['horometro_inicial'];
                }
                if ($hmFin === null && isset($summary['horometro_final']) && $summary['horometro_final'] !== null) {
                    $hmFin = (float) $summary['horometro_final'];
                }
                if ($horasOp === null && isset($summary['horas_operacion']) && $summary['horas_operacion'] !== null) {
                    $horasOp = (float) $summary['horas_operacion'];
                }
                if ($viajes === null && isset($summary['viajes']) && $summary['viajes'] !== null) {
                    $viajes = (int) $summary['viajes'];
                }
                if ($toneladas === null && isset($summary['toneladas_abastecidas']) && $summary['toneladas_abastecidas'] !== null) {
                    $toneladas = (float) $summary['toneladas_abastecidas'];
                }
                if ($humedad === null && isset($summary['porcentaje_humedad']) && $summary['porcentaje_humedad'] !== null) {
                    $humedad = (float) $summary['porcentaje_humedad'];
                }
            }

            if ($horasOp === null && $hmIni !== null && $hmFin !== null && $hmFin >= $hmIni) {
                $horasOp = round($hmFin - $hmIni, 2);
            }

            $stmt = $this->pdo->prepare(
                'INSERT INTO reportes_produccion (
                    proyecto_id, equipo_id, fecha_reporte, turno, ciclo_semana,
                    horometro_inicial, horometro_final, horas_operacion,
                    kilometraje_inicial, kilometraje_final,
                    observaciones_operativas, observaciones_mecanicas,
                    viajes, toneladas_abastecidas, unidad_produccion,
                    tipo_lumina, porcentaje_humedad, campos_extra,
                    archivo_telemetria_id, registrado_por
                ) VALUES (
                    :pid, :eid, :fecha, :turno, :ciclo,
                    :hm_ini, :hm_fin, :horas_op,
                    :km_ini, :km_fin,
                    :obs_op, :obs_mec,
                    :viajes, :toneladas, :unidad,
                    :lumina, :humedad, :extra,
                    :tel_id, :reg_por
                )'
            );

            $stmt->execute([
                ':pid' => $proyectoId,
                ':eid' => $equipoId,
                ':fecha' => $fechaReporte,
                ':turno' => $turno,
                ':ciclo' => $cicloSemana !== '' ? $cicloSemana : null,
                ':hm_ini' => $hmIni,
                ':hm_fin' => $hmFin,
                ':horas_op' => $horasOp,
                ':km_ini' => $kmIni,
                ':km_fin' => $kmFin,
                ':obs_op' => $obsOp,
                ':obs_mec' => $obsMec,
                ':viajes' => $viajes,
                ':toneladas' => $toneladas,
                ':unidad' => $unidad,
                ':lumina' => $tipoLumina,
                ':humedad' => $humedad,
                ':extra' => $camposExtraJson,
                ':tel_id' => $archivoTelemetriaId > 0 ? $archivoTelemetriaId : null,
                ':reg_por' => (int) $user['id'],
            ]);

            $newId = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();

            $msg = $archivoTelemetriaId !== null
                ? 'Reporte diario guardado con telemetría adjunta.'
                : 'Reporte diario manual guardado correctamente.';

            return ['ok' => true, 'message' => $msg, 'id' => $newId];
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'message' => 'No se pudo guardar el reporte diario.'];
        }
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    public function listReports(array $user, array $filters = []): array
    {
        $sql = 'SELECT r.id, r.fecha_reporte, r.turno, r.ciclo_semana, r.horas_operacion,
                       r.viajes, r.toneladas_abastecidas, r.unidad_produccion,
                       r.tipo_lumina, r.porcentaje_humedad, r.archivo_telemetria_id,
                       p.nombre AS proyecto_nombre, p.codigo AS proyecto_codigo,
                       e.codigo_interno AS equipo_codigo, e.nombre_modelo AS equipo_modelo,
                       u.nombre_completo AS registrador,
                       ct.nombre_archivo AS telemetria_archivo
                FROM reportes_produccion r
                INNER JOIN proyectos p ON p.id = r.proyecto_id
                INNER JOIN equipos e ON e.id = r.equipo_id
                INNER JOIN usuarios u ON u.id = r.registrado_por
                LEFT JOIN cargas_telemetria ct ON ct.id = r.archivo_telemetria_id
                WHERE 1 = 1';

        $params = [];

        if ($user['rol'] !== Roles::ADMIN && $user['rol'] !== Roles::VISUALIZADOR) {
            $sql .= ' AND EXISTS (
                SELECT 1 FROM usuario_proyectos up
                WHERE up.proyecto_id = r.proyecto_id AND up.usuario_id = :scope_uid
            )';
            $params[':scope_uid'] = (int) $user['id'];
        }

        if (!empty($filters['proyecto_id'])) {
            $sql .= ' AND r.proyecto_id = :f_pid';
            $params[':f_pid'] = (int) $filters['proyecto_id'];
        }
        if (!empty($filters['equipo_id'])) {
            $sql .= ' AND r.equipo_id = :f_eid';
            $params[':f_eid'] = (int) $filters['equipo_id'];
        }
        if (!empty($filters['desde']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['desde']) === 1) {
            $sql .= ' AND r.fecha_reporte >= :f_desde';
            $params[':f_desde'] = (string) $filters['desde'];
        }
        if (!empty($filters['hasta']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['hasta']) === 1) {
            $sql .= ' AND r.fecha_reporte <= :f_hasta';
            $params[':f_hasta'] = (string) $filters['hasta'];
        }
        if (($filters['origen'] ?? '') === 'manual') {
            $sql .= ' AND r.archivo_telemetria_id IS NULL';
        } elseif (($filters['origen'] ?? '') === 'telemetria') {
            $sql .= ' AND r.archivo_telemetria_id IS NOT NULL';
        }

        $sql .= ' ORDER BY r.fecha_reporte DESC, r.id DESC LIMIT 200';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function findReportForUser(int $id, array $user): ?array
    {
        $sql = 'SELECT r.*,
                       p.nombre AS proyecto_nombre, p.codigo AS proyecto_codigo, p.ubicacion AS proyecto_ubicacion,
                       e.codigo_interno AS equipo_codigo, e.nombre_modelo AS equipo_modelo, e.tipo_equipo,
                       u.nombre_completo AS registrador,
                       ct.nombre_archivo AS telemetria_archivo, ct.extension_archivo AS telemetria_ext,
                       ct.estado_procesamiento AS telemetria_estado, ct.resumen_procesamiento AS telemetria_resumen,
                       ct.fecha_carga AS telemetria_fecha
                FROM reportes_produccion r
                INNER JOIN proyectos p ON p.id = r.proyecto_id
                INNER JOIN equipos e ON e.id = r.equipo_id
                INNER JOIN usuarios u ON u.id = r.registrado_por
                LEFT JOIN cargas_telemetria ct ON ct.id = r.archivo_telemetria_id
                WHERE r.id = :id';

        $params = [':id' => $id];
        if ($user['rol'] !== Roles::ADMIN && $user['rol'] !== Roles::VISUALIZADOR) {
            $sql .= ' AND EXISTS (
                SELECT 1 FROM usuario_proyectos up
                WHERE up.proyecto_id = r.proyecto_id AND up.usuario_id = :scope_uid
            )';
            $params[':scope_uid'] = (int) $user['id'];
        }
        $sql .= ' LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $report = $stmt->fetch();
        if (!$report) {
            return null;
        }

        $report['campos_extra_decoded'] = [];
        if (!empty($report['campos_extra'])) {
            $decoded = json_decode((string) $report['campos_extra'], true);
            if (is_array($decoded)) {
                $report['campos_extra_decoded'] = $decoded;
            }
        }

        $report['telemetria_registros'] = [];
        if (!empty($report['archivo_telemetria_id'])) {
            $tStmt = $this->pdo->prepare(
                'SELECT fecha_hora, variable_nombre, valor_numerico, valor_texto
                 FROM telemetria_registros
                 WHERE carga_id = :cid
                 ORDER BY id ASC
                 LIMIT 200'
            );
            $tStmt->execute([':cid' => (int) $report['archivo_telemetria_id']]);
            $report['telemetria_registros'] = $tStmt->fetchAll();
        }

        return $report;
    }

    private function toNullableFloat(mixed $raw): ?float
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '') {
            return null;
        }
        $norm = str_replace(',', '.', $val);
        return is_numeric($norm) ? (float) $norm : null;
    }

    private function toNullableInt(mixed $raw): ?int
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '' || !is_numeric($val)) {
            return null;
        }
        return (int) $val;
    }

    private function toNullableText(mixed $raw): ?string
    {
        $val = trim((string) ($raw ?? ''));
        return $val !== '' ? $val : null;
    }

    /** @param array<string, mixed> $post */
    private function buildExtraFieldsJson(array $post): ?string
    {
        $keys = $post['extra_key'] ?? [];
        $vals = $post['extra_val'] ?? [];
        if (!is_array($keys) || !is_array($vals)) {
            return null;
        }

        $map = [];
        foreach ($keys as $i => $rawKey) {
            $k = trim((string) $rawKey);
            $v = trim((string) ($vals[$i] ?? ''));
            if ($k !== '' && $v !== '') {
                $map[$k] = $v;
            }
        }

        if ($map === []) {
            return null;
        }

        $json = json_encode($map, JSON_UNESCAPED_UNICODE);
        return $json !== false ? $json : null;
    }
}
