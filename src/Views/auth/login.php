<?php

declare(strict_types=1);

use App\Support\Csrf;
use App\Support\Response;

ob_start();
?>
<main class="login-wrapper">
    <section class="card login-card">
        <div class="brand" style="margin-bottom:1rem;">
            <span class="brand-mark">LG</span>
            <span>Grupo LG SRL</span>
        </div>

        <h1 style="font-size:1.5rem;margin-bottom:0.4rem;">Portal Operativo</h1>
        <p class="subtitle">
            Acceso exclusivo para personal autorizado. Ingresa con las credenciales asignadas por el administrador.
        </p>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error" role="alert"><?= Response::e((string) $error) ?></div>
        <?php endif; ?>

        <?php if (!empty($info)): ?>
            <div class="alert alert-info" role="status"><?= Response::e((string) $info) ?></div>
        <?php endif; ?>

        <form method="post" action="/login" autocomplete="off">
            <?= Csrf::field() ?>

            <div class="form-group">
                <label for="usuario">Usuario o correo corporativo</label>
                <input type="text" id="usuario" name="usuario" required autofocus placeholder="ej. admin">
            </div>

            <div class="form-group">
                <label for="password">Contraseña</label>
                <input type="password" id="password" name="password" required placeholder="••••••••">
            </div>

            <button type="submit" class="btn btn-primary">Ingresar al Portal</button>
        </form>

        <p class="footer-note">
            Alcance operativo y de producción. Sin registro público habilitado.
        </p>
    </section>
</main>
<?php
$content = ob_get_clean();
$user = null;
require __DIR__ . '/../layout.php';
