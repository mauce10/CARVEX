# CARVEX — base inicial

Aplicación web PHP + MySQL/MariaDB para gestión comercial. Esta entrega es un esqueleto inicial con login, sesión, protección CSRF, conexión PDO y panel conceptual. **Todavía no es un sistema de ventas terminado.**

## Requisitos
- PHP 8.2+ recomendado.
- MySQL 8 o MariaDB compatible.
- Extensiones PHP: pdo_mysql, mbstring, openssl.
- Apache con mod_rewrite opcional.

## Instalación local con XAMPP
1. Copia la carpeta `CARVEX` dentro de `C:\xampp\htdocs\`.
2. En phpMyAdmin, importa `database/carvex.sql`.
3. Copia `config/config.example.php` como `config/config.php`.
4. Ajusta usuario y contraseña de MySQL en `config/config.php`.
5. Si usas XAMPP con la carpeta `htdocs/CARVEX`, abre `http://localhost/CARVEX/public/`.
6. Desde la terminal, en la carpeta CARVEX, ejecuta `php scripts/crear_administrador.php` y escribe una contraseña robusta.
7. Inicia sesión con `admin@carvex.local` y la contraseña que acabas de definir.

## Seguridad antes de publicar
- No publiques `config/`, `scripts/`, `database/` ni `storage/` dentro del directorio público del dominio.
- Configura el document root del dominio/subdominio para que apunte a `CARVEX/public`.
- Usa HTTPS, contraseñas fuertes y un usuario MySQL dedicado (no root).
- Elimina `scripts/crear_administrador.php` del servidor después de crear el usuario.
- Configura copias de seguridad y permisos de archivos.
- No uses datos reales hasta completar pruebas y controles de acceso.

## Estado
Incluye autenticación básica y dashboard inicial. Los módulos de productos, inventario, ventas, caja, clientes, proveedores, reportes y permisos detallados se desarrollarán por etapas. Los datos mostrados en el dashboard son demostrativos.
