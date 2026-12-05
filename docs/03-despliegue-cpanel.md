# Guía de Despliegue en cPanel (Entorno Aislado)

Esta guía asegura que `grupolgsrl.com` (publicado con SiteJet Builder) permanezca completamente intacto. Si en algún momento se requiere reiniciar o borrar el entorno de pruebas, basta con eliminar su carpeta y su base de datos dedicada.

---

## 1. Crear el Subdominio Aislado en cPanel

1. Ingresa a **cPanel → Dominios (Domains)** → **Create A New Domain**.
2. En **Domain**, escribe: `dev-portal.grupolgsrl.com` *(o el subdominio de pruebas elegido)*.
3. **Desmarca** *"Share document root (/home/tuusuario/public_html)"*.
4. En **Document Root**, asigna una carpeta aislada dedicada, preferiblemente apuntando a `public/`:
   `/home/tuusuario/dev-portal.grupolgsrl.com/public`
   *(Nota: incluso si el Document Root quedara en `/home/tuusuario/dev-portal.grupolgsrl.com`, el `.htaccess` de la raíz bloquea `src/`, `database/`, `storage/`, `docs/`, `tests/`, `scripts/`, `.env` y `.git/` y redirige a `public/`).*
5. Haz clic en **Submit**.

## 2. Activar SSL / HTTPS Obligatorio

1. Ingresa a **cPanel → SSL/TLS Status**.
2. Selecciona `dev-portal.grupolgsrl.com` y pulsa **Run AutoSSL**.
3. Verifica que aparezca el candado verde (certificado emitido).
4. En **cPanel → Domains**, activa **Force HTTPS Redirect** para `dev-portal.grupolgsrl.com`.

## 3. Crear Base de Datos MySQL Exclusiva e Importar Tablas

1. Ingresa a **cPanel → Manage My Databases** (o *MySQL Databases*).
2. Crea una base de datos exclusiva, por ejemplo: `tuusuario_portal_dev`.
3. Crea un usuario MySQL exclusivo con contraseña robusta, por ejemplo: `tuusuario_portalusr`.
4. En **Add User To Database**, asigna el usuario a la base de datos con **ALL PRIVILEGES**.
5. Abre **cPanel → phpMyAdmin**, selecciona `tuusuario_portal_dev` e importa en orden:
   1. `database/schema.sql` (estructura relacional completa).
   2. `database/seed.sql` (usuario `admin` inicial, 4 proyectos de ejemplo y 12 equipos del catálogo).

## 4. Clonar Repositorio y Configurar `.env`

1. En **cPanel → Git Version Control**, clona el repositorio en `/home/tuusuario/dev-portal.grupolgsrl.com` (rama `main`) o sube el contenido del repositorio mediante **File Manager**.
2. Crea el archivo `/home/tuusuario/dev-portal.grupolgsrl.com/.env` tomando como base `.env.example`:
   ```env
   APP_ENV=production
   APP_NAME="Portal Operativo LG SRL"
   APP_URL=https://dev-portal.grupolgsrl.com
   APP_TIMEZONE=America/Lima

   DB_HOST=localhost
   DB_PORT=3306
   DB_DATABASE=tuusuario_portal_dev
   DB_USERNAME=tuusuario_portalusr
   DB_PASSWORD=TU_PASSWORD_MYSQL_SEGURO

   SESSION_NAME=LGSRL_PORTAL_SESS
   SESSION_LIFETIME_MIN=480
   COOKIE_SECURE=true
   UPLOAD_MAX_MB=10
   ```
3. Verifica que la carpeta `storage/uploads/` tenga permisos de escritura (`0750` o `0755`) y conserve su archivo `.htaccess` (`Require all denied`).

## 5. Verificación Final en Vivo

1. Abre `https://dev-portal.grupolgsrl.com/health` → debe responder JSON `"ok": true` con `"https": true` y `"pdo_mysql": true`.
2. Abre `https://dev-portal.grupolgsrl.com` → debe cargar `/login` por HTTPS sin enlace de registro público.
3. Ingresa con el usuario inicial (`admin` / `AdminLGSRL2026!`) y **cambia inmediatamente la contraseña** desde **Usuarios → Editar**.
4. Crea las cuentas reales (`supervisor`, `operador`, `visualizador`), asigna proyectos activos y valida:
   - Un reporte diario manual sin adjuntar CSV/XLSX.
   - Un reporte diario con CSV o XLSX adjunto.
   - La visualización de ambos en `/dashboard` (ciclos y comparativa mensual).
5. Confirma que `https://grupolgsrl.com` (SiteJet Builder) sigue funcionando normalmente sin cambios.
