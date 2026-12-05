# Portal Operativo y de Producción — Grupo LG SRL

Sistema web operativo y de producción para control de proyectos, catálogo de equipos, reportes diarios manuales, carga opcional de telemetría (`.csv` / `.xlsx`) y comparativas visuales por día, ciclo (2–3 semanas) y mes.

> **Alcance:** Exclusivamente operativo y de producción. No gestiona información contable ni financiera.

---

## Stack Tecnológico

- **Backend:** PHP 8.x (compatible nativamente con cPanel y XAMPP local, sin dependencias Composer obligatorias)
- **Base de datos:** MySQL 8.0 / MariaDB 10.4+ (PDO con sentencias preparadas)
- **Frontend:** HTML5, CSS3 (paleta corporativa Grupo LG SRL: `#3D332A`, `#111111`, `#F8B133`, `#FFFFFF`) y gráficos interactivos en Canvas (`public/assets/js/dashboard-charts.js`)
- **Aislamiento:** Diseñado para desplegarse en un subdominio aislado en cPanel (ej. `dev-portal.grupolgsrl.com`) sin afectar `grupolgsrl.com` (SiteJet Builder).

---

## Estructura del Repositorio

```text
├── .env.example              # Plantilla de configuración (no subir .env real)
├── .gitignore                # Exclusiones de secretos, uploads y temporales
├── .htaccess                 # Protección de carpetas internas en Apache/cPanel
├── database/
│   ├── schema.sql            # Estructura relacional MySQL completa (7 tablas)
│   └── seed.sql              # Admin inicial, proyectos base y catálogo de 12 equipos
├── docs/
│   ├── 01-auditoria-requisitos.md   # Especificación base de auditoría
│   ├── 02-modelo-relacional.md      # Diagrama ER y reglas de integridad
│   ├── 03-despliegue-cpanel.md      # Guía paso a paso para cPanel + phpMyAdmin
│   ├── 04-acta-proyecto-y-alcance.md # Acta, alcance, WBS y matriz de riesgos
│   ├── 05-arquitectura-y-seguridad.md # Arquitectura por capas, matriz RBAC y controles
│   ├── 06-manual-usuario.md         # Manual operativo para admin, supervisor y visualizador
│   └── 07-qa-mantenimiento-y-respaldos.md # Plan QA, backups y checklist de entrega
├── CHANGELOG.md              # Registro formal de versiones y hitos
├── public/
│   ├── .htaccess             # Reglas HTTPS, cabeceras de seguridad y front-controller
│   ├── assets/               # CSS corporativo y gráficos Canvas sin dependencias
│   └── index.php             # Punto de entrada web (App)
├── scripts/
│   └── verify-and-push.ps1   # Verificación previa de secretos y sintaxis PHP
├── src/
│   ├── Admin/                # CRUD exclusivo de usuarios, proyectos y equipos
│   ├── Analytics/            # Métricas diarias, ciclos de 2–3 semanas e intermensuales
│   ├── Auth/                 # Login cerrado, RBAC y middleware
│   ├── Controllers/          # Controladores HTTP
│   ├── Reports/              # Reportes diarios manuales y flujo opcional
│   ├── Support/              # Env, Database, Session, Csrf, Response
│   ├── Telemetry/            # Lector CSV/XLSX nativo y almacenamiento seguro
│   └── Views/                # Vistas PHP con paleta LG SRL
├── storage/
│   ├── logs/                 # Registros internos protegidos
│   └── uploads/              # Almacenamiento aislado de CSV/XLSX (.htaccess deny)
└── tests/                    # Suites automatizadas (etapa1..4_verify.php)
```

---

## Inicio Rápido Local (XAMPP)

1. Copiar `.env.example` a `.env` y ajustar credenciales locales (`COOKIE_SECURE=false` en `http://127.0.0.1:8080`).
2. Iniciar **MySQL** en XAMPP.
3. Crear la base de datos `grupolgsrl_portal_dev` en phpMyAdmin e importar:
   - `database/schema.sql`
   - `database/seed.sql`
4. Levantar servidor local desde la raíz del proyecto:
   ```powershell
   C:\xampp\php\php.exe -S 127.0.0.1:8080 -t public
   ```
5. Abrir `http://127.0.0.1:8080`.
   - **Acceso inicial de desarrollo:** usuario `admin` / contraseña `AdminLGSRL2026!` *(cámbiala en `/admin/usuarios` al ingresar)*.

---

## Verificación Automatizada

```powershell
C:\xampp\php\php.exe tests/etapa1_verify.php
C:\xampp\php\php.exe tests/etapa2_verify.php
C:\xampp\php\php.exe tests/etapa3_verify.php
C:\xampp\php\php.exe tests/etapa4_verify.php
powershell -ExecutionPolicy Bypass -File scripts/verify-and-push.ps1 -DryRun
```

---

## Documentación y Despliegue

- **[Documento Completo del Proyecto en PDF](docs/DOCUMENTO-COMPLETO-PROYECTO-LG-SRL.pdf)** *(expediente consolidado listo para descargar o imprimir)*
- [Auditoría de Requisitos](docs/01-auditoria-requisitos.md)
- [Modelo Relacional MySQL](docs/02-modelo-relacional.md)
- [Guía de Despliegue en cPanel](docs/03-despliegue-cpanel.md)
- [Acta de Constitución, Alcance y Riesgos](docs/04-acta-proyecto-y-alcance.md)
- [Arquitectura de Software y Seguridad](docs/05-arquitectura-y-seguridad.md)
- [Manual de Usuario Operativo](docs/06-manual-usuario.md)
- [Plan QA, Mantenimiento y Respaldos](docs/07-qa-mantenimiento-y-respaldos.md)
- [Registro de Cambios (CHANGELOG)](CHANGELOG.md)
