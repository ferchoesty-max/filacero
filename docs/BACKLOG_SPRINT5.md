# FilaCero · Backlog Sprint 5 (auditoría y plan de portafolio)

Fecha de la auditoría: 2026-12-14. Alcance: solo lectura del código; no se hicieron cambios en la app, commits ni push. Las pruebas se ejecutaron sobre una copia temporal fuera del repositorio.

## 1. Estado actual

- Aplicación: PHP 8 puro + SQLite (PDO), Tailwind 4 por CDN (Play CDN), Google Fonts y JS nativo. Unas 2 700 líneas entre `src/`, `public/`, `tests/`, `scripts/` y `database/`.
- MVP `v1.0.0` completo: kiosco y ticket, panel con máquina de estados y bitácora, pantalla de sala con polling de 3 s, catálogo de servicios, métricas diarias, login con roles.
- La carpeta local **no tiene `.git`**. No hay `.gitignore`, `Dockerfile`, `composer.json` ni CI local. En GitHub existe la carpeta `.github` (plantilla de PR) y la rama `deploy`; la copia local no la trae.
- Documentación existente: README, 15 historias, modelo de datos, diagrama de estados, matriz de pruebas e incidencias.
- Inconsistencia menor: la guía habla de refresco cada 5 s y el README de 3 s.

## 2. Remoto

- Repositorio: `https://github.com/ferchoesty-max/filacero` (público). Descripción: "Sistema web de gestion de turnos FilaCero - Proyecto final Aplicaciones de Internet (UG DICIS)".
- Tipo: **de equipo**, 5 integrantes (README). Contribuidores en GitHub: Jose-UG (27), ferchoesty-max (19), EP59 (16), AnnMonLO (14), DYeho (11), AnaMonLOp (4).
- Ramas: `master`, `develop`, `release/1.0.0`, `deploy` y 15 `feature/*`. Tag: `v1.0.0`.
- Implicación para el Sprint 5: este es un repo del equipo, no del portafolio personal. Opciones: (a) trabajar en un fork propio y mostrarlo en el portafolio, o (b) proponer los cambios por PR al repo del equipo. Hay que decidirlo antes de la historia FC-01.

## 3. Resultados de la ejecución

PHP no está instalado en el equipo, así que se usó Docker (`php:8.3-cli`, PHP 8.3.37, con `pdo_sqlite` y `sqlite3`). Todo se corrió sobre `/tmp/claude-1000/s/461969736769/scratchpad/filacero-copy`; la carpeta original no se tocó. El servidor y el contenedor ya se detuvieron.

| Prueba | Resultado |
|---|---|
| `php scripts/init-db.php --demo` | OK: 4 servicios, 3 usuarios demo, 6 turnos |
| `php tests/smoke.php` | **16/16 pruebas OK** |
| `GET /`, `/pantalla.php`, `/pantalla-estado.php`, `/login.php`, `/ticket.php?id=1` | 200 |
| `GET /ticket.php?id=999` | 404 |
| `GET /panel.php`, `/servicios.php`, `/metricas.php` sin sesión | 303 a login |
| `POST /index.php` sin token CSRF | 403 |
| `GET /logout.php` | 403 (logout solo por POST) |
| Login `operador2` y luego `/panel.php` | 200 |
| `operador2` en `/servicios.php` y `/metricas.php` | 403 (solo admin) |
| 20 emisiones concurrentes (10 en paralelo) en un servicio | 20 respuestas 303, folios sin duplicados |
| 8 logins fallidos, cada uno con cookie de sesión nueva | **Nunca se bloqueó** (ver hallazgo H1) |

Cabeceras observadas: solo `X-Frame-Options: DENY`, además de `X-Powered-By: PHP/8.3.37` y cookie `HttpOnly; SameSite=Lax` (sin `Secure` por ser HTTP local).

## 4. Revisión de seguridad

