# Registro de Cambios (CHANGELOG)

Todos los hitos relevantes del **Portal Operativo y de Producción — Grupo LG SRL** se documentan en este archivo.

## [1.0.0] - 2026-12-04

### Agregado
- **Documentación completa de administración del proyecto (`docs/`):**
  - `docs/04-acta-proyecto-y-alcance.md` (acta, alcance, entregables WBS y matriz de riesgos).
  - `docs/05-arquitectura-y-seguridad.md` (arquitectura en capas, matriz RBAC y controles de seguridad).
  - `docs/06-manual-usuario.md` (manual operativo por rol y diccionario de columnas CSV/XLSX).
  - `docs/07-qa-mantenimiento-y-respaldos.md` (plan de pruebas, control de cambios, respaldos y checklist de entrega).
- **Dashboard operativo y comparativas (`Etapa 4`):**
  - `src/Analytics/DashboardService.php`, `public/assets/js/dashboard-charts.js`, vista actualizada en `src/Views/dashboard/index.php` y endpoint `GET /api/dashboard/analytics`.
  - Filtros por estado de proyecto, proyecto, equipo, ciclo de 14/21 días, mes vs. mes anterior y rango personalizado.
  - Suite `tests/etapa4_verify.php` (14 casos).
- **Reportes diarios manuales y telemetría opcional (`Etapa 3`):**
  - `src/Reports/ReportService.php`, `src/Telemetry/SimpleXlsxReader.php`, `src/Telemetry/TelemetryService.php`, `src/Controllers/ReportController.php` y vistas en `src/Views/reports/`.
  - Guardado manual garantizado sin archivo adjunto + previsualización y parseo `.csv`/`.xlsx` sin depender de `ZipArchive`.
  - Suite `tests/etapa3_verify.php` (19 casos).
- **Módulos de administración (`Etapa 2`):**
  - `src/Admin/AdminService.php`, `src/Controllers/AdminController.php` y vistas en `src/Views/admin/`.
  - CRUD exclusivo `admin` para usuarios/asignaciones, proyectos/estados y catálogo de equipos.
  - Suite `tests/etapa2_verify.php` (13 casos).
- **Núcleo de seguridad, PDO y autenticación cerrada (`Etapa 1`):**
  - `src/App.php`, `src/Support/*`, `src/Auth/*`, `src/Controllers/AuthController.php`, vistas con paleta corporativa LG SRL (`#3D332A`, `#111111`, `#F8B133`, `#FFFFFF`).
  - Bloqueo total sin sesión, sin registro público (`403`) y protección CSRF.
  - Suite `tests/etapa1_verify.php` (27 casos).
- **Base de proyecto, aislamiento cPanel y esquema MySQL (`Etapa 0`):**
  - `database/schema.sql`, `database/seed.sql`, `.htaccess`, `public/.htaccess`, `storage/uploads/.htaccess`, `.env.example` y `scripts/verify-and-push.ps1`.
