<?php

declare(strict_types=1);

namespace App\Analytics;

use App\Auth\Roles;
use DateInterval;
use DateTimeImmutable;
use PDO;

/**
 * Analítica operativa y comparativas por día, ciclo (2–3 semanas) y mes.
 * Alcance estrictamente operativo/producción (sin datos contables ni financieros).
 */
final class DashboardService
{
    public const VALID_PROJECT_STATES = ['activo', 'pendiente', 'pausado', 'cerrado'];
    public const VALID_PERIOD_MODES = ['ciclo_14', 'ciclo_21', 'mes', 'personalizado'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getAnalytics(array $user, array $filters = [], ?string $referenceToday = null): array
    {
        $estadoFilter = trim((string) ($filters['estado'] ?? ''));
        if (!in_array($estadoFilter, self::VALID_PROJECT_STATES, true)) {
            $estadoFilter = '';
        }

        $proyectoId = (int) ($filters['proyecto_id'] ?? 0);
        $equipoId = (int) ($filters['equipo_id'] ?? 0);

        $period = $this->resolvePeriods($filters, $referenceToday);
        $accessibleProjects = $this->accessibleProjects($user, $estadoFilter);
        $accessibleEquipment = $this->accessibleEquipment($user, $proyectoId > 0 ? $proyectoId : null);
        $projectStatusCounts = $this->projectStatusCounts($user);

        $currentRows = $this->fetchReportRows(
            $user,
            $period['desde'],
            $period['hasta'],
            $estadoFilter,
            $proyectoId,
            $equipoId
        );
        $previousRows = $this->fetchReportRows(
            $user,
            $period['prev_desde'],
            $period['prev_hasta'],
            $estadoFilter,
            $proyectoId,
            $equipoId
        );

        $currentTotals = $this->summarizePeriod($currentRows, $period['days_count']);
        $previousTotals = $this->summarizePeriod($previousRows, $period['prev_days_count']);
        $deltas = $this->computeDeltas($currentTotals, $previousTotals);

        $dailySeries = $this->buildDailySeries($currentRows, $period['desde'], $period['hasta']);
        $cyclesSeries = $this->buildCyclesSeries($currentRows);
        $equipmentBreakdown = $this->buildEquipmentBreakdown($currentRows);

        return [
            'period' => $period,
            'filters' => [
                'estado' => $estadoFilter,
                'proyecto_id' => $proyectoId,
                'equipo_id' => $equipoId,
            ],
            'projects' => $accessibleProjects,
            'equipment' => $accessibleEquipment,
            'project_status_counts' => $projectStatusCounts,
            'current_totals' => $currentTotals,
            'previous_totals' => $previousTotals,
            'deltas' => $deltas,
            'daily_series' => $dailySeries,
            'cycles_series' => $cyclesSeries,
            'equipment_breakdown' => $equipmentBreakdown,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{
     *   mode: string,
     *   label: string,
     *   prev_label: string,
     *   desde: string,
     *   hasta: string,
     *   days_count: int,
     *   prev_desde: string,
     *   prev_hasta: string,
     *   prev_days_count: int
     * }
     */
    private function resolvePeriods(array $filters, ?string $referenceToday = null): array
    {
        $todayStr = ($referenceToday !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $referenceToday) === 1)
            ? $referenceToday
            : date('Y-m-d');
        $today = new DateTimeImmutable($todayStr);

        $mode = trim((string) ($filters['periodo'] ?? 'ciclo_21'));
        if (!in_array($mode, self::VALID_PERIOD_MODES, true)) {
            $mode = 'ciclo_21';
        }

        $rawDesde = trim((string) ($filters['desde'] ?? ''));
        $rawHasta = trim((string) ($filters['hasta'] ?? ''));

        if ($mode === 'mes') {
            $baseMonth = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDesde) === 1
                ? new DateTimeImmutable($rawDesde)
                : $today;

            $start = $baseMonth->modify('first day of this month');
            $end = $baseMonth->modify('last day of this month');
            $prevStart = $start->modify('first day of previous month');
            $prevEnd = $start->modify('last day of previous month');

            return [
                'mode' => 'mes',
                'label' => 'Mes ' . $start->format('Y-m'),
                'prev_label' => 'Mes ' . $prevStart->format('Y-m'),
                'desde' => $start->format('Y-m-d'),
                'hasta' => $end->format('Y-m-d'),
                'days_count' => (int) $start->diff($end)->days + 1,
                'prev_desde' => $prevStart->format('Y-m-d'),
                'prev_hasta' => $prevEnd->format('Y-m-d'),
                'prev_days_count' => (int) $prevStart->diff($prevEnd)->days + 1,
            ];
        }

        if ($mode === 'personalizado'
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDesde) === 1
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawHasta) === 1
        ) {
            $start = new DateTimeImmutable($rawDesde);
            $end = new DateTimeImmutable($rawHasta);
            if ($end < $start) {
                [$start, $end] = [$end, $start];
            }
        } else {
            $spanDays = ($mode === 'ciclo_14') ? 14 : 21;
            $end = $today;
            $start = $end->sub(new DateInterval('P' . ($spanDays - 1) . 'D'));
            if ($mode !== 'ciclo_14') {
                $mode = 'ciclo_21';
            }
        }

