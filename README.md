# Prisma Salud

> Guía de instalación local para un computador nuevo con **Windows + XAMPP**.
> Esta guía **no** cubre el despliegue en Hostinger: ese proceso lo maneja el instructor.

## 1. Qué es Prisma Salud

Prisma Salud es una plataforma de gestión de citas médicas que se vende a IPS/EPS. Está construida con Laravel 12 y MariaDB.

El sistema atiende a los roles **Administrador**, **Paciente**, **Médico** y **Farmaceuta** (según `tipo_usuario_id`: 1, 2, 3 y 4), más el **superadmin**, que se autentica desde la tabla `users`. La sesión es la nativa de PHP (`session_start()` y `$_SESSION`), no el `Auth` de Laravel.

## 2. Requisitos

Versiones que pide el proyecto (ver `composer.json`, `package.json`, `.env.example`, el workflow de CI y la documentación de DBA):

| Herramienta | Versión |
|---|---|
| PHP | **8.2 o superior** (`composer.json`: `^8.2`; el CI usa 8.2) |
| Extensiones PHP | `pdo_mysql`, `mbstring`, `bcmath`, `intl`, `zip`, `dom`, `curl`, `fileinfo` |
| MariaDB | **10.4** (la que trae XAMPP y la que usa el CI) |
| Composer | **v2** |
| Node.js | **22** en el CI; Vite 7 requiere al menos 20.19 o 22.13 |
| npm | El que instale Node (se usa `npm install` y `npm run build`) |

También se necesita Git y XAMPP con Apache y MySQL/MariaDB iniciados.

## 3. Instalación paso a paso (PowerShell)

Ejecuta estos comandos desde PowerShell, ubicado en la carpeta de XAMPP:

```powershell
cd C:\xampp\htdocs
git clone https://github.com/JoseLopez42/Prismasalud.git Prismasalud
cd C:\xampp\htdocs\Prismasalud
composer install
npm install
npm run build
Copy-Item .env.example .env
```

Si ya existe un `.env`, **no lo sobrescribas**: guárdalo y vuelve a colocarlo después de copiar el ejemplo.

Edita el `.env` recién creado con los valores de tu equipo: `APP_NAME`, `APP_URL`, `DB_DATABASE` (por defecto `unoa`), `DB_USERNAME=prisma_app`, `DB_PASSWORD` y las variables `DB_MIGRATE_USERNAME` / `DB_MIGRATE_PASSWORD`. No subas este archivo al repositorio.

Crea las bases de datos (desde phpMyAdmin o `mysql -u root`):

```sql
CREATE DATABASE unoa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE prisma_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Crea el usuario de la aplicación según [`docs/DBA-03_seguridad.md`](docs/DBA-03_seguridad.md): la app entra con `prisma_app@localhost` y solo tiene `SELECT, INSERT, UPDATE, DELETE` sobre `unoa.*`:

```sql
CREATE USER 'prisma_app'@'localhost' IDENTIFIED BY '<clave>';
GRANT SELECT, INSERT, UPDATE, DELETE ON unoa.* TO 'prisma_app'@'localhost';
```

Sustituye `<clave>` por una clave propia y guárdala solo en tu `.env` local. Las migraciones y las pruebas usan un usuario con permisos de esquema (en local, `root`), configurado en `DB_MIGRATE_*` y en `phpunit.xml`. Si tu MariaDB local tiene otra contraseña para `root`, ajústala en tu `.env` y en la configuración local de pruebas, sin subirla a Git.

## 4. APP_KEY (importante)

> [!WARNING]
> `APP_KEY` cifra los datos sensibles de los beneficiarios y de la historia clínica (ver `docs/DBA-03_seguridad.md`).

- Con una base **vacía**, puedes generar una clave nueva una sola vez: `php artisan key:generate`.
- Si vas a **restaurar un respaldo con datos**, debes usar el **MISMO `APP_KEY`** con que se cifraron esos datos. Si se pierde o se cambia, los datos quedan ilegibles y no se pueden recuperar. En ese caso, copia la clave desde el respaldo seguro del entorno original.
- Para **rotar** la clave sin perder acceso a lo ya cifrado, coloca la clave anterior en `APP_PREVIOUS_KEYS` (separadas por coma si hay varias) antes de cambiar `APP_KEY`. Así Laravel puede descifrar los valores antiguos mientras se vuelven a guardar con la nueva. Conserva esas claves hasta que todo el dato cifrado esté actualizado.
- Nunca ejecutes `key:generate` sobre una base que ya tenga datos.
- **`APP_KEY`, la clave de base de datos y cualquier secreto se guardan solo en el `.env` local. El `.env` está en `.gitignore`: nunca lo subas al repositorio ni lo envíes por correo o chat.**

## 5. Migraciones

Todas las migraciones se ejecutan con:

```powershell
php artisan migrate --database=migraciones
```

Hay dos conexiones a propósito (ver `config/database.php` y `docs/DBA-03_seguridad.md`):

- `mysql`: la usa la aplicación con `prisma_app`, que solo puede leer y escribir datos (`SELECT, INSERT, UPDATE, DELETE`). No puede crear ni modificar tablas.
- `migraciones`: la usan solo los comandos de esquema, con `DB_MIGRATE_USERNAME` / `DB_MIGRATE_PASSWORD` (si no están definidos, cae a `DB_USERNAME` / `DB_PASSWORD`). Por eso `php artisan migrate` debe llevar `--database=migraciones`.

Las migraciones deben tener `up()` y `down()` funcionales. No edites la base a mano ni modifiques migraciones ya ejecutadas: crea una nueva. Los registros clínicos no se borran físicamente: se usa borrado lógico con `activo = 0`.

Los seeders son **solo para local**:

```powershell
php artisan db:seed
```

`DatabaseSeeder` llama a `AdminPruebaSeeder`, que es **exclusivo de desarrollo**: crea un usuario administrador de prueba. Sus credenciales están en el propio archivo `database/seeders/AdminPruebaSeeder.php`; no las copies a un entorno con datos reales ni las publiques en la documentación.

## 6. Cómo ejecutar el proyecto en local

1. Inicia **Apache** y **MySQL/MariaDB** desde el panel de XAMPP.
2. Deja el proyecto en `C:\xampp\htdocs\Prismasalud` (con `npm run build` ya ejecutado).
3. Abre en el navegador:

   - Si el DocumentRoot de Apache apunta a la carpeta `public` de Laravel: `http://localhost` (coincide con el `APP_URL` del ejemplo).
   - Si usas la ruta por defecto de XAMPP sin virtual host: `http://localhost/Prismasalud/public` y ajusta `APP_URL` en el `.env` a esa misma URL.

