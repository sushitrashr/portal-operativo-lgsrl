<?php

declare(strict_types=1);

use App\Analytics\DashboardService;
use App\Support\Response;

$period = $analytics['period'];
$filters = $analytics['filters'];
$cur = $analytics['current_totals'];
$prev = $analytics['previous_totals'];
$deltas = $analytics['deltas'];
$statusCounts = $analytics['project_status_counts'];
$cycles = $analytics['cycles_series'];
$equipmentRows = $analytics['equipment_breakdown'];

$formatDelta = static function (?float $val, string $suffix = '%'): string {
    if ($val === null) {
        return 'Sin base previa';
    }
    $sign = $val > 0 ? '+' : '';
    return $sign . number_format($val, 1) . $suffix;
};

$deltaClass = static function (?float $val): string {
    if ($val === null || $val == 0.0) {
        return 'delta-flat';
    }
    return $val > 0 ? 'delta-up' : 'delta-down';
};

$jsonPayload = json_encode($analytics, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

ob_start();
?>
<main class="container">
    <div class="page-header">
        <div>
            <h1>Dashboard Operativo y de Producción</h1>
            <p class="subtitle">
                Bienvenido, <strong><?= Response::e((string) $user['nombre_completo']) ?></strong> (<?= Response::e((string) $roleLabel) ?>).
                Comparando <strong><?= Response::e((string) $period['label']) ?></strong> (<?= Response::e((string) $period['desde']) ?> al <?= Response::e((string) $period['hasta']) ?>)
                vs <strong><?= Response::e((string) $period['prev_label']) ?></strong> (<?= Response::e((string) $period['prev_desde']) ?> al <?= Response::e((string) $period['prev_hasta']) ?>).
            </p>
        </div>
        <div class="form-actions">
            <?php if ($canReport): ?>
                <a href="/reportes/nuevo" class="btn btn-primary">+ Nuevo Reporte</a>
            <?php endif; ?>
            <a href="/reportes" class="btn btn-outline">Historial</a>
        </div>
    </div>

    <section class="status-summary-bar" aria-label="Resumen de proyectos por estado">
        <span class="status-pill status-activo">Activos: <?= (int) $statusCounts['activo'] ?></span>
        <span class="status-pill status-pendiente">Pendientes: <?= (int) $statusCounts['pendiente'] ?></span>
        <span class="status-pill status-pausado">Pausados: <?= (int) $statusCounts['pausado'] ?></span>
        <span class="status-pill status-cerrado">Cerrados: <?= (int) $statusCounts['cerrado'] ?></span>
        <span class="muted" style="font-size:0.86rem;">
            Reportes en periodo: <strong><?= (int) $cur['reportes_count'] ?></strong>
            (<?= (int) $cur['reportes_manuales'] ?> manuales · <?= (int) $cur['reportes_telemetria'] ?> CSV/XLSX)
        </span>
    </section>

    <section class="card" style="margin-bottom:1.25rem;">
        <form method="get" action="/dashboard" class="filter-bar" id="dashboard-filters">
            <div class="form-group">
                <label for="f_estado">Estado proyecto</label>
                <select id="f_estado" name="estado">
                    <option value="">Todos los estados</option>
                    <?php foreach (DashboardService::VALID_PROJECT_STATES as $st): ?>
                        <option value="<?= Response::e($st) ?>" <?= ($filters['estado'] === $st) ? 'selected' : '' ?>>
                            <?= Response::e(ucfirst($st)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="f_proyecto">Proyecto</label>
                <select id="f_proyecto" name="proyecto_id">
                    <option value="">Todos los permitidos</option>
                    <?php foreach ($analytics['projects'] as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= ((int) $filters['proyecto_id'] === (int) $p['id']) ? 'selected' : '' ?>>
                            <?= Response::e((string) $p['nombre']) ?> (<?= Response::e((string) $p['estado']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="f_equipo">Equipo</label>
                <select id="f_equipo" name="equipo_id">
                    <option value="">Todos los equipos</option>
                    <?php foreach ($analytics['equipment'] as $eq): ?>
                        <option value="<?= (int) $eq['id'] ?>" <?= ((int) $filters['equipo_id'] === (int) $eq['id']) ? 'selected' : '' ?>>
                            <?= Response::e((string) $eq['codigo_interno']) ?> — <?= Response::e((string) $eq['nombre_modelo']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="f_periodo">Periodo comparativo</label>
                <select id="f_periodo" name="periodo">
                    <option value="ciclo_21" <?= ($period['mode'] === 'ciclo_21') ? 'selected' : '' ?>>Ciclo 3 semanas (21 días)</option>
                    <option value="ciclo_14" <?= ($period['mode'] === 'ciclo_14') ? 'selected' : '' ?>>Ciclo 2 semanas (14 días)</option>
                    <option value="mes" <?= ($period['mode'] === 'mes') ? 'selected' : '' ?>>Mes vs. Mes anterior</option>
                    <option value="personalizado" <?= ($period['mode'] === 'personalizado') ? 'selected' : '' ?>>Rango personalizado</option>
                </select>
            </div>

            <div class="form-group">
                <label for="f_desde">Desde</label>
                <input type="date" id="f_desde" name="desde" value="<?= Response::e((string) $period['desde']) ?>">
            </div>

            <div class="form-group">
                <label for="f_hasta">Hasta</label>
                <input type="date" id="f_hasta" name="hasta" value="<?= Response::e((string) $period['hasta']) ?>">
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Aplicar</button>
                <a href="/dashboard" class="btn btn-outline">Reset</a>
            </div>
        </form>
    </section>

    <section class="grid-kpi" aria-label="Indicadores comparativos">
        <div class="kpi-card">
            <div class="kpi-label">Viajes Totales</div>
            <div class="kpi-value"><?= number_format((int) $cur['viajes_total']) ?></div>
            <div class="kpi-meta">
                <span>Prom. diario: <strong><?= number_format((float) $cur['viajes_promedio_diario'], 2) ?></strong></span>
                <span class="kpi-delta <?= $deltaClass($deltas['viajes_pct']) ?>">
                    <?= Response::e($formatDelta($deltas['viajes_pct'])) ?> vs previo (<?= number_format((int) $prev['viajes_total']) ?>)
                </span>
            </div>
        </div>

        <div class="kpi-card">
            <div class="kpi-label">Toneladas / m³ Abastecidos</div>
            <div class="kpi-value"><?= number_format((float) $cur['toneladas_total'], 2) ?></div>
            <div class="kpi-meta">
                <span>Prom. diario: <strong><?= number_format((float) $cur['toneladas_promedio_diario'], 2) ?></strong></span>
                <span class="kpi-delta <?= $deltaClass($deltas['toneladas_pct']) ?>">
                    <?= Response::e($formatDelta($deltas['toneladas_pct'])) ?> vs previo (<?= number_format((float) $prev['toneladas_total'], 2) ?>)
                </span>
            </div>
        </div>

        <div class="kpi-card">
            <div class="kpi-label">Horas de Operación</div>
            <div class="kpi-value"><?= number_format((float) $cur['horas_total'], 2) ?> h</div>
            <div class="kpi-meta">
                <span>Prom. diario: <strong><?= number_format((float) $cur['horas_promedio_diario'], 2) ?> h</strong></span>
                <span class="kpi-delta <?= $deltaClass($deltas['horas_pct']) ?>">
                    <?= Response::e($formatDelta($deltas['horas_pct'])) ?> vs previo (<?= number_format((float) $prev['horas_total'], 2) ?> h)
                </span>
            </div>
        </div>

        <div class="kpi-card">
            <div class="kpi-label">Humedad Promedio</div>
            <div class="kpi-value">
                <?= $cur['humedad_promedio'] !== null ? number_format((float) $cur['humedad_promedio'], 2) . '%' : '—' ?>
            </div>
            <div class="kpi-meta">
                <span>Previo: <strong><?= $prev['humedad_promedio'] !== null ? number_format((float) $prev['humedad_promedio'], 2) . '%' : '—' ?></strong></span>
                <span class="kpi-delta <?= $deltaClass($deltas['humedad_diff_pts']) ?>">
                    <?= Response::e($formatDelta($deltas['humedad_diff_pts'], ' pts')) ?>
                </span>
            </div>
        </div>
    </section>

    <section class="charts-grid" aria-label="Gráficos comparativos">
        <div class="card">
            <h2>Evolución Diaria: Viajes y Toneladas</h2>
            <div class="chart-wrap">
                <canvas id="chart-daily-production"></canvas>
            </div>
        </div>

        <div class="card">
            <h2>Evolución Diaria: Porcentaje de Humedad</h2>
            <div class="chart-wrap">
                <canvas id="chart-daily-humidity"></canvas>
            </div>
        </div>

        <div class="card">
            <h2>Horas de Uso por Equipo</h2>
            <div class="chart-wrap">
                <canvas id="chart-equipment-hours"></canvas>
            </div>
        </div>

        <div class="card">
            <h2>Comparativa: <?= Response::e((string) $period['label']) ?> vs <?= Response::e((string) $period['prev_label']) ?></h2>
            <div class="chart-wrap">
                <canvas id="chart-period-comparison"></canvas>
            </div>
        </div>
    </section>

    <section class="admin-grid" style="margin-top:1.25rem;">
        <div class="card">
            <h2>Totales y Promedios Diarios (Actual vs Previo)</h2>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Métrica</th>
                            <th>Actual (Total / Prom. día)</th>
                            <th>Previo (Total / Prom. día)</th>
                            <th>Variación</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong>Viajes</strong></td>
                            <td><?= number_format((int) $cur['viajes_total']) ?> <small class="muted">(<?= number_format((float) $cur['viajes_promedio_diario'], 2) ?>/día)</small></td>
                            <td><?= number_format((int) $prev['viajes_total']) ?> <small class="muted">(<?= number_format((float) $prev['viajes_promedio_diario'], 2) ?>/día)</small></td>
                            <td><span class="kpi-delta <?= $deltaClass($deltas['viajes_avg_pct']) ?>"><?= Response::e($formatDelta($deltas['viajes_avg_pct'])) ?></span></td>
                        </tr>
                        <tr>
                            <td><strong>Toneladas / m³</strong></td>
                            <td><?= number_format((float) $cur['toneladas_total'], 2) ?> <small class="muted">(<?= number_format((float) $cur['toneladas_promedio_diario'], 2) ?>/día)</small></td>
                            <td><?= number_format((float) $prev['toneladas_total'], 2) ?> <small class="muted">(<?= number_format((float) $prev['toneladas_promedio_diario'], 2) ?>/día)</small></td>
                            <td><span class="kpi-delta <?= $deltaClass($deltas['toneladas_avg_pct']) ?>"><?= Response::e($formatDelta($deltas['toneladas_avg_pct'])) ?></span></td>
                        </tr>
                        <tr>
                            <td><strong>Horas de uso</strong></td>
                            <td><?= number_format((float) $cur['horas_total'], 2) ?> h <small class="muted">(<?= number_format((float) $cur['horas_promedio_diario'], 2) ?> h/día)</small></td>
                            <td><?= number_format((float) $prev['horas_total'], 2) ?> h <small class="muted">(<?= number_format((float) $prev['horas_promedio_diario'], 2) ?> h/día)</small></td>
                            <td><span class="kpi-delta <?= $deltaClass($deltas['horas_avg_pct']) ?>"><?= Response::e($formatDelta($deltas['horas_avg_pct'])) ?></span></td>
                        </tr>
                        <tr>
                            <td><strong>Humedad promedio</strong></td>
                            <td><?= $cur['humedad_promedio'] !== null ? number_format((float) $cur['humedad_promedio'], 2) . '%' : '—' ?></td>
                            <td><?= $prev['humedad_promedio'] !== null ? number_format((float) $prev['humedad_promedio'], 2) . '%' : '—' ?></td>
                            <td><span class="kpi-delta <?= $deltaClass($deltas['humedad_diff_pts']) ?>"><?= Response::e($formatDelta($deltas['humedad_diff_pts'], ' pts')) ?></span></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <h3 style="margin-top:1.35rem;">Resumen por Ciclo / Semana</h3>
            <?php if (empty($cycles)): ?>
                <p class="subtitle" style="margin-bottom:0;">Sin ciclos registrados en el rango.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Ciclo</th>
                                <th>Reportes</th>
                                <th>Viajes</th>
                                <th>Toneladas</th>
                                <th>Horas</th>
                                <th>Humedad</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cycles as $cy): ?>
                                <tr>
                                    <td><strong><?= Response::e((string) $cy['ciclo']) ?></strong></td>
                                    <td><?= (int) $cy['reportes'] ?></td>
                                    <td><?= number_format((int) $cy['viajes']) ?></td>
                                    <td><?= number_format((float) $cy['toneladas'], 2) ?></td>
                                    <td><?= number_format((float) $cy['horas'], 2) ?> h</td>
                                    <td><?= $cy['humedad_promedio'] !== null ? number_format((float) $cy['humedad_promedio'], 2) . '%' : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2>Rendimiento por Equipo en el Periodo</h2>
            <?php if (empty($equipmentRows)): ?>
                <p class="subtitle" style="margin-bottom:0;">Sin actividad de maquinaria en el rango seleccionado.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Equipo</th>
                                <th>Reportes</th>
                                <th>Horas</th>
                                <th>Viajes</th>
                                <th>Toneladas</th>
                                <th>Humedad</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($equipmentRows as $eq): ?>
                                <tr>
                                    <td>
                                        <strong><?= Response::e((string) $eq['codigo_interno']) ?></strong><br>
                                        <small class="muted"><?= Response::e((string) $eq['nombre_modelo']) ?></small>
                                    </td>
                                    <td><?= (int) $eq['reportes'] ?></td>
                                    <td><?= number_format((float) $eq['horas'], 2) ?> h</td>
                                    <td><?= number_format((int) $eq['viajes']) ?></td>
                                    <td><?= number_format((float) $eq['toneladas'], 2) ?></td>
                                    <td><?= $eq['humedad_promedio'] !== null ? number_format((float) $eq['humedad_promedio'], 2) . '%' : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($isAdmin): ?>
                <p class="footer-note">
                    Accesos rápidos Admin:
                    <a href="/admin/usuarios">Usuarios</a> ·
                    <a href="/admin/proyectos">Proyectos</a> ·
                    <a href="/admin/equipos">Equipos</a>
                </p>
            <?php endif; ?>
        </div>
    </section>
</main>

<script src="/assets/js/dashboard-charts.js"></script>
<script>
(function () {
    const payload = <?= $jsonPayload !== false ? $jsonPayload : '{}' ?>;
    if (window.LGSRLCharts) {
        window.LGSRLCharts.init(payload);
    }

    const periodSelect = document.getElementById('f_periodo');
    const desdeInput = document.getElementById('f_desde');
    const hastaInput = document.getElementById('f_hasta');
    let prevMode = periodSelect.value;

    function syncCustomDates() {
        const mode = periodSelect.value;
        const isCustom = mode === 'personalizado';
        const isMonth = mode === 'mes';

        if (isMonth && prevMode !== 'mes') {
            const now = new Date();
            const ym = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0');
            desdeInput.value = ym + '-01';
        }
        prevMode = mode;

        desdeInput.disabled = !isCustom && !isMonth;
        hastaInput.disabled = !isCustom;
    }
    periodSelect.addEventListener('change', syncCustomDates);
    syncCustomDates();
})();
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
