<?php

declare(strict_types=1);

use App\Support\Csrf;
use App\Support\Response;

$isEdit = is_array($editEquipment);
$typeLabels = [
    'maquinaria_pesada' => 'Maquinaria pesada',
    'transporte' => 'Transporte',
    'chancado' => 'Chancado',
    'auxiliar' => 'Auxiliar',
];

ob_start();
?>
<main class="container">
    <div class="page-header">
        <div>
            <h1>Catálogo de Equipos y Maquinaria</h1>
            <p class="subtitle">Administra unidades por proyecto. La carga de telemetría en reportes diarios es siempre opcional.</p>
        </div>
        <a href="/dashboard" class="btn btn-outline">← Dashboard</a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error"><?= Response::e((string) $error) ?></div>
    <?php endif; ?>
    <?php if (!empty($info)): ?>
        <div class="alert alert-info"><?= Response::e((string) $info) ?></div>
    <?php endif; ?>

    <section class="admin-grid">
        <div class="card">
            <h2><?= $isEdit ? 'Editar Equipo #' . (int) $editEquipment['id'] : 'Nuevo Equipo' ?></h2>
            <form method="post" action="/admin/equipos" autocomplete="off">
                <?= Csrf::field() ?>
                <?php if ($isEdit): ?>
                    <input type="hidden" name="id" value="<?= (int) $editEquipment['id'] ?>">
                <?php endif; ?>

                <div class="form-row">
                    <div class="form-group">
                        <label for="codigo_interno">Código interno o placa</label>
                        <input type="text" id="codigo_interno" name="codigo_interno" required placeholder="ej. RT-014"
                               value="<?= Response::e($isEdit ? (string) $editEquipment['codigo_interno'] : '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="tipo_equipo">Tipo de equipo</label>
                        <select id="tipo_equipo" name="tipo_equipo" required>
                            <?php foreach ($types as $type): ?>
                                <option value="<?= Response::e($type) ?>" <?= ($isEdit && $editEquipment['tipo_equipo'] === $type) ? 'selected' : '' ?>>
                                    <?= Response::e($typeLabels[$type] ?? $type) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="nombre_modelo">Nombre / Modelo</label>
                    <input type="text" id="nombre_modelo" name="nombre_modelo" required placeholder="ej. Excavadora 326 / Tractor D8T"
                           value="<?= Response::e($isEdit ? (string) $editEquipment['nombre_modelo'] : '') ?>">
                </div>

                <div class="form-group">
                    <label for="proyecto_id">Proyecto asignado (opcional)</label>
                    <select id="proyecto_id" name="proyecto_id">
                        <option value="">-- Catálogo general / Sin asignar --</option>
                        <?php foreach ($projects as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= ($isEdit && (int) ($editEquipment['proyecto_id'] ?? 0) === (int) $p['id']) ? 'selected' : '' ?>>
                                <?= Response::e((string) $p['nombre']) ?> (<?= Response::e((string) $p['estado']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="checkbox-pill">
                        <input type="checkbox" name="requiere_telemetria" value="1" <?= ($isEdit && (int) $editEquipment['requiere_telemetria'] === 1) ? 'checked' : '' ?>>
                        <span>Sugerir telemetría (no bloquea reporte manual)</span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="checkbox-pill">
                        <input type="checkbox" name="activo" value="1" <?= (!$isEdit || (int) $editEquipment['activo'] === 1) ? 'checked' : '' ?>>
                        <span>Equipo activo</span>
                    </label>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Guardar Cambios' : 'Registrar Equipo' ?></button>
                    <?php if ($isEdit): ?>
                        <a href="/admin/equipos" class="btn btn-outline">Cancelar edición</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="card">
            <h2>Catálogo Actual (<?= count($equipment) ?>)</h2>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Equipo / Modelo</th>
                            <th>Proyecto</th>
                            <th>Estado</th>
                            <th>Editar</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($equipment as $eq): ?>
                            <tr>
                                <td><strong><?= Response::e((string) $eq['codigo_interno']) ?></strong></td>
                                <td>
                                    <?= Response::e((string) $eq['nombre_modelo']) ?><br>
                                    <small class="muted"><?= Response::e($typeLabels[$eq['tipo_equipo']] ?? (string) $eq['tipo_equipo']) ?></small>
                                </td>
                                <td><?= Response::e((string) ($eq['proyecto_nombre'] ?? 'General')) ?></td>
                                <td>
                                    <span class="status-pill status-<?= ((int) $eq['activo'] === 1) ? 'activo' : 'cerrado' ?>">
                                        <?= ((int) $eq['activo'] === 1) ? 'Activo' : 'Inactivo' ?>
                                    </span>
                                </td>
                                <td><a href="/admin/equipos?edit=<?= (int) $eq['id'] ?>" class="btn btn-outline btn-sm">Editar</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</main>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