Si cambias `APP_URL`, ejecuta `php artisan config:clear` para que se refleje.

## 7. Pruebas

Las pruebas **siempre** usan la base `prisma_test` con MariaDB, nunca SQLite ni la base de trabajo (`unoa` / `unoa_pruebas`): `RefreshDatabase` borra las tablas. En `phpunit.xml`, `DB_CONNECTION` y `DB_DATABASE` llevan `force="true"` y fijan `migraciones` / `prisma_test` como candado de seguridad. Los demás valores de conexión (`DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD`) no llevan `force`, para que el CI pueda usar su propio MariaDB.

Antes de correr las pruebas, limpia la configuración en caché: con `bootstrap/cache/config.php` presente, `tests/bootstrap.php` lanza un error a propósito porque la caché podría apuntar a la base real.

```powershell
php artisan config:clear
php artisan test
```

## 8. Forma de trabajar

- Trabaja **una sola tarea `REC-XX` a la vez** y no cambies nada fuera de esa tarea.
- Nunca trabajes directo en `master`: crea una rama por tarea desde `master` (por ejemplo, `paula-rec11`) y abre un **PR a `master` con el CI en verde** (`.github/workflows/ci.yml`).
- Los mensajes de commit empiezan por el código de la tarea, por ejemplo `REC-03: licencia en todas las rutas`. Para documentación o configuración que no es de una REC se usa `DOC:` o `SETUP:`.
- Código y comentarios en español. Si un cambio toca `ConsultaMedicaController`, `FarmaciaController` o `UsuarioCitaController`, avisa a Paula y José, que trabajan en esos archivos.
- Para las reglas completas de sesión, base de datos, seguridad y pruebas, lee [`AGENTS.md`](AGENTS.md). El agente no hace `git push` ni merge: eso lo hacen Paula o José a mano.

## 9. Documentación

- [DBA-02 — Política de respaldo y restauración](docs/DBA-02_respaldos.md)
- [DBA-03 — Mínimo privilegio, auditoría clínica y cifrado de datos sensibles](docs/DBA-03_seguridad.md)
- [DBA-08 — Identidad de personas](docs/DBA-08_identidad.md)
- [DBA-09 — Ciclo de vida de bitácoras y fechas](docs/DBA-09_ciclo_de_vida.md)
- [Diccionario de datos](docs/diccionario_datos.md)
- [Triggers de la base](docs/triggers.md)
- [Diagrama entidad-relación (DBML)](docs/diagrama_er.dbml)

## 10. Normas aplicables

- **Ley 1581 de 2012**: protección de datos personales y sensibles.
- **Resolución 839 de 2017**: conservación de la historia clínica.
- **Ley 2015 de 2020**: historia clínica electrónica interoperable.

En consecuencia, no escribas datos clínicos, contraseñas, códigos de recuperación ni datos de tarjeta en logs ni en respuestas; los pagos pasan siempre por `App\Services\Pagos\PasarelaPago` y el servidor nunca recibe datos de tarjeta (REC-05).