| Tema | Veredicto |
|---|---|
| Inyección SQL | Bien. Toda entrada de usuario va con `prepare()` y parámetros. Los `query()` son SQL estático. La búsqueda `LIKE` usa `ESCAPE`. Los `ORDER BY` son constantes. |
| XSS | Bien. La salida pasa por `e()`. `pantalla.js` usa `innerHTML` con HTML generado por el servidor, que ya viene escapado. Esa confianza es frágil si algún día se agrega un campo sin escapar. No hay CSP como segunda defensa. |
| CSRF | Bien en todos los POST (`ensure_post_csrf()` con `hash_equals`). Prueba 403 confirmada. Falta `SameSite=Strict` o validación de `Origin` como refuerzo (opcional). |
| Sesiones y login | Regeneración de ID y cookie `HttpOnly` correctos. Fallan: el bloqueo vive en la sesión (se evade), no hay `use_strict_mode`, ni expiración por inactividad, y la cookie `Secure` depende de `$_SERVER['HTTPS']`, que detrás de un proxy (Render, Fly) no se define. |
| Control de acceso | Bien. `require_login()` y `require_admin()` verificados con curl. El dueño del turno se valida en `cambiar_estado()`. |
| Carrera en folios | Bien. `emitir_turno()` usa `BEGIN IMMEDIATE` y hay `UNIQUE(servicio_id, fecha, consecutivo)` y `UNIQUE(fecha, folio)`. La prueba concurrente no produjo duplicados. |
| Carrera en llamado | Parcial. `llamar_siguiente()` y `cambiar_estado()` no corren dentro de `with_write_lock()` (ver H2). |

## 5. Hallazgos priorizados

| ID | Prioridad | Hallazgo | Evidencia | Historia |
|---|---|---|---|---|
| H1 | Alta | El bloqueo de login (5 intentos, 60 s) está en `$_SESSION`. Quien descarte la cookie intenta fuerza bruta sin límite. Las cuentas demo son públicas en el README. | 8 intentos con cookie nueva, ninguno bloqueado | FC-05 |
| H2 | Alta | `llamar_siguiente()` revisa `turno_activo_de()`, selecciona y actualiza sin transacción. Dos peticiones simultáneas del mismo operador pueden tomar dos turnos. Entre operadores distintos el `WHERE estado='pendiente'` evita el doble llamado, pero el usuario ve un error. `cambiar_estado()` valida fuera de transacción; el UPDATE condicionado lo protege en parte. | `src/atencion.php` | FC-06 |
| H3 | Alta | Cuentas demo (`Admin2026!`, `Operador2026!`) se siembran en cualquier despliegue y están documentadas. Hay que impedirlo en producción. | `scripts/init-db.php`, README | FC-03 |
| H4 | Media | Cabeceras de seguridad incompletas: sin CSP, `nosniff`, `Referrer-Policy`, `Permissions-Policy`; `X-Powered-By` expone la versión de PHP. | curl -I | FC-04 |
| H5 | Media | Cookie `Secure` y detección de HTTPS detrás de proxy; sin `session.use_strict_mode`, sin caducidad por inactividad. | `src/bootstrap.php` | FC-04 |
| H6 | Media | Tailwind Play CDN no es para producción: JIT en el navegador, parpadeo sin estilos, dependencia externa y una CSP estricta es imposible con él. Fuentes de Google también por CDN. | `src/views/header.php` | FC-09 |
| H7 | Media | Kiosco sin límite de emisión: cualquiera con una sesión puede inundar la cola con turnos falsos. | `public/index.php` | FC-04 |
| H8 | Media | Polling cada 3 s por pantalla: cada petición recalcula y reenvía el HTML completo; no escala bien a varias pantallas y retrasa hasta 3 s. | `pantalla.js`, `pantalla-estado.php` | FC-08 |
| H9 | Media | No hay `.gitignore` local, CI, Dockerfile ni `composer.json`; no hay forma automática de correr los 16 smoke tests en cada PR. | árbol del proyecto | FC-01, FC-02, FC-07 |
| H10 | Baja | Enumeración de usuarios por tiempo de respuesta (no se hace `password_verify` contra un hash falso cuando el usuario no existe). | `src/auth.php` | FC-05 |
| H11 | Baja | `turno-accion.php` captura `Throwable` sin registrar nada: los errores reales quedan invisibles. No hay `error_log` ni `/health`. SQLite sin `journal_mode=WAL`. | `public/turno-accion.php`, `src/db.php` | FC-12 |
| H12 | Baja | `ReglaNegocioException` está definida dos veces (con `class_exists` de respaldo); lógica de validación duplicada con y sin `mb_*`; ids de ticket secuenciales (revelan folios ajenos, sin datos personales). | `src/atencion.php`, `src/functions.php` | FC-07 |

