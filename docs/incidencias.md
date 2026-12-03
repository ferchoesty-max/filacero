# Incidencias · FilaCero

Registro de defectos encontrados durante el desarrollo, cómo se detectaron y corrigieron, y riesgos aceptados para la versión `1.0.0`.

## 1. Auditoría de seguridad (HU-11 y cierre v1.0.0)

Revisión hecha el 30/11/2026 sobre `develop` (HU-11) y verificada el 02/12/2026 sobre `release/1.0.0` con servidor local (`php -S`) y base SQLite temporal. Se revisó el código de cada página en `public/` y se comprobó con peticiones reales.

| Regla | Cómo se revisó | Resultado |
|---|---|---|
| Toda salida de datos pasa por `e()` | Búsqueda de cada `<?=` en `public/` y `src/views/`, incluido `public/metricas.php`. Los únicos que no usan `e()` imprimen texto fijo del código (clases CSS, íconos, año) | Cumple |
| XSS almacenado | Servicio creado con nombre `<script>alert(1)</script>` y motivo de cancelación con HTML en `metricas.php`: aparecen escapados como texto (`&lt;script&gt;`) | Cumple |
| Todo POST valida CSRF | POST sin token y con token falso a `index.php`, `login.php`, `logout.php`, `turno-accion.php`, `servicios.php`, `servicio-editar.php` y `servicio-estado.php` | Todas responden `403` |
| Páginas de operador con `require_login()` | GET sin sesión a `panel.php`, `servicios.php`, `servicio-editar.php` y `metricas.php` | Redirigen a `login.php` |
| Páginas de administrador con `require_admin()` | Como `operador2`: `servicios.php`, `servicio-editar.php`, `metricas.php` y POST a `servicio-estado.php` | `403`; "Servicios" y "Métricas" no aparecen en su menú |
| Consultas SQL con parámetros | Búsqueda de `query()`/`exec()` y de variables dentro de SQL en `src/` | Todas usan `prepare()` con parámetros; las únicas consultas directas no reciben datos del usuario |
| Contraseñas | `create_operador()` y `verificar_credenciales()` | Se guardan con `password_hash()` y se comparan con `password_verify()` |
| Sesión y cabeceras | Cabeceras `Set-Cookie` y `X-Frame-Options` en respuestas HTTP | Cookie `HttpOnly; SameSite=Lax` (`Secure` cuando hay HTTPS), `session_regenerate_id(true)` al entrar y `X-Frame-Options: DENY` |
| Mensaje de login | Usuario inexistente y contraseña incorrecta | Mismo mensaje genérico para no revelar qué usuarios existen |
| Páginas públicas | `index.php`, `ticket.php`, `pantalla.php` y `pantalla-estado.php` | Son públicas a propósito; solo muestran folio, servicio, estado y ventanilla |

## 2. Incidencias

| ID | Descripción | Cómo se detectó | Severidad | Estado | Corrección o decisión (PR / commit) |
|---|---|---|---|---|---|
| `INC-01` | Un operador podía iniciar, cerrar o cancelar el turno de otro mandando su `turno_id` en un POST hecho a mano | Auditoría de permisos al iniciar HU-11 | Alta | Corregida | `validar_dueno_turno()` dentro de `cambiar_estado()` en `src/atencion.php`: solo el dueño mueve su turno y el administrador únicamente puede cancelarlo. Prueba `T-12` (HU-11, PR `#28`, `981107e`) |
| `INC-02` | El login no tenía límite de intentos, así que se podían probar contraseñas sin parar | Revisión de autenticación en HU-11 | Alta | Corregida | Al quinto intento fallido se bloquea 60 segundos (`login_bloqueado()`, `registrar_intento_fallido()` en `src/auth.php`). Pruebas `T-14` y `M-05` (HU-11, PR `#28`, `0bbf242` / `7d1e06c`) |
| `INC-03` | Con un POST directo se podía emitir un turno de un servicio desactivado | Prueba negativa de concurrencia y estado en HU-07 | Media | Corregida | `emitir_turno()` en `src/turnos.php` verifica que el servicio exista y esté activo antes de generar folio. Pruebas `T-06` y `M-08` (HU-07, PR `#23`, `936d0ae`) |
| `INC-04` | El contador de intentos vive en la sesión: si se borran las cookies, se reinicia | Auditoría de seguridad en HU-11 | Media | Aceptada | Cumple el alcance de HU-11. Mejora futura: guardar los intentos por usuario/IP en SQLite |
| `INC-05` | Si un servicio cambia de prefijo y otro toma el prefijo viejo el mismo día, el nuevo folio puede chocar con `UNIQUE(fecha, folio)` y la emisión falla | Prueba de reutilización de prefijo en HU-12 | Media | Corregida | `emitir_turno()` avanza al siguiente folio libre dentro de `with_write_lock()`. En ese caso la serie puede tener saltos, pero no repite folios. Prueba `T-05` (HU-12, PR `#29`, `88c0b22`) |
| `INC-06` | `ticket.php?id=N` usa ids consecutivos, así que cambiando el número se ve el ticket de otra persona | Revisión de endpoints públicos en HU-11 | Baja | Aceptada | El ticket no expone datos personales, solo folio, servicio, estado y ventanilla |
| `INC-07` | El kiosco no limita cuántos turnos se pueden pedir seguidos | Revisión de endpoints públicos en HU-11 | Baja | Aceptada | Pensado para un kiosco físico compartido; el token CSRF impide emisiones desde sitios externos |
| `INC-08` | El rol y la ventanilla se guardan en la sesión al entrar; si cambian en la base, el operador conserva los anteriores hasta cerrar sesión | Revisión de sesión en HU-11 | Baja | Aceptada | No existe pantalla de edición de operadores en la versión `1.0.0` |
| `INC-09` | No se enviaban cabeceras como `X-Frame-Options` para evitar que el sitio se cargue dentro de un `iframe` ajeno | Auditoría de cabeceras HTTP en HU-11 | Baja | Corregida | Se envía `header('X-Frame-Options: DENY')` en `src/bootstrap.php` para peticiones web (`release/1.0.0`, `50155e0`) |
| `INC-10` | El motivo de cancelación se guarda sin escapar; debía asegurarse su escape con `e()` al renderizarse en vistas de reportes | Revisión de `cambiar_estado()` en HU-11 | Baja | Verificada | `public/metricas.php` muestra la tabla de cancelaciones y escapa cada `motivo_cancelacion` con `e()` (HU-14, PR `#30`, `fa538fa`) |
| `INC-11` | Sin la extensión `mbstring`, el límite de 120 caracteres del motivo contaba bytes y rechazaba acentos antes de 120 letras | Revisión de código en `public/turno-accion.php` y `src/atencion.php` (HU-11) | Baja | Corregida | Validación y recorte UTF-8 con `preg_match('/\A.{0,120}\z/us', ...)` y `preg_replace('/\A(.{0,120}).*\z/us', ...)` cuando no está disponible `mbstring` (`release/1.0.0`, `50155e0`) |
