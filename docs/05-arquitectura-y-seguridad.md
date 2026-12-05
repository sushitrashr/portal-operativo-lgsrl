# Arquitectura de Software y Seguridad — Portal Operativo LG SRL

## 1. Arquitectura General por Capas

El sistema utiliza una arquitectura modular en **PHP 8.x** orientada a despliegue directo en **Apache / cPanel** sin requerir gestor de paquetes en producción ni servidor Node.js permanente:

```mermaid
flowchart TD
    Browser["Navegador (Oficina / Campo)"] --> Apache["Apache / cPanel (.htaccess + HTTPS)"]
    Apache --> Entry["public/index.php (Front Controller)"]
    Entry --> Router["src/App.php (Enrutador Central)"]
    Router --> Guard["src/Auth/Middleware.php (Sesión + RBAC)"]
    Guard --> Ctrl["Controladores (Auth, Admin, Report, Dashboard)"]
    Ctrl --> Svc["Servicios (AuthService, AdminService, ReportService, TelemetryService, DashboardService)"]
    Svc --> DB["PDO MySQL / MariaDB (src/Support/Database.php)"]
    Svc --> Storage["storage/uploads/ (CSV / XLSX aislados)"]
    Ctrl --> Views["src/Views/ + public/assets/ (CSS LG SRL + Canvas Charts)"]
```

---

## 2. Descripción de Módulos (`src/`)

| Carpeta / Archivo | Responsabilidad |
| --- | --- |
| `src/bootstrap.php` | Autoloader PSR-4 nativo para el namespace `App\`. |
| `src/App.php` | Normalización de rutas, bloqueo de registro público, `/health` y despacho por método HTTP. |
| `src/Support/Env.php` | Carga segura de variables desde `.env` sin sobrescribir variables reales del entorno. |
| `src/Support/Database.php` | Conexión única `PDO` (`utf8mb4`, `ERRMODE_EXCEPTION`, `EMULATE_PREPARES => false`). |
| `src/Support/Session.php` | Sesión endurecida (`use_strict_mode=1`, `httponly`, `samesite=Lax`, `secure` en HTTPS, timeout por inactividad). |
| `src/Support/Csrf.php` | Tokens aleatorios de 32 bytes (`random_bytes`) verificados con `hash_equals`. |
| `src/Support/Response.php` | Respuestas `html`, `json` y `redirect` desacopladas + escape XSS (`Response::e()`). |
| `src/Auth/Roles.php` | Definición de roles (`admin`, `supervisor`, `operador`, `visualizador`). |
| `src/Auth/AuthService.php` | Verificación `password_verify` (`bcrypt`), revalidación por petición de `activo = 1` y alcance por proyecto. |
| `src/Auth/Middleware.php` | `requireAuth()` (`302` a `/login` o `401` JSON) y `requireRole()` (`403`). |
| `src/Admin/AdminService.php` | CRUD transaccional de usuarios + `usuario_proyectos`, proyectos/estados y equipos. |
| `src/Reports/ReportService.php` | Validación y persistencia de reportes diarios manuales y vinculación opcional de telemetría. |
| `src/Telemetry/SimpleXlsxReader.php` | Lector tabular `.csv` (`,`, `;`, `\t`, BOM UTF-8) y `.xlsx` (`ZipArchive` o PKZIP + `zlib`). |
| `src/Telemetry/TelemetryService.php` | Validación de archivos, guardado seguro en `storage/uploads/` y extracción de lecturas. |
| `src/Analytics/DashboardService.php` | Agregación diaria, ciclos de 2–3 semanas, comparativa intermensual/inter-periodo y desglose por equipo. |

---

## 3. Matriz de Rutas y Permisos (RBAC en Backend)

| Ruta / Endpoint | Método | Sin Sesión | `visualizador` | `supervisor` / `operador` | `admin` |
| --- | --- | --- | --- | --- | --- |
| `/health` | `GET` | `200` (estado básico sin secretos) | `200` | `200` | `200` |
| `/login` | `GET`, `POST` | `200` / `302` | Redirige a `/dashboard` | Redirige a `/dashboard` | Redirige a `/dashboard` |
| `/logout` | `POST` | `302` a `/login` | `302` (CSRF) | `302` (CSRF) | `302` (CSRF) |
| `/register`, `/registro`, `/signup`, `/api/register` | `*` | `403` | `403` | `403` | `403` |
| `/dashboard` | `GET` | `302` a `/login` | `200` (solo lectura global) | `200` (solo proyectos asignados) | `200` (global) |
| `/api/dashboard/analytics` | `GET` | `401` | `200` (global) | `200` (proyectos asignados) | `200` (global) |
| `/reportes`, `/reportes/ver`, `/api/reportes` | `GET` | `302` / `401` | `200` (global lectura) | `200` (proyectos asignados) | `200` (global) |
| `/reportes/nuevo` | `GET`, `POST` | `302` a `/login` | `403` | `200` / `302` (solo proyectos `activo` asignados) | `200` / `302` (cualquier proyecto `activo`) |
| `/api/telemetria/preview` | `POST` | `401` | `403` | `200` / `422` (CSRF) | `200` / `422` (CSRF) |
| `/admin/usuarios`, `/admin/proyectos`, `/admin/proyectos/estado`, `/admin/equipos` | `GET`, `POST` | `302` a `/login` | `403` | `403` | `200` / `302` (CSRF) |
| `/api/admin/usuarios`, `/api/admin/proyectos/estado` | `GET`, `POST` | `401` | `403` | `403` | `200` / `422` |

---

## 4. Controles de Seguridad Implementados

1. **Bloqueo por defecto:** Todo acceso privado pasa por `Middleware::requireAuth()` y/o `Middleware::requireRole()`.
2. **Invalidación inmediata:** `AuthService::user()` consulta `activo = 1` en base de datos en cada solicitud; si un administrador desactiva una cuenta, su sesión se cierra en la siguiente petición.
3. **Protección contra inyección SQL y XSS:** Consultas `PDO` parametrizadas con `ATTR_EMULATE_PREPARES => false` y escape sistemático mediante `Response::e()`.
4. **Protección CSRF:** Todos los formularios `POST` y la carga previa `/api/telemetria/preview` validan `_csrf` en sesión.
5. **Seguridad en cargas de archivos:** Solo extensiones `.csv` y `.xlsx`, validación de tamaño máximo (`UPLOAD_MAX_MB`), verificación de firma `PK` en `.xlsx`, renombrado aleatorio (`tel_YYYYMMDD_HHIISS_<hex>.<ext>`), almacenamiento fuera de `public/` y bloqueo directo en `storage/uploads/.htaccess`.
6. **Cabeceras de endurecimiento HTTP:** `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin` y `Options -Indexes`.