## 6. Recomendación de deploy

Requisito clave: SQLite necesita un disco que persista. Las cifras de precios cambian con frecuencia y no se verificaron en vivo; confirmar en cada plataforma antes de decidir.

| Opción | Disco persistente | Costo y límites (verificar) | Encaje |
|---|---|---|---|
| **Fly.io** | Sí, volumen de 1 GB montado en `/data` | Sin plan gratuito permanente para cuentas nuevas; pide tarjeta y el costo de una máquina pequeña con volumen es de unos pocos dólares al mes (puede quedar en cero con créditos o si se detiene) | Docker nativo, una sola máquina, conexiones largas (SSE) sin problema |
| Render | Solo en planes de pago; el plan gratuito tiene disco efímero y se duerme tras inactividad | Gratis para el servicio web | Sirve para demo si los datos se reinician al arrancar (seed al inicio) |
| Railway | Sí, con volumen | Crédito de prueba limitado, luego de pago | Buena experiencia, pero no es gratis de forma sostenida |

**Recomendación: Fly.io** con una sola máquina (SQLite no admite varias instancias escribiendo) y un volumen de 1 GB, variable `FILACERO_DB_PATH=/data/filacero.sqlite`, `auto_stop_machines` para ahorrar y `/health` como chequeo. Es la única opción donde la base conserva datos reales sin pasar a un plan caro y encaja con SSE. Si el requisito es estrictamente cero costo y sin tarjeta, usar Render gratuito como demo con datos que se reinician (y dejarlo escrito en el README del despliegue).

## 7. Historias de usuario

Etiquetas: `devops`, `ci`, `security`, `bug`, `testing`, `feature`, `frontend`, `design`, `deploy`, `ops`.

### FC-01 · Repositorio de portafolio y flujo Git · 3 pts · `devops`
Como autor del portafolio, quiero un repositorio con historial limpio y ramas claras, para mostrar mi trabajo con evidencia verificable.
Criterios:
- Se decide y documenta si se trabaja en un fork o por PR al repo del equipo (`ferchoesty-max/filacero`).
- Existe `.gitignore` que excluye `storage/*.sqlite`, `.env` y `vendor/`.
- Se usa rama `feature/*` por historia, PR contra `develop` y la plantilla de PR existente.
- El README indica el enlace al repo y a la demo desplegada.

### FC-02 · Dockerfile y ejecución local con un comando · 3 pts · `devops`
Como desarrollador, quiero correr la app en un contenedor, para no depender de instalar PHP.
Criterios:
- `Dockerfile` basado en `php:8.3-cli` (o `-apache`) con `pdo_sqlite`, usuario no root y `.dockerignore`.
- `docker compose up` levanta la app en `localhost:8080` con la base en un volumen nombrado.
- El arranque ejecuta `scripts/init-db.php` solo si la base no existe.
- Imagen construida sin errores y `docker compose up` responde 200 en `/`.

