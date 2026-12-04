<?php

declare(strict_types=1);

use App\Support\Response;

ob_start();
?>
<main class="container">
    <div class="page-header">
        <div>
            <h1>Reporte Diario #<?= (int) $report['id'] ?></h1>
            <p class="subtitle">
                <?= Response::e((string) $report['proyecto_nombre']) ?> ·
                <?= Response::e((string) $report['equipo_codigo']) ?> (<?= Response::e((string) $report['equipo_modelo']) ?>) ·
                <?= Response::e((string) $report['fecha_reporte']) ?>
            </p>
        </div>
        <a href="/reportes" class="btn btn-outline">← Volver al Historial</a>
    </div>

    <section class="grid-kpi">
        <div class="kpi-card">
            <div class="kpi-label">Horas Operación</div>
            <div class="kpi-value"><?= $report['horas_operacion'] !== null ? number_format((float) $report['horas_operacion'], 2) . ' h' : '—' ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Viajes</div>
            <div class="kpi-value"><?= $report['viajes'] !== null ? (int) $report['viajes'] : '—' ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Producción (<?= Response::e((string) $report['unidad_produccion']) ?>)</div>
            <div class="kpi-value"><?= $report['toneladas_abastecidas'] !== null ? number_format((float) $report['toneladas_abastecidas'], 2) : '—' ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Humedad</div>
            <div class="kpi-value"><?= $report['porcentaje_humedad'] !== null ? number_format((float) $report['porcentaje_humedad'], 2) . '%' : '—' ?></div>
        </div>
    </section>

    <section class="admin-grid">
        <div class="card">
            <h2>Detalle Operativo</h2>
            <ul class="list-clean">
                <li><strong>Turno / Ciclo:</strong> <?= Response::e((string) $report['turno']) ?> / <?= Response::e((string) ($report['ciclo_semana'] ?? '—')) ?></li>
                <li><strong>Horómetro:</strong> <?= Response::e((string) ($report['horometro_inicial'] ?? '—')) ?> → <?= Response::e((string) ($report['horometro_final'] ?? '—')) ?></li>
                <li><strong>Kilometraje:</strong> <?= Response::e((string) ($report['kilometraje_inicial'] ?? '—')) ?> → <?= Response::e((string) ($report['kilometraje_final'] ?? '—')) ?></li>
                <li><strong>Tipo de lumina / material:</strong> <?= Response::e((string) ($report['tipo_lumina'] ?? '—')) ?></li>
                <li><strong>Registrado por:</strong> <?= Response::e((string) $report['registrador']) ?></li>
                <li><strong>Observaciones operativas:</strong> <?= Response::e((string) ($report['observaciones_operativas'] ?? 'Sin observaciones')) ?></li>
                <li><strong>Observaciones mecánicas:</strong> <?= Response::e((string) ($report['observaciones_mecanicas'] ?? 'Sin novedades')) ?></li>
            </ul>

            <?php if (!empty($report['campos_extra_decoded'])): ?>
                <h3 style="margin-top:1.25rem;">Campos Extra</h3>
                <ul class="list-clean">
                    <?php foreach ($report['campos_extra_decoded'] as $k => $v): ?>
                        <li><strong><?= Response::e((string) $k) ?>:</strong> <?= Response::e((string) $v) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2>Telemetría Adjunta</h2>
            <?php if (empty($report['archivo_telemetria_id'])): ?>
                <p class="subtitle">Este reporte fue registrado 100% de forma manual sin archivo de telemetría.</p>
            <?php else: ?>
                <ul class="list-clean" style="margin-bottom:1rem;">
                    <li><strong>Archivo:</strong> <?= Response::e((string) $report['telemetria_archivo']) ?> (<?= Response::e(strtoupper((string) $report['telemetria_ext'])) ?>)</li>
                    <li><strong>Estado:</strong> <?= Response::e((string) $report['telemetria_estado']) ?></li>
                    <li><strong>Resumen:</strong> <?= Response::e((string) ($report['telemetria_resumen'] ?? '')) ?></li>
                </ul>

                <?php if (!empty($report['telemetria_registros'])): ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Fecha / Hora</th>
                                    <th>Variable</th>
                                    <th>Valor</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($report['telemetria_registros'] as $rec): ?>
                                    <tr>
                                        <td><?= Response::e((string) ($rec['fecha_hora'] ?? '—')) ?></td>
                                        <td><?= Response::e((string) $rec['variable_nombre']) ?></td>
                                        <td>
                                            <?= $rec['valor_numerico'] !== null ? number_format((float) $rec['valor_numerico'], 2) : Response::e((string) ($rec['valor_texto'] ?? '—')) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
</main>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
