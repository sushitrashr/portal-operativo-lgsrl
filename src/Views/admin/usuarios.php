<?php

declare(strict_types=1);

use App\Auth\Roles;
use App\Support\Csrf;
use App\Support\Response;

$isEdit = is_array($editUser);
$assignedIds = $isEdit ? ($editUser['proyecto_ids'] ?? []) : [];

ob_start();
?>
<main class="container">
    <div class="page-header">
        <div>
            <h1>Gestión de Usuarios y Asignación de Proyectos</h1>
            <p class="subtitle">Solo el rol Administrador puede crear, editar, desactivar cuentas o asignar roles.</p>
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
            <h2><?= $isEdit ? 'Editar Usuario #' . (int) $editUser['id'] : 'Nuevo Usuario' ?></h2>
            <form method="post" action="/admin/usuarios" autocomplete="off">
                <?= Csrf::field() ?>
                <?php if ($isEdit): ?>
                    <input type="hidden" name="id" value="<?= (int) $editUser['id'] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="nombre_completo">Nombre completo</label>
                    <input type="text" id="nombre_completo" name="nombre_completo" required
                           value="<?= Response::e($isEdit ? (string) $editUser['nombre_completo'] : '') ?>">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="usuario">Usuario</label>
                        <input type="text" id="usuario" name="usuario" required
                               value="<?= Response::e($isEdit ? (string) $editUser['usuario'] : '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="email">Correo corporativo</label>
                        <input type="email" id="email" name="email" required
                               value="<?= Response::e($isEdit ? (string) $editUser['email'] : '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="rol">Rol</label>
                        <select id="rol" name="rol" required>
                            <?php foreach ($roles as $role): ?>
                                <option value="<?= Response::e($role) ?>" <?= ($isEdit && $editUser['rol'] === $role) ? 'selected' : '' ?>>
                                    <?= Response::e(Roles::label($role)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="password"><?= $isEdit ? 'Nueva contraseña (opcional)' : 'Contraseña (mín. 8 caracteres)' ?></label>
                        <input type="password" id="password" name="password" <?= $isEdit ? '' : 'required' ?> minlength="8">
                    </div>
                </div>

                <div class="form-group">
                    <label>Proyectos asignados (para Supervisor / Operador)</label>
                    <div class="checkbox-grid">
                        <?php foreach ($projects as $p): ?>
                            <?php $checked = in_array((int) $p['id'], $assignedIds, true); ?>
                            <label class="checkbox-pill">
                                <input type="checkbox" name="proyecto_ids[]" value="<?= (int) $p['id'] ?>" <?= $checked ? 'checked' : '' ?>>
                                <span><?= Response::e((string) $p['nombre']) ?> (<?= Response::e((string) $p['estado']) ?>)</span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label class="checkbox-pill">
                        <input type="checkbox" name="activo" value="1" <?= (!$isEdit || (int) $editUser['activo'] === 1) ? 'checked' : '' ?>>
                        <span>Usuario activo en el portal</span>
                    </label>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Guardar Cambios' : 'Crear Usuario' ?></button>
                    <?php if ($isEdit): ?>
                        <a href="/admin/usuarios" class="btn btn-outline">Cancelar edición</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="card">
            <h2>Usuarios Registrados (<?= count($users) ?>)</h2>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Usuario</th>
                            <th>Rol</th>
                            <th>Proyectos</th>
                            <th>Estado</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                            <tr>
                                <td>
                                    <strong><?= Response::e((string) $u['nombre_completo']) ?></strong><br>
                                    <small class="muted">@<?= Response::e((string) $u['usuario']) ?> · <?= Response::e((string) $u['email']) ?></small>
                                </td>
                                <td><span class="role-badge"><?= Response::e((string) $u['rol']) ?></span></td>
                                <td>
                                    <?php if (empty($u['proyectos'])): ?>
                                        <span class="muted"><?= ($u['rol'] === 'admin' || $u['rol'] === 'visualizador') ? 'Acceso global' : 'Sin asignar' ?></span>
                                    <?php else: ?>
                                        <?= Response::e(implode(', ', array_map(static fn (array $pr): string => $pr['nombre'], $u['proyectos']))) ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="status-pill status-<?= ((int) $u['activo'] === 1) ? 'activo' : 'cerrado' ?>">
                                        <?= ((int) $u['activo'] === 1) ? 'Activo' : 'Inactivo' ?>
                                    </span>
                                </td>
                                <td><a href="/admin/usuarios?edit=<?= (int) $u['id'] ?>" class="btn btn-outline btn-sm">Editar</a></td>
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
