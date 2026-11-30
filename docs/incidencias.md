# Incidencias · FilaCero

Registro de defectos encontrados durante el desarrollo, cómo se corrigieron y los riesgos que se aceptan para la versión 1.0.0.

## 1. Auditoría de seguridad (HU-11)

Revisión hecha el 30/11/2026 sobre `develop` con un servidor local (`php -S`) y una base SQLite temporal. Se revisó el código de cada página en `public/` y se comprobó con peticiones reales.

| Regla | Cómo se revisó | Resultado |
|---|---|---|
| Toda salida de datos pasa por `e()` | Búsqueda de cada `<?=` en `public/` y `src/views/`. Los únicos que no usan `e()` imprimen texto fijo del código (clases CSS, íconos, año) | Cumple |
| XSS almacenado | Servicio creado con nombre `<script>alert(1)</script>`: en el kiosco y en `servicios.php` aparece como texto (`&lt;script&gt;`) | Cumple |
| Todo POST valida CSRF | POST sin token y con token falso a `index.php`, `login.php`, `logout.php`, `turno-accion.php`, `servicios.php`, `servicio-editar.php` y `servicio-estado.php` | Todas responden `403` |
| Páginas de operador con `require_login()` | GET sin sesión a `panel.php`, `servicios.php` y `servicio-editar.php` | Redirigen a `login.php` |
| Páginas de administrador con `require_admin()` | Como `operador2`: `servicios.php`, `servicio-editar.php` y POST a `servicio-estado.php` | `403`; el enlace "Servicios" no aparece en su menú |
| Consultas SQL con parámetros | Búsqueda de `query()`/`exec()` y de variables dentro de SQL | Todas usan `prepare()` con parámetros; las únicas consultas directas no reciben datos del usuario |
| Contraseñas | `create_operador()` y `verificar_credenciales()` | Se guardan con `password_hash()` y se comparan con `password_verify()` |
| Sesión | Cabecera `Set-Cookie` de `login.php` y `iniciar_sesion()` | Cookie `HttpOnly; SameSite=Lax` (`Secure` cuando hay HTTPS); `session_regenerate_id(true)` al entrar |
| Mensaje de login | Usuario inexistente y contraseña incorrecta | Mismo mensaje genérico para no revelar qué usuarios existen |
| Páginas públicas | `index.php`, `ticket.php`, `pantalla.php` y `pantalla-estado.php` | Son públicas a propósito; solo muestran folio, servicio, estado y ventanilla |

## 2. Incidencias

| ID | Descripción | Severidad | Estado | Corrección o decisión |
|---|---|---|---|---|
| `INC-01` | Un operador podía iniciar, cerrar o cancelar el turno de otro mandando su `turno_id` en un POST hecho a mano | Alta | Corregida (HU-11) | `validar_dueno_turno()` dentro de `cambiar_estado()`: solo el dueño mueve su turno y el administrador únicamente puede cancelarlo. Prueba `T-12` |
| `INC-02` | El login no tenía límite de intentos, así que se podían probar contraseñas sin parar | Alta | Corregida (HU-11) | Al quinto intento fallido se bloquea 60 segundos (`login_bloqueado()`, `registrar_intento_fallido()`). Pruebas `T-14` y `M-05` |
| `INC-03` | Con un POST directo se podía emitir un turno de un servicio desactivado | Media | Corregida (HU-07) | `emitir_turno()` revisa que el servicio exista y esté activo. Prueba `T-06` |
| `INC-04` | El contador de intentos vive en la sesión: si se borran las cookies, se reinicia | Media | Aceptada | Es lo que pide la HU-11. Mejora futura: guardar los intentos por usuario en la base de datos |
| `INC-05` | Si un servicio cambia de prefijo y otro toma el prefijo viejo el mismo día, el nuevo folio puede chocar con `UNIQUE(fecha, folio)` y la emisión falla | Media | Corregida (HU-12) | `emitir_turno()` avanza al siguiente folio libre dentro de la misma transacción. En ese caso la serie puede tener saltos, pero no se repite ningún folio. Prueba `T-05` |
| `INC-06` | `ticket.php?id=N` usa ids consecutivos, así que cambiando el número se ve el ticket de otra persona | Baja | Aceptada | El ticket no tiene datos personales, solo folio, servicio y estado |
| `INC-07` | El kiosco no limita cuántos turnos se pueden pedir seguidos | Baja | Aceptada | Pensado para un kiosco físico; el CSRF evita que otra página los pida a nombre del usuario |
| `INC-08` | El rol y la ventanilla se guardan en la sesión al entrar; si cambian en la base, el operador conserva los anteriores hasta cerrar sesión | Baja | Aceptada | No hay pantalla para editar operadores en la versión 1.0.0 |
| `INC-09` | No se envían cabeceras como `X-Frame-Options` o `Content-Security-Policy`, así que el sitio se podría mostrar dentro de un `iframe` ajeno | Baja | Pendiente | Agregar `header('X-Frame-Options: DENY')` en `bootstrap.php` |
| `INC-10` | El motivo de cancelación se guarda tal como se escribe. Hoy no se muestra en ninguna página | Baja | Nota | Cuando se muestre (historial o reportes) debe imprimirse con `e()` |
| `INC-11` | Sin la extensión `mbstring`, el límite de 120 caracteres del motivo cuenta bytes, así que un texto con acentos se rechaza antes de llegar a 120 letras | Baja | Pendiente | Contar con `preg_match('/^.{0,120}$/us', ...)`, que no depende de `mbstring` |
