# FilaCero

Sistema web de gestión de turnos para ventanillas y módulos de atención escolar (Proyecto 08 · Aplicaciones de Internet · UG DICIS 2026).

## Problema y objetivo

En ventanillas de atención o asesorías, los visitantes suelen amontonarse porque no saben a quién le toca ni cuántas personas faltan. **FilaCero** ordena la atención mediante cuatro vistas principales:

1. **Kiosco y ticket** (`index.php`, `ticket.php`): el visitante elige un servicio activo (con confirmación y estado vacío cuando no hay servicios), recibe un folio consecutivo por día y servicio (`ASE-001`, `CON-001`, etc.), consulta cuántas personas hay antes en la fila y ve a qué ventanilla pasar cuando lo llaman.
2. **Panel del operador** (`panel.php`): cola de turnos pendientes en orden de llegada, filtro opcional por servicio, gestión de máquina de estados (`pendiente` -> `llamado` -> `en_atencion` -> `atendido` o `cancelado`), motivo de cancelación y aviso cuando la cola está vacía.
3. **Pantalla pública de sala** (`pantalla.php`): turno actual en grande, turnos en ventanilla y espera por servicio, actualizada automáticamente cada 3 s vía `pantalla-estado.php`, con aviso de reconexión si se pierde el servidor y campana opcional con Web Audio.
4. **Catálogo de servicios y métricas** (`servicios.php`, `metricas.php`): alta, edición y activación/desactivación de servicios y tablero de métricas diarias (emitidos, en espera, atendidos, cancelados, tiempos promedio y motivos de cancelación) exclusivos para el administrador.

## Alcance y limitaciones

- **MVP incluido (`v1.0.0`):** catálogo de servicios, emisión segura de folios sin duplicados, panel con máquina de estados y bitácora en `atenciones`, pantalla pública en vivo, bloqueo por intentos fallidos, métricas por fecha y suite de pruebas automáticas y manuales.
- **Limitaciones conocidas:**
  - La interfaz carga **Tailwind CSS 4** y **Google Fonts (`Plus Jakarta Sans`)** desde CDN; sin acceso a internet la aplicación sigue operando en HTML semántico sin estilos externos.
  - La base de datos es **SQLite local** pensada para una sola instancia de servidor.
  - El historial de intentos fallidos de login vive en la sesión del navegador (`$_SESSION`), y la pantalla de sala usa sondeo HTTP (polling) en lugar de WebSockets.
  - Fuera de alcance: impresora física de tickets, SMS, notificaciones push y edición de operadores. **No usa API externa porque la ficha no la requiere.**

## Tecnologías

- **Backend:** PHP 8.1+ puro con SQLite (`pdo_sqlite`)
- **Frontend:** HTML5, Tailwind CSS 4 (Play CDN), Google Fonts (`Plus Jakarta Sans`) y JavaScript nativo
- **Control de versiones:** Git + GitHub (`master`, `develop`, `release/1.0.0` y ramas `feature/*`)

## Requisitos y arranque rápido (desde cero)

1. **Verificar PHP 8.1+ y la extensión `pdo_sqlite`:**
   ```bash
   php -v
   php -m
   ```
   *(En Windows, si falta `pdo_sqlite`, abre el `php.ini` que indica `php --ini` y quita el `;` a `extension=pdo_sqlite` y `extension=sqlite3`. Si Windows bloquea `php.exe`, usa WSL anteponiendo `wsl` a cada comando.)*

2. **Clonar el repositorio:**
   ```bash
   git clone https://github.com/ferchoesty-max/filacero.git
   cd filacero
   ```
   No requiere archivo `.env`, llaves secretas ni configuración adicional.

3. **Inicializar la base de datos local** (crea `storage/filacero.sqlite` con los 4 servicios iniciales y 3 usuarios demo; agrega `--demo` para sembrar también 6 turnos de ejemplo):
   ```bash
   php scripts/init-db.php --demo
   ```
   *(Para reiniciar la base desde cero en cualquier momento, elimina `storage/filacero.sqlite` y vuelve a ejecutar `php scripts/init-db.php --demo`.)*

4. **Iniciar el servidor local de desarrollo:**
   ```bash
   php -S 127.0.0.1:8000 -t public
   ```

5. **Abrir en el navegador:**
   - Kiosco: `http://127.0.0.1:8000/`
   - Pantalla pública: `http://127.0.0.1:8000/pantalla.php`
   - Acceso de operadores: `http://127.0.0.1:8000/login.php`

## Usuarios demo

`php scripts/init-db.php` crea estos usuarios **ficticios** para probar el acceso en `login.php`. Las contraseñas se guardan únicamente como hash (`password_hash`), nunca en texto plano.

| Usuario | Contraseña | Rol | Ventanilla |
|---|---|---|---|
| `admin` | `Admin2026!` | admin | 1 |
| `operador2` | `Operador2026!` | operador | 2 |
| `operador3` | `Operador2026!` | operador | 3 |

> ⚠️ Son solo para desarrollo local. En un despliegue real deben cambiarse las contraseñas o crearse usuarios nuevos.

## Seguridad

