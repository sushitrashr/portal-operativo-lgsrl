<?php

declare(strict_types=1);

ob_start();
?>
<main class="login-wrapper">
    <section class="card login-card">
        <div class="brand" style="margin-bottom:1rem;">
            <span class="brand-mark">LG</span>
            <span>Grupo LG SRL</span>
        </div>
        <h1 style="color:var(--lg-amber);font-size:1.4rem;">Base de datos pendiente de configurar</h1>
        <p class="subtitle">
            El entorno web está activo de forma segura, pero aún no se ha conectado o importado la base de datos MySQL configurada en <code>.env</code>.
        </p>
        <p class="footer-note">
            Importa <code>database/schema.sql</code> y <code>database/seed.sql</code> en MySQL / phpMyAdmin para habilitar el inicio de sesión.
        </p>
    </section>
</main>
<?php
$content = ob_get_clean();
$user = null;
require __DIR__ . '/../layout.php';