        $daysCount = (int) $start->diff($end)->days + 1;
        $prevEnd = $start->sub(new DateInterval('P1D'));
        $prevStart = $prevEnd->sub(new DateInterval('P' . ($daysCount - 1) . 'D'));

        $label = match ($mode) {
            'ciclo_14' => 'Ciclo 14 días',
            'ciclo_21' => 'Ciclo 21 días',
            default => 'Periodo (' . $daysCount . ' días)',
        };

        return [
            'mode' => $mode,
            'label' => $label,
            'prev_label' => 'Periodo previo (' . $daysCount . ' días)',
            'desde' => $start->format('Y-m-d'),
            'hasta' => $end->format('Y-m-d'),
            'days_count' => $daysCount,
            'prev_desde' => $prevStart->format('Y-m-d'),
            'prev_hasta' => $prevEnd->format('Y-m-d'),
            'prev_days_count' => $daysCount,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function accessibleProjects(array $user, string $estadoFilter): array
    {
        $sql = 'SELECT p.id, p.codigo, p.nombre, p.ubicacion, p.estado
                FROM proyectos p
                WHERE 1 = 1';
        $params = [];

        if ($user['rol'] !== Roles::ADMIN && $user['rol'] !== Roles::VISUALIZADOR) {
            $sql .= ' AND EXISTS (
                SELECT 1 FROM usuario_proyectos up
                WHERE up.proyecto_id = p.id AND up.usuario_id = :uid
            )';
            $params[':uid'] = (int) $user['id'];
        }

        if ($estadoFilter !== '') {
            $sql .= ' AND p.estado = :estado';
            $params[':estado'] = $estadoFilter;
        }

        $sql .= ' ORDER BY p.nombre ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    private function accessibleEquipment(array $user, ?int $proyectoId): array
    {
        $sql = 'SELECT e.id, e.proyecto_id, e.codigo_interno, e.nombre_modelo, e.tipo_equipo
                FROM equipos e
                WHERE e.activo = 1';
        $params = [];

        if ($proyectoId !== null && $proyectoId > 0) {
            $sql .= ' AND (e.proyecto_id = :pid OR e.proyecto_id IS NULL)';
            $params[':pid'] = $proyectoId;
        } elseif ($user['rol'] !== Roles::ADMIN && $user['rol'] !== Roles::VISUALIZADOR) {
            $sql .= ' AND (e.proyecto_id IS NULL OR EXISTS (
                SELECT 1 FROM usuario_proyectos up
                WHERE up.proyecto_id = e.proyecto_id AND up.usuario_id = :uid
            ))';
            $params[':uid'] = (int) $user['id'];
        }

