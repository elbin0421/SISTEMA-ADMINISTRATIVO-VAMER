# LEEME — Sistema multi-empresa VAMER / SOLDYMEG

## Qué es esto

Tu sistema ahora es multi-empresa con **una sola base de datos** (`vamer_admin`),
un solo login y un selector VAMER / SOLDYMEG en el dashboard.

- Cada usuario ve solo las empresas que tiene permitidas (por defecto, ambas).
- Se cambia de empresa con el selector **sin cerrar sesión ni volver a poner clave**.
- **Nunca se ven las dos empresas juntas en la misma pantalla**: todo lo que
  se lista, crea, edita o imprime es de la empresa activa.
- Todo el historial queda en **VAMER**; SOLDYMEG empieza vacío en lo comercial.
- Los empleados conservan la empresa que ya tenían (6 en SOLDYMEG, 33 en VAMER).
- Correlativos y códigos únicos son **por empresa** (la primera cotización,
  factura u OT de SOLDYMEG empieza en 001). El CAI es por empresa.
- Las cotizaciones y facturas salen con el encabezado de **la empresa del
  documento**, tomado de la tabla `empresas` (nombre comercial, RTN,
  dirección, teléfono, correo y logo). Se edita en Administración > Empresa.

## Orden de despliegue en producción (OBLIGATORIO)

La base de datos está en producción. **Nada se cambia a mano en la base**:
todo cambio de estructura va por migración.

1. **Respaldo completo** de la base de datos y de la carpeta `admin/` antes
   de tocar nada.
2. Correr `dbd/migracion_multiempresa_v1.sql` **UNA SOLA VEZ**, con la base
   `vamer_admin` seleccionada (phpMyAdmin > Importar, o `mysql`).
3. Correr `dbd/migracion_multiempresa_v2.sql` **UNA SOLA VEZ**, igual.
4. Subir el código nuevo (esta carpeta `admin/` completa).
5. Probar (ver abajo).

> Las migraciones son **idempotentes**: si ya se corrió la v1 vieja en este
> servidor, o si se corre dos veces por error, no duplican ni borran nada.
> Cada cambio revisa primero si ya existe. Funcionan en MySQL y en MariaDB.

## Cómo probar

- Entra con tu usuario: debes caer en **VAMER** y ver todo como antes
  (clientes, facturas, cotizaciones, etc.).
- Cambia a **SOLDYMEG** con el selector junto al logo: todo debe salir en 0
  o vacío (clientes 0, facturas 0, dashboard en 0).
- Crea un cliente de prueba en SOLDYMEG: no debe aparecer al volver a VAMER.
- Abre una factura de VAMER estando en SOLDYMEG: debe decir que no existe.
- Genera el PDF de una cotización de VAMER: debe salir con el membrete de
  VAMER (VENTAS AMERICA S. DE R.L, Calpules, a dos cuadras de CA-13).
- Borra el cliente de prueba después.
- Consultas de verificación (phpMyAdmin > SQL, solo lectura):
  - `SELECT COUNT(*) FROM usuario_empresas;` → 18 (9 usuarios × 2 empresas).
  - `SELECT empresa_id, COUNT(*) FROM empleados GROUP BY empresa_id;` → 1: 6, 2: 33.
  - `SELECT id_empresa, nombre_comercial, rtn, direccion, correo, logo FROM empresas;`
    → VAMER con todos los datos; SOLDYMEG solo con su nombre comercial.
  - `SELECT COUNT(*) FROM (SELECT empresa_id FROM clientes UNION ALL SELECT empresa_id FROM facturas UNION ALL SELECT empresa_id FROM cotizaciones UNION ALL SELECT empresa_id FROM ordenes_trabajo) t WHERE empresa_id IS NULL;` → 0.

## 2b. Completar los datos de SOLDYMEG

En Administración > Empresa (solo Administrador), cambia primero a SOLDYMEG
con el selector y luego llena: nombre comercial, RTN, dirección, teléfono,
correo y logo. Esos datos salen en sus cotizaciones y facturas. **Sin RTN y
sin CAI, SOLDYMEG no puede facturar**: el CAI se registra en el módulo CAI.

## 2c. Mover los empleados de SOLDYMEG

Hoy hay 6 empleados con empresa SOLDYMEG. Los que deben quedar ahí se
mueven a mano (Empleados > editar > empresa). Los demás quedan en VAMER.

## 2d. Quién ve cada empresa (opcional)

En Usuarios > editar > "Empresas que puede ver" se quitan empresas a los
usuarios que no deban ver las dos. Por defecto todos ven ambas.

## Si da "Forbidden / 403" al abrirlo

- Entra por la carpeta, no por un archivo viejo: `tu-dominio.com/admin/`
  (el `index.php` te lleva al login). Si entras directo a `login.html`
  también funciona.
- Revisa los permisos en el administrador de archivos del hosting:
  carpetas en **755** y archivos en **644**. Si al descomprimir quedaron
  en 770/660, el servidor los niega. Este ZIP ya viene con 755/644.
- Si lo subiste dentro de otra carpeta (por ejemplo `admin/admin/`),
  mueve el contenido para que `login.html` quede en `.../admin/login.html`.
- El `.htaccess` de la raíz solo bloquea `config/`, `models/` y
  `helpers/`; no bloquea el login ni el dashboard.

## Si da {"error":"Error de conexión a la base de datos."}

Ese error es de `config/db.php`: el sistema no pudo entrar a MySQL
con los datos que trae el archivo (base `vamer_admin`, usuario
`root`, sin clave). En el hosting esos datos son otros:

1. En el panel del hosting (cPanel > Bases de datos MySQL) verifica
   que la base existe y que el usuario tiene permiso sobre ella.
   Anota el nombre exacto de la base, el usuario y la clave. En
   hosting compartido suelen llevar prefijo (ej:
   `miusuario_vamer_admin`), no son `vamer_admin` / `root`.
2. Abre `config/db.php` en el administrador de archivos y cambia
   los 4 valores por los tuyos:
   `DB_HOST` (casi siempre `127.0.0.1` o `localhost`),
   `DB_NAME` (el nombre exacto de tu base),
   `DB_USER` (tu usuario de MySQL),
   `DB_PASS` (tu clave de MySQL).
3. Las migraciones v1 y v2 deben correrse sobre ESA base (la que
   pusiste en `DB_NAME`), con la base seleccionada en phpMyAdmin.

## Limitaciones (ya conocidas)

- El archivo `.sql` de respaldo contiene **ambas empresas** (la base es
  una sola): la separación en respaldos es por nombre de archivo
  (`vamer_backup_…` / `soldymeg_backup_…`), carpeta `backups/<empresa>/`,
  carpeta de Drive y registro en `backup_historial`. Una restauración
  completa restaura ambas.
- `ficha.php` es pública por token QR, sin sesión, y muestra el carnet
  de su empresa sin filtro (a propósito: el token identifica un único
  carnet).
- Roles y permisos son globales; lo que cambia por usuario es qué
  empresas puede ver (`usuario_empresas`).
- Correr una migración dos veces da error solo si se edita a mano; tal
  como viene, es idempotente y no da error.
- Los archivos `scripts/multiempresa_instalar.php` y
  `scripts/aplicar_sql_todas.php` se ignoran y se pueden eliminar:
  no forman parte del despliegue.
