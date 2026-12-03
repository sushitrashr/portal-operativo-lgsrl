# Portal Operativo y de Producción — Grupo LG SRL

Sistema web operativo y de producción para control de proyectos, catálogo de equipos, reportes diarios manuales, carga opcional de telemetría (`.csv` / `.xlsx`) y comparativas visuales por día, ciclo (2–3 semanas) y mes.

> **Alcance:** Exclusivamente operativo y de producción. No gestiona información contable ni financiera.

---

## Stack Tecnológico

- **Backend:** PHP 8.x (compatible nativamente con cPanel y XAMPP local)
- **Base de datos:** MySQL 8.0 / MariaDB 10.4+ (PDO con sentencias preparadas)
- **Frontend:** HTML5, CSS3 (identidad visual Grupo LG SRL: `#3D332A`, `#111111`, `#F8B133`, `#FFFFFF`), JavaScript y Chart.js
- **Aislamiento:** Diseñado para desplegarse en un subdominio aislado en cPanel (ej. `dev-portal.grupolgsrl.com`) sin afectar `grupolgsrl.com` (SiteJet Builder).

---

## Estructura del Repositorio

```text
├── .env.example              # Plantilla de configuración (no subir .env real)
├── .gitignore                # Exclusiones de secretos, uploads y temporales
├── .htaccess                 # Protección de carpetas privadas en Apache/cPanel
├── database/
│   ├── schema.sql            # Estructura relacional MySQL completa
│   └── seed.sql              # Datos iniciales (admin base, proyectos y equipos)
├── docs/
│   ├── 01-auditoria-requisitos.md
│   └── 03-despliegue-cpanel.md
├── public/
│   ├── .htaccess             # Reglas HTTPS, seguridad y front-controller
│   └── index.php             # Punto de entrada web (actualmente verificación Paso 1)
├── src/                      # Núcleo de aplicación PHP (Auth, RBAC, Módulos)
└── storage/
    ├── logs/                 # Registros internos protegidos
    └── uploads/              # Almacenamiento aislado de CSV/XLSX
```

---

## Inicio Rápido Local (XAMPP)

1. Copiar `.env.example` a `.env` y ajustar los datos locales de MySQL.
2. Iniciar Apache y MySQL en XAMPP.
3. Crear la base de datos `grupolgsrl_portal_dev` en phpMyAdmin o CLI e importar:
   - `database/schema.sql`
   - `database/seed.sql`
4. Levantar servidor local rápido desde la carpeta del proyecto:
   ```powershell
   C:\xampp\php\php.exe -S 127.0.0.1:8080 -t public
   ```
5. Abrir `http://127.0.0.1:8080`.

---

## Despliegue en cPanel (Subdominio Aislado)

Consulta la guía paso a paso en [docs/03-despliegue-cpanel.md](docs/03-despliegue-cpanel.md).
