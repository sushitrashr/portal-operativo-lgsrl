<?php

declare(strict_types=1);

use App\Support\Response;

ob_start();
?>
<main class="container">
    <section class="card" style="max-width:560px;margin:2rem auto;">
        <h1 style="color:var(--lg-amber);"><?= Response::e((string) ($title ?? 'Acceso Denegado')) ?></h1>
        <p class="subtitle"><?= Response::e((string) ($message ?? 'No tienes autorización para ver este recurso.')) ?></p>
        <p>
            <?php if (!empty($user)): ?>
                <a href="/dashboard">← Volver al Dashboard</a>
            <?php else: ?>
                <a href="/login">← Ir al Inicio de Sesión</a>
            <?php endif; ?>
        </p>
    </section>
</main>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