- **SQL Injection:** todas las consultas con entrada de usuario o parámetros utilizan sentencias preparadas (`PDO::prepare()`).
- **XSS:** toda salida dinámica en HTML pasa por `e()` (`htmlspecialchars` con `ENT_QUOTES | ENT_SUBSTITUTE`) y las actualizaciones DOM en `pantalla.js` usan `textContent` en lugar de `innerHTML`.
- **CSRF y clickjacking:** todo formulario `POST` incluye `csrf_field()` y valida el token con `ensure_post_csrf()` (devuelve `403` si falla); `src/bootstrap.php` envía `X-Frame-Options: DENY`.
- **Autenticación y sesiones:** `password_hash()` / `password_verify()`, regeneración de ID con `session_regenerate_id(true)`, cookie `HttpOnly` + `SameSite=Lax`, cierre de sesión solo por `POST` y bloqueo de 60 segundos tras 5 intentos fallidos.
- **Control de acceso y base protegida:** `require_login()` para operadores, `require_admin()` (`403`) para catálogo de servicios y métricas, validación de dueño de turno en `cambiar_estado()`, y `storage/filacero.sqlite` fuera de `public/` e ignorada en `.gitignore`.

## Pruebas e incidencias

Para verificar toda la lógica de negocio sin alterar `storage/filacero.sqlite`, ejecuta la suite automática sobre una base SQLite temporal (`FILACERO_DB_PATH`):

```bash
php tests/smoke.php
```

La suite ejecuta **16 pruebas automáticas** (`T-01` a `T-16`, salida `16/16 pruebas OK`). El detalle de las pruebas automáticas y de las **8 pruebas manuales** (5 negativas con capturas de evidencia) está en [`docs/pruebas.md`](docs/pruebas.md), y el registro de defectos detectados y corregidos en [`docs/incidencias.md`](docs/incidencias.md).

## Estructura del proyecto

```text
filacero/
├── database/schema.sql              # Definición de tablas, índices, UNIQUE y CHECK
├── scripts/init-db.php              # Inicialización de SQLite y datos semilla (--demo)
├── storage/                         # Base local filacero.sqlite (ignorada por Git)
├── src/
│   ├── atencion.php                 # Máquina de estados, permisos de turno y bitácora
│   ├── auth.php                     # Registro, login, bloqueo 60 s y roles
│   ├── bootstrap.php                # Zona horaria, sesión, X-Frame-Options y carga de módulos
│   ├── db.php                       # Conexión PDO SQLite y candado with_write_lock()
│   ├── functions.php                # e(), CSRF, flash, fechas y ReglaNegocioException
│   ├── metricas.php                 # Métricas diarias con julianday() y validación de fecha
│   ├── pantalla.php                 # Consultas de turnos en ventanilla y espera por servicio
│   ├── servicios.php                # Validación y CRUD del catálogo de servicios
│   ├── turnos.php                   # Emisión atómica de folios, cola y posición en fila
│   └── views/                       # Header, footer, estado-badge y formulario de servicio
├── public/
│   ├── assets/js/                   # app.js (confirmaciones) y pantalla.js (polling + sonido)
│   ├── index.php                    # Kiosco de servicios
│   ├── ticket.php                   # Ticket del visitante con posición y ventanilla
│   ├── pantalla.php                 # Pantalla pública de sala
│   ├── pantalla-estado.php          # Endpoint JSON de solo lectura para la pantalla
│   ├── login.php / logout.php       # Acceso y salida de operadores
│   ├── panel.php / turno-accion.php # Panel de atención del operador y acciones POST
│   ├── servicios.php / servicio-editar.php / servicio-estado.php
│   └── metricas.php                 # Tablero de métricas diarias (solo admin)
├── tests/smoke.php                  # Suite automática (16/16) sobre SQLite temporal
└── docs/
    ├── historias-usuario.md         # 15 historias de usuario y criterios de aceptación
    ├── modelo-datos.md              # Diagrama ER, tablas y contratos de funciones
    ├── estados-y-numeracion.md      # Diagrama de estados Mermaid y reglas de folios
    ├── pruebas.md                   # Matriz de 16 pruebas automáticas + 8 manuales
    ├── incidencias.md               # Auditoría de seguridad y registro de defectos
    ├── bocetos/                     # Capturas responsivas y evidencias de pruebas
    └── entregas/                    # Reportes de revisión (revision-1.md, revision-3.md)
```

## Integrantes

| Integrante | Usuario GitHub | Módulo principal |
|---|---|---|
| Daniel Tolentino | `@ferchoesty-max` | Base, datos, pruebas y release (`HU-01`, `HU-10`, `HU-15`) |
| Carmen Pérez | `@Jose-UG` | Acceso, permisos y catálogo de servicios (`HU-02`, `HU-06`, `HU-11`) |
| Emilio Puente | `@EP59` | Kiosco, folios y posición en fila (`HU-03`, `HU-07`, `HU-12`) |
| Ana Monroy | `@AnaMonLOp` | Panel del operador y máquina de estados (`HU-04`, `HU-08`, `HU-13`) |
| David Moreno | `@DYeho` | Pantalla pública y métricas del día (`HU-05`, `HU-09`, `HU-14`) |