### FC-03 · Configuración por entorno y admin inicial seguro · 2 pts · `deploy`
Como administrador, quiero crear el primer usuario por variables de entorno, para no desplegar cuentas demo públicas.
Criterios:
- Las cuentas demo solo se crean con `--demo` y nunca en producción.
- `FILACERO_ADMIN_USER` y `FILACERO_ADMIN_PASSWORD` crean el admin si no existe ninguno.
- Se leen `FILACERO_DB_PATH` y la zona horaria desde el entorno, sin valores secretos en el repo.
- El README documenta las variables y ya no presenta las contraseñas demo como las de producción.

### FC-04 · Hardening de cabeceras, cookies y kiosco · 3 pts · `security`
Como responsable del sistema, quiero cabeceras y cookies seguras, para reducir la superficie de ataque.
Criterios:
- Se envían `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy` y `Content-Security-Policy` (permisiva con el CDN si Tailwind aún no está compilado, estricta tras FC-09).
- `expose_php` desactivado; `HSTS` solo con HTTPS.
- La cookie de sesión es `Secure` cuando `X-Forwarded-Proto` es `https`; se activa `session.use_strict_mode` y hay caducidad por inactividad.
- El kiosco limita emisiones por sesión e IP (por ejemplo 5 por minuto) y muestra un mensaje claro al excederlo.
- Verificado con `curl -I` y con una prueba automática de cabeceras.

### FC-05 · Bloqueo de login persistente · 5 pts · `security`
Como administrador, quiero que el bloqueo por intentos no se evada borrando la cookie, para frenar la fuerza bruta.
Criterios:
- Los intentos fallidos se guardan en una tabla de SQLite por usuario e IP, con ventana de tiempo.
- Tras 5 intentos fallidos se bloquea 60 s, también con una sesión nueva; el éxito reinicia el contador.
- Se hace `password_verify` contra un hash falso cuando el usuario no existe, para igualar tiempos.
- Prueba automática: 8 intentos con cookies distintas terminan bloqueados.
- El mensaje de bloqueo muestra los segundos restantes sin revelar si el usuario existe.

### FC-06 · Atomicidad al llamar y cambiar estado · 3 pts · `bug`
Como operador, quiero que llamar al siguiente y cambiar de estado sean atómicos, para que nunca se tomen dos turnos a la vez.
Criterios:
- `llamar_siguiente()` y `cambiar_estado()` corren dentro de `with_write_lock()`, incluida la verificación de turno activo.
- Dos llamadas simultáneas del mismo operador resultan en un solo turno activo.
- Dos operadores llamando a la vez reciben turnos distintos, sin mensajes de error para el segundo.
- Prueba concurrente automatizada que lo comprueba.

### FC-07 · Suite de pruebas con PHPUnit · 5 pts · `testing`
Como desarrollador, quiero pruebas automatizadas estándar, para detectar regresiones en cada cambio.
Criterios:
- `composer.json` con PHPUnit como dependencia de desarrollo.
- Los 16 casos de `tests/smoke.php` (T-01 a T-16) se migran o se invocan desde PHPUnit y siguen pasando.
- Se añaden pruebas HTTP de integración (kiosco, ticket, panel 303, admin 403, CSRF 403) con `php -S`.
- Se elimina la definición duplicada de `ReglaNegocioException`.
- Se reporta cobertura de `src/` en consola.

### FC-08 · Pantalla de sala con SSE · 5 pts · `feature`
Como persona en la sala de espera, quiero ver los llamados al instante, para no esperar hasta 3 s ni depender de recargas.
Criterios:
- Nuevo endpoint `text/event-stream` que emite el estado solo cuando cambia (compara una huella del estado).
- `pantalla.js` usa `EventSource` y mantiene como respaldo el polling actual si SSE falla; conserva el aviso de reconexión y la campana.
- El endpoint no mantiene la sesión bloqueada (`session_write_close()`), envía latidos periódicos y no consume CPU en espera activa excesiva.
- Funciona con `php -S` o con el servidor del contenedor (revisar workers) y con el proxy de Fly.io.
- Medición: un cambio de estado aparece en la pantalla en menos de 1 s.

