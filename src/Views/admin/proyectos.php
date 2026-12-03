<?php

declare(strict_types=1);

use App\Support\Csrf;
use App\Support\Response;

$isEdit = is_array($editProject);

ob_start();
?>
<main class="container">
    <div class="page-header">
        <div>
            <h1>Gestión de Proyectos Operativos</h1>
            <p class="subtitle">Solo el rol Administrador crea proyectos o cambia su estado (activo, pendiente, pausado, cerrado).</p>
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
            <h2><?= $isEdit ? 'Editar Proyecto #' . (int) $editProject['id'] : 'Nuevo Proyecto' ?></h2>
            <form method="post" action="/admin/proyectos" autocomplete="off">
                <?= Csrf::field() ?>
                <?php if ($isEdit): ?>
                    <input type="hidden" name="id" value="<?= (int) $editProject['id'] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="nombre">Nombre del proyecto</label>
                    <input type="text" id="nombre" name="nombre" required placeholder="ej. Cantera El Pajonal"
                           value="<?= Response::e($isEdit ? (string) $editProject['nombre'] : '') ?>">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="codigo">Código</label>
                        <input type="text" id="codigo" name="codigo" required placeholder="ej. PRJ-PAJONAL"
                               value="<?= Response::e($isEdit ? (string) $editProject['codigo'] : '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="estado">Estado</label>
                        <select id="estado" name="estado" required>
                            <?php foreach ($states as $st): ?>
                                <option value="<?= Response::e($st) ?>" <?= ($isEdit && $editProject['estado'] === $st) ? 'selected' : '' ?>>
                                    <?= Response::e(ucfirst($st)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="ubicacion">Ubicación</label>
                    <input type="text" id="ubicacion" name="ubicacion" required placeholder="ej. Rioja - San Martín"
                           value="<?= Response::e($isEdit ? (string) $editProject['ubicacion'] : '') ?>">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="fecha_inicio">Fecha inicio</label>
                        <input type="date" id="fecha_inicio" name="fecha_inicio"
                               value="<?= Response::e($isEdit ? (string) ($editProject['fecha_inicio'] ?? '') : '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="fecha_fin_estimada">Fecha fin estimada</label>
                        <input type="date" id="fecha_fin_estimada" name="fecha_fin_estimada"
                               value="<?= Response::e($isEdit ? (string) ($editProject['fecha_fin_estimada'] ?? '') : '') ?>">
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Guardar Cambios' : 'Crear Proyecto' ?></button>
                    <?php if ($isEdit): ?>
                        <a href="/admin/proyectos" class="btn btn-outline">Cancelar edición</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="card">
            <h2>Proyectos Registrados (<?= count($projects) ?>)</h2>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Código / Nombre</th>
                            <th>Ubicación</th>
                            <th>Estado actual</th>
                            <th>Cambiar estado</th>
                            <th>Editar</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($projects as $p): ?>
                            <tr>
                                <td>
                                    <strong><?= Response::e((string) $p['nombre']) ?></strong><br>
                                    <small class="muted"><?= Response::e((string) $p['codigo']) ?></small>
                                </td>
                                <td><?= Response::e((string) $p['ubicacion']) ?></td>
                                <td>
                                    <span class="status-pill status-<?= Response::e((string) $p['estado']) ?>">
                                        <?= Response::e(ucfirst((string) $p['estado'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <form method="post" action="/admin/proyectos/estado" class="inline-state-form">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="proyecto_id" value="<?= (int) $p['id'] ?>">
                                        <select name="estado" aria-label="Estado de <?= Response::e((string) $p['nombre']) ?>">
                                            <?php foreach ($states as $st): ?>
                                                <option value="<?= Response::e($st) ?>" <?= ($p['estado'] === $st) ? 'selected' : '' ?>>
                                                    <?= Response::e(ucfirst($st)) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-outline btn-sm">Aplicar</button>
                                    </form>
                                </td>
                                <td><a href="/admin/proyectos?edit=<?= (int) $p['id'] ?>" class="btn btn-outline btn-sm">Editar</a></td>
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
