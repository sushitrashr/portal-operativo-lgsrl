<?php

declare(strict_types=1);

use App\Support\Response;

ob_start();
?>
<main class="container">
    <div class="page-header">
        <div>
            <h1>Historial de Reportes Operativos</h1>
            <p class="subtitle">Consulta de reportes diarios manuales y con telemetría adjunta.</p>
        </div>
        <div class="form-actions">
            <?php if (!empty($canReport)): ?>
                <a href="/reportes/nuevo" class="btn btn-primary">+ Nuevo Reporte</a>
            <?php endif; ?>
            <a href="/dashboard" class="btn btn-outline">← Dashboard</a>
        </div>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error"><?= Response::e((string) $error) ?></div>
    <?php endif; ?>
    <?php if (!empty($info)): ?>
        <div class="alert alert-info"><?= Response::e((string) $info) ?></div>
    <?php endif; ?>

    <section class="card" style="margin-bottom:1.25rem;">
        <form method="get" action="/reportes" class="filter-bar">
            <div class="form-group">
                <label for="f_proyecto">Proyecto</label>
                <select id="f_proyecto" name="proyecto_id">
                    <option value="">Todos</option>
                    <?php foreach ($projects as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= ((string) ($filters['proyecto_id'] ?? '') === (string) $p['id']) ? 'selected' : '' ?>>
                            <?= Response::e((string) $p['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="f_equipo">Equipo</label>
                <select id="f_equipo" name="equipo_id">
                    <option value="">Todos</option>
                    <?php foreach ($equipment as $eq): ?>
                        <option value="<?= (int) $eq['id'] ?>" <?= ((string) ($filters['equipo_id'] ?? '') === (string) $eq['id']) ? 'selected' : '' ?>>
                            <?= Response::e((string) $eq['codigo_interno']) ?> — <?= Response::e((string) $eq['nombre_modelo']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="f_desde">Desde</label>
                <input type="date" id="f_desde" name="desde" value="<?= Response::e((string) ($filters['desde'] ?? '')) ?>">
            </div>

            <div class="form-group">
                <label for="f_hasta">Hasta</label>
                <input type="date" id="f_hasta" name="hasta" value="<?= Response::e((string) ($filters['hasta'] ?? '')) ?>">
            </div>

            <div class="form-group">
                <label for="f_origen">Origen</label>
                <select id="f_origen" name="origen">
                    <option value="">Todos</option>
                    <option value="manual" <?= (($filters['origen'] ?? '') === 'manual') ? 'selected' : '' ?>>Solo Manual</option>
                    <option value="telemetria" <?= (($filters['origen'] ?? '') === 'telemetria') ? 'selected' : '' ?>>Con Telemetría</option>
                </select>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Filtrar</button>
                <a href="/reportes" class="btn btn-outline">Limpiar</a>
            </div>
        </form>
    </section>

    <section class="card">
        <h2>Registros Encontrados (<?= count($reports) ?>)</h2>
        <?php if (empty($reports)): ?>
            <p class="subtitle" style="margin-bottom:0;">No hay reportes diarios para los filtros seleccionados.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Fecha / Turno</th>
                            <th>Proyecto</th>
                            <th>Equipo</th>
                            <th>Horas Op.</th>
                            <th>Viajes / Prod.</th>
                            <th>Lumina / Humedad</th>
                            <th>Origen</th>
                            <th>Detalle</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reports as $r): ?>
                            <tr>
                                <td>
                                    <strong><?= Response::e((string) $r['fecha_reporte']) ?></strong><br>
                                    <small class="muted"><?= Response::e((string) $r['turno']) ?><?= !empty($r['ciclo_semana']) ? ' · ' . Response::e((string) $r['ciclo_semana']) : '' ?></small>
                                </td>
                                <td><?= Response::e((string) $r['proyecto_nombre']) ?></td>
                                <td>
                                    <strong><?= Response::e((string) $r['equipo_codigo']) ?></strong><br>
                                    <small class="muted"><?= Response::e((string) $r['equipo_modelo']) ?></small>
                                </td>
                                <td><?= $r['horas_operacion'] !== null ? number_format((float) $r['horas_operacion'], 2) . ' h' : '—' ?></td>
                                <td>
                                    <?= $r['viajes'] !== null ? (int) $r['viajes'] . ' viajes' : '—' ?><br>
                                    <small class="muted">
                                        <?= $r['toneladas_abastecidas'] !== null ? number_format((float) $r['toneladas_abastecidas'], 2) . ' ' . Response::e((string) $r['unidad_produccion']) : '—' ?>
                                    </small>
                                </td>
                                <td>
                                    <?= Response::e((string) ($r['tipo_lumina'] ?? '—')) ?><br>
                                    <small class="muted">
                                        <?= $r['porcentaje_humedad'] !== null ? number_format((float) $r['porcentaje_humedad'], 2) . '%' : '—' ?>
                                    </small>
                                </td>
                                <td>
                                    <?php if (!empty($r['archivo_telemetria_id'])): ?>
                                        <span class="status-pill status-activo">CSV/XLSX</span>
                                    <?php else: ?>
                                        <span class="status-pill status-pendiente">Manual</span>
                                    <?php endif; ?>
                                </td>
                                <td><a href="/reportes/ver?id=<?= (int) $r['id'] ?>" class="btn btn-outline btn-sm">Ver</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
