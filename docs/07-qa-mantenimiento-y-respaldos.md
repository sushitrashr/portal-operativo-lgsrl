# Plan de Pruebas QA, Mantenimiento y Respaldos — Portal Operativo LG SRL

## 1. Cobertura de Pruebas Automatizadas (73 Casos)

El repositorio incluye 4 suites ejecutables por línea de comandos sin depender de servicios externos (sobre SQLite en memoria equivalente al esquema de [database/schema.sql](../database/schema.sql)):

| Suite | Archivo | Casos | Cobertura Principal |
| --- | --- | --- | --- |
| **Etapa 1** | `tests/etapa1_verify.php` | 27 | Bloqueo sin sesión (`302`/`401`), registro público bloqueado (`403`), CSRF, contraseñas/inactivos, permisos `admin`/`supervisor`/`visualizador`, invalidación inmediata al desactivar usuario. |
| **Etapa 2** | `tests/etapa2_verify.php` | 13 | CRUD usuarios + `usuario_proyectos`, protección contra auto-desactivación de `admin`, CRUD proyectos y cambio de estado, CRUD equipos y bloqueo `403` para no-admin. |
| **Etapa 3** | `tests/etapa3_verify.php` | 19 | Lector CSV (BOM + `;`) y XLSX nativo sin `ZipArchive`, guardado 100% manual (`archivo_telemetria_id = NULL`), guardado con CSV/XLSX sin sobrescribir datos manuales, bloqueo de proyectos pendientes/no asignados y archivos prohibidos (`.php`). |
| **Etapa 4** | `tests/etapa4_verify.php` | 14 | Comparativa intermensual, ciclos de 21 días, rango personalizado, filtros por estado/proyecto, combinación manual + telemetría, alcance por rol y API `/api/dashboard/analytics`. |

### Cómo ejecutar todas las pruebas y verificación de sintaxis
```powershell
C:\xampp\php\php.exe tests/etapa1_verify.php
C:\xampp\php\php.exe tests/etapa2_verify.php
C:\xampp\php\php.exe tests/etapa3_verify.php
C:\xampp\php\php.exe tests/etapa4_verify.php
powershell -ExecutionPolicy Bypass -File scripts/verify-and-push.ps1 -DryRun
```

---

## 2. Flujo de Control de Cambios en Git

1. Nunca incluir archivos `.env` ni cargas reales en `storage/uploads/` dentro de un commit (protegidos por `.gitignore` y validados por `scripts/verify-and-push.ps1`).
2. Antes de subir cambios a `main`, ejecutar las 4 suites de prueba y la validación de sintaxis PHP (`php -l`).
3. Usar commits descriptivos por módulo (`feat(...)`, `fix(...)`, `docs(...)`, `chore(...)`) y actualizar `CHANGELOG.md` en cada nueva versión desplegable.

---

## 3. Política de Respaldos en Producción (cPanel)

Dado que el código vive en GitHub, los únicos elementos vivos que deben respaldarse periódicamente en el servidor cPanel son:

1. **Base de datos MySQL (`tuusuario_portal_dev`):**
   - Exportar respaldo `.sql` semanal (o diario en operación continua) desde **cPanel → Backup** o **phpMyAdmin → Export**.
2. **Archivos de telemetría (`storage/uploads/`):**
   - Copiar o incluir la carpeta `storage/uploads/` en los respaldos programados de cPanel.
3. **Archivo `.env` del servidor:**
   - Guardar una copia en un gestor de contraseñas seguro de la empresa (nunca en GitHub).

---

## 4. Checklist de Recepción y Puesta en Marcha (Para el Dueño)

- [ ] Acceso otorgado al repositorio `https://github.com/sushitrashr/portal-operativo-lgsrl.git`.
- [ ] Subdominio aislado creado en cPanel (`dev-portal.grupolgsrl.com`) sin tocar `grupolgsrl.com` (SiteJet Builder).
- [ ] Certificado SSL/AutoSSL emitido y redirección HTTPS forzada activada.
- [ ] Base de datos MySQL y usuario dedicado creados con `ALL PRIVILEGES`.
- [ ] Scripts `database/schema.sql` y `database/seed.sql` importados en phpMyAdmin.
- [ ] Archivo `.env` configurado en producción (`APP_ENV=production`, `COOKIE_SECURE=true`).
- [ ] Verificación de `https://dev-portal.grupolgsrl.com/health` (`ok: true`, `https: true`, `pdo_mysql: true`).
- [ ] Contraseña inicial del `admin` (`AdminLGSRL2026!`) cambiada inmediatamente en `/admin/usuarios`.
- [ ] Prueba final en producción: 1 reporte manual + 1 reporte con `.csv`/`.xlsx` reflejados en `/dashboard`.