        $sql .= ' ORDER BY e.codigo_interno ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return array<string, int> */
    private function projectStatusCounts(array $user): array
    {
        $counts = [
            'activo' => 0,
            'pendiente' => 0,
            'pausado' => 0,
            'cerrado' => 0,
            'total' => 0,
        ];

        $sql = 'SELECT p.estado, COUNT(*) AS total FROM proyectos p WHERE 1 = 1';
        $params = [];
        if ($user['rol'] !== Roles::ADMIN && $user['rol'] !== Roles::VISUALIZADOR) {
            $sql .= ' AND EXISTS (
                SELECT 1 FROM usuario_proyectos up
                WHERE up.proyecto_id = p.id AND up.usuario_id = :uid
            )';
            $params[':uid'] = (int) $user['id'];
        }
        $sql .= ' GROUP BY p.estado';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $row) {
            $st = (string) $row['estado'];
            $n = (int) $row['total'];
            if (array_key_exists($st, $counts)) {
                $counts[$st] = $n;
            }
            $counts['total'] += $n;
        }

        return $counts;
    }

    /** @return list<array<string, mixed>> */
    private function fetchReportRows(
        array $user,
        string $desde,
        string $hasta,
        string $estadoFilter,
        int $proyectoId,
        int $equipoId
    ): array {
        $sql = 'SELECT r.id, r.proyecto_id, r.equipo_id, r.fecha_reporte, r.ciclo_semana,
                       r.horas_operacion, r.viajes, r.toneladas_abastecidas, r.porcentaje_humedad,
                       r.archivo_telemetria_id,
                       p.nombre AS proyecto_nombre, p.estado AS proyecto_estado,
                       e.codigo_interno, e.nombre_modelo, e.tipo_equipo
                FROM reportes_produccion r
                INNER JOIN proyectos p ON p.id = r.proyecto_id
                INNER JOIN equipos e ON e.id = r.equipo_id
                WHERE r.fecha_reporte >= :desde AND r.fecha_reporte <= :hasta';

        $params = [
            ':desde' => $desde,
            ':hasta' => $hasta,
        ];

        if ($user['rol'] !== Roles::ADMIN && $user['rol'] !== Roles::VISUALIZADOR) {
            $sql .= ' AND EXISTS (
                SELECT 1 FROM usuario_proyectos up
                WHERE up.proyecto_id = r.proyecto_id AND up.usuario_id = :uid
            )';
            $params[':uid'] = (int) $user['id'];
        }

        if ($estadoFilter !== '') {
            $sql .= ' AND p.estado = :estado';
            $params[':estado'] = $estadoFilter;
        }
        if ($proyectoId > 0) {
            $sql .= ' AND r.proyecto_id = :pid';
            $params[':pid'] = $proyectoId;
        }
        if ($equipoId > 0) {
            $sql .= ' AND r.equipo_id = :eid';
            $params[':eid'] = $equipoId;
        }

        $sql .= ' ORDER BY r.fecha_reporte ASC, r.id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, mixed>
     */
    private function summarizePeriod(array $rows, int $daysCount): array
    {
        $safeDays = max(1, $daysCount);
        $viajes = 0;
        $toneladas = 0.0;
        $horas = 0.0;
        $humedades = [];
        $manualCount = 0;
        $telemetriaCount = 0;

        foreach ($rows as $row) {
            $viajes += (int) ($row['viajes'] ?? 0);
            $toneladas += (float) ($row['toneladas_abastecidas'] ?? 0.0);
            $horas += (float) ($row['horas_operacion'] ?? 0.0);

            if ($row['porcentaje_humedad'] !== null && $row['porcentaje_humedad'] !== '') {
                $humedades[] = (float) $row['porcentaje_humedad'];
            }

            if (!empty($row['archivo_telemetria_id'])) {
                $telemetriaCount++;
            } else {
                $manualCount++;
            }
        }

        return [
            'reportes_count' => count($rows),
            'reportes_manuales' => $manualCount,
            'reportes_telemetria' => $telemetriaCount,
            'viajes_total' => $viajes,
            'viajes_promedio_diario' => round($viajes / $safeDays, 2),
            'toneladas_total' => round($toneladas, 2),
            'toneladas_promedio_diario' => round($toneladas / $safeDays, 2),
            'horas_total' => round($horas, 2),
            'horas_promedio_diario' => round($horas / $safeDays, 2),
            'humedad_promedio' => $humedades !== [] ? round(array_sum($humedades) / count($humedades), 2) : null,
        ];
    }

    /**
     * @param array<string, mixed> $cur
     * @param array<string, mixed> $prev
     * @return array<string, float|null>
     */
    private function computeDeltas(array $cur, array $prev): array
    {
        $pct = static function (float|int $c, float|int $p): ?float {
            if ((float) $p == 0.0) {
                return null;
            }
            return round((($c - $p) / $p) * 100, 1);
        };

        $humDiff = null;
        if ($cur['humedad_promedio'] !== null && $prev['humedad_promedio'] !== null) {
            $humDiff = round((float) $cur['humedad_promedio'] - (float) $prev['humedad_promedio'], 2);
        }

        return [
            'viajes_pct' => $pct($cur['viajes_total'], $prev['viajes_total']),
            'viajes_avg_pct' => $pct($cur['viajes_promedio_diario'], $prev['viajes_promedio_diario']),
            'toneladas_pct' => $pct($cur['toneladas_total'], $prev['toneladas_total']),
            'toneladas_avg_pct' => $pct($cur['toneladas_promedio_diario'], $prev['toneladas_promedio_diario']),
            'horas_pct' => $pct($cur['horas_total'], $prev['horas_total']),
            'horas_avg_pct' => $pct($cur['horas_promedio_diario'], $prev['horas_promedio_diario']),
            'humedad_diff_pts' => $humDiff,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function buildDailySeries(array $rows, string $desde, string $hasta): array
    {
        $byDay = [];
        $cursor = new DateTimeImmutable($desde);
        $end = new DateTimeImmutable($hasta);
        $totalDays = (int) $cursor->diff($end)->days + 1;

        if ($totalDays <= 93) {
            while ($cursor <= $end) {
                $d = $cursor->format('Y-m-d');
                $byDay[$d] = [
                    'fecha' => $d,
                    'reportes' => 0,
                    'viajes' => 0,
                    'toneladas' => 0.0,
                    'horas' => 0.0,
                    'humedad_vals' => [],
                ];
                $cursor = $cursor->add(new DateInterval('P1D'));
            }
        }

        foreach ($rows as $row) {
            $d = (string) $row['fecha_reporte'];
            if (!isset($byDay[$d])) {
                $byDay[$d] = [
                    'fecha' => $d,
                    'reportes' => 0,
                    'viajes' => 0,
                    'toneladas' => 0.0,
                    'horas' => 0.0,
                    'humedad_vals' => [],
                ];
            }

            $byDay[$d]['reportes']++;
            $byDay[$d]['viajes'] += (int) ($row['viajes'] ?? 0);
            $byDay[$d]['toneladas'] += (float) ($row['toneladas_abastecidas'] ?? 0.0);
            $byDay[$d]['horas'] += (float) ($row['horas_operacion'] ?? 0.0);
            if ($row['porcentaje_humedad'] !== null && $row['porcentaje_humedad'] !== '') {
                $byDay[$d]['humedad_vals'][] = (float) $row['porcentaje_humedad'];
            }
        }

        ksort($byDay);
        $series = [];
        foreach ($byDay as $bucket) {
            $hVals = $bucket['humedad_vals'];
            $series[] = [
                'fecha' => $bucket['fecha'],
                'reportes' => $bucket['reportes'],
                'viajes' => $bucket['viajes'],
                'toneladas' => round($bucket['toneladas'], 2),
                'horas' => round($bucket['horas'], 2),
                'humedad_promedio' => $hVals !== [] ? round(array_sum($hVals) / count($hVals), 2) : null,
            ];
        }

        return $series;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function buildCyclesSeries(array $rows): array
    {
        $byCycle = [];

        foreach ($rows as $row) {
            $ciclo = trim((string) ($row['ciclo_semana'] ?? ''));
            if ($ciclo === '') {
                $ciclo = 'Sin ciclo';
            }

            if (!isset($byCycle[$ciclo])) {
                $byCycle[$ciclo] = [
                    'ciclo' => $ciclo,
                    'reportes' => 0,
                    'viajes' => 0,
                    'toneladas' => 0.0,
                    'horas' => 0.0,
                    'humedad_vals' => [],
                ];
            }

            $byCycle[$ciclo]['reportes']++;
            $byCycle[$ciclo]['viajes'] += (int) ($row['viajes'] ?? 0);
            $byCycle[$ciclo]['toneladas'] += (float) ($row['toneladas_abastecidas'] ?? 0.0);
            $byCycle[$ciclo]['horas'] += (float) ($row['horas_operacion'] ?? 0.0);
            if ($row['porcentaje_humedad'] !== null && $row['porcentaje_humedad'] !== '') {
                $byCycle[$ciclo]['humedad_vals'][] = (float) $row['porcentaje_humedad'];
            }
        }

        $out = [];
        foreach ($byCycle as $c) {
            $hVals = $c['humedad_vals'];
            $out[] = [
                'ciclo' => $c['ciclo'],
                'reportes' => $c['reportes'],
                'viajes' => $c['viajes'],
                'toneladas' => round($c['toneladas'], 2),
                'horas' => round($c['horas'], 2),
                'humedad_promedio' => $hVals !== [] ? round(array_sum($hVals) / count($hVals), 2) : null,
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function buildEquipmentBreakdown(array $rows): array
    {
        $byEq = [];

        foreach ($rows as $row) {
            $eid = (int) $row['equipo_id'];
            if (!isset($byEq[$eid])) {
                $byEq[$eid] = [
                    'equipo_id' => $eid,
                    'codigo_interno' => (string) $row['codigo_interno'],
                    'nombre_modelo' => (string) $row['nombre_modelo'],
                    'tipo_equipo' => (string) $row['tipo_equipo'],
                    'reportes' => 0,
                    'horas' => 0.0,
                    'viajes' => 0,
                    'toneladas' => 0.0,
                    'humedad_vals' => [],
                ];
            }

            $byEq[$eid]['reportes']++;
            $byEq[$eid]['horas'] += (float) ($row['horas_operacion'] ?? 0.0);
            $byEq[$eid]['viajes'] += (int) ($row['viajes'] ?? 0);
            $byEq[$eid]['toneladas'] += (float) ($row['toneladas_abastecidas'] ?? 0.0);
            if ($row['porcentaje_humedad'] !== null && $row['porcentaje_humedad'] !== '') {
                $byEq[$eid]['humedad_vals'][] = (float) $row['porcentaje_humedad'];
            }
        }

        $out = [];
        foreach ($byEq as $eq) {
            $hVals = $eq['humedad_vals'];
            $out[] = [
                'equipo_id' => $eq['equipo_id'],
                'codigo_interno' => $eq['codigo_interno'],
                'nombre_modelo' => $eq['nombre_modelo'],
                'tipo_equipo' => $eq['tipo_equipo'],
                'reportes' => $eq['reportes'],
                'horas' => round($eq['horas'], 2),
                'viajes' => $eq['viajes'],
                'toneladas' => round($eq['toneladas'], 2),
                'humedad_promedio' => $hVals !== [] ? round(array_sum($hVals) / count($hVals), 2) : null,
            ];
        }

        usort($out, static fn (array $a, array $b): int => $b['horas'] <=> $a['horas']);
        return $out;
    }
}