### FC-09 · Tailwind compilado y fuentes locales · 3 pts · `frontend`
Como visitante, quiero que la página cargue rápido y sin parpadeos, para tener una experiencia estable y una CSP estricta.
Criterios:
- Tailwind 4 se compila con el CLI a `public/assets/css/app.css` minificado; se elimina el script del CDN.
- La fuente Plus Jakarta Sans se sirve desde `public/assets/fonts`.
- El CSS compilado se genera en el build del `Dockerfile`, no se versiona a mano.
- La página funciona sin internet y cumple la CSP de FC-04 sin `unsafe-inline` en scripts.
- Comparativa de carga antes y después anotada en el README.

### FC-10 · Pasada de diseño con UI UX Pro Max y Taste · 5 pts · `design`
Como visitante y operador, quiero una interfaz coherente y legible, para usar el sistema con claridad en kiosco, panel y sala.
Criterios:
- Revisión de las 4 vistas principales con las guías UI UX Pro Max (accesibilidad, contraste, estados, responsive) y Taste (sistema visual único, tipografía, espaciado).
- Contraste mínimo AA, foco visible, objetivos táctiles de al menos 44 px en el kiosco y turno actual legible a distancia en la pantalla de sala.
- Estados vacío, error y carga consistentes en todas las vistas.
- Capturas antes y después en `docs/bocetos/` para móvil y escritorio.
- Sin regresiones en las 16 pruebas.

### FC-11 · CI en GitHub Actions · 3 pts · `ci`
Como equipo, queremos que cada PR corra las pruebas y construya la imagen, para no integrar código roto.
Criterios:
- Workflow en `.github/workflows/ci.yml` con PHP 8.3 que ejecuta `init-db.php`, el smoke y PHPUnit (cuando exista FC-07).
- Construye la imagen Docker y la prueba con un `curl` a `/health`.
- Se ejecuta en `push` a `develop` y en cada PR; la rama `master` exige que pase.
- Insignia de estado en el README.

### FC-12 · Despliegue en Fly.io con volumen y `/health` · 5 pts · `deploy`
Como autor del portafolio, quiero la app publicada con datos persistentes, para enseñarla en vivo.
Criterios:
- `fly.toml` con una sola máquina, volumen de 1 GB en `/data` y `FILACERO_DB_PATH=/data/filacero.sqlite`.
- Endpoint `/health` que valida la conexión a la base, y `PRAGMA journal_mode=WAL` activado.
- Secretos (`FILACERO_ADMIN_PASSWORD`) cargados con `fly secrets`; ninguno en el repo.
- Los datos sobreviven a un reinicio y a un nuevo deploy; se documenta el respaldo del archivo SQLite.
- Enlace de la demo y pasos de despliegue en el README; los registros de errores (`error_log`) son visibles en `fly logs`.

## 8. Resumen de puntos

| Historia | Puntos |
|---|---|
| FC-01 Repo y flujo Git | 3 |
| FC-02 Dockerfile | 3 |
| FC-03 Configuración y admin inicial | 2 |
| FC-04 Hardening | 3 |
| FC-05 Bloqueo de login persistente | 5 |
| FC-06 Atomicidad | 3 |
| FC-07 PHPUnit | 5 |
| FC-08 SSE | 5 |
| FC-09 Tailwind compilado | 3 |
| FC-10 Diseño UI UX Pro Max y Taste | 5 |
| FC-11 CI | 3 |
| FC-12 Deploy Fly.io | 5 |
| **Total (12 historias)** | **45** |

Orden sugerido: FC-01, FC-02, FC-03, FC-06, FC-04, FC-05, FC-07, FC-11, FC-09, FC-08, FC-10, FC-12.
