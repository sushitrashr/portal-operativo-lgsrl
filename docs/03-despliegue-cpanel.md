# Guía de Despliegue en cPanel — Paso 1 (Entorno Aislado)

Esta guía asegura que `grupolgsrl.com` (publicado con SiteJet Builder) permanezca completamente intacto.

---

## 1. Crear el Subdominio Aislado en cPanel

1. Ingresa a **cPanel → Dominios (Domains)** → **Create A New Domain**.
2. En **Domain**, escribe: `dev-portal.grupolgsrl.com`
3. **Desmarca** *"Share document root (/home/tuusuario/public_html)"*.
4. En **Document Root**, asigna una carpeta aislada fuera de `public_html` (o dedicada), por ejemplo:
   `/home/tuusuario/dev-portal.grupolgsrl.com/public`
   *(Si cPanel crea `/home/tuusuario/dev-portal.grupolgsrl.com`, luego en **Manage** puedes apuntar su Document Root a `.../public`, o usar el `.htaccess` raíz incluido en el proyecto).*
5. Haz clic en **Submit**.

## 2. Activar SSL / HTTPS Obligatorio

1. Ingresa a **cPanel → SSL/TLS Status**.
2. Selecciona `dev-portal.grupolgsrl.com` y pulsa **Run AutoSSL**.
3. Verifica que aparezca el candado verde (DV Certificate emitido).
4. En **cPanel → Domains**, activa **Force HTTPS Redirect** para `dev-portal.grupolgsrl.com`.

## 3. Crear Base de Datos MySQL Exclusiva

1. Ingresa a **cPanel → Manage My Databases** (o *MySQL Databases*).
2. Crea una base de datos nueva, por ejemplo: `tuusuario_portal_dev`.
3. Crea un usuario MySQL exclusivo (con contraseña robusta), por ejemplo: `tuusuario_portalusr`.
4. En **Add User To Database**, asigna el usuario a la base de datos con **ALL PRIVILEGES**.
5. Abre **cPanel → phpMyAdmin** y verifica que `tuusuario_portal_dev` existe y está vacía (Verificación Paso 1).
   - Para el Paso 2, importarás en ella `database/schema.sql` y `database/seed.sql`.

## 4. Subir el Código y Configurar `.env`

- Opción A (recomendada): En **cPanel → Git Version Control**, clonar tu repositorio remoto dentro de `/home/tuusuario/dev-portal.grupolgsrl.com`.
- Opción B: Comprimir el repositorio (sin `.git` ni `.env`) y extraerlo en esa carpeta desde **File Manager**.
- Crear el archivo `.env` en `/home/tuusuario/dev-portal.grupolgsrl.com/.env` a partir de `.env.example` con los datos reales de MySQL creados en el punto 3.

## 5. Verificación Paso 1

- Abre `https://dev-portal.grupolgsrl.com` en el navegador: debe cargar con HTTPS válido la pantalla de verificación segura del **Portal Operativo Grupo LG SRL**.
- Confirma que `https://grupolgsrl.com` sigue funcionando normalmente sin cambios.
