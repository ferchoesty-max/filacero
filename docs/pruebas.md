# Pruebas · FilaCero

La suite automática se ejecuta con:

```bash
php tests/smoke.php
```

`tests/smoke.php` crea una base SQLite temporal mediante la variable de entorno `FILACERO_DB_PATH` y la elimina al terminar, por lo que **nunca modifica** la base local de demostración (`storage/filacero.sqlite`).

## 1. Pruebas automáticas (`tests/smoke.php`)

Ejecución verificada sobre base temporal aislada (`16/16 pruebas OK`, código de salida `0`):

| ID | Caso | Tipo | Estado | Notas |
|---|---|---|---|---|
| `T-01` | Emitir turno genera `ASE-001` en `pendiente` | Positiva | Aprobada | Verifica folio `ASE-001`, consecutivo `1` y consulta `find_turno()` |
| `T-02` | 30 turnos seguidos generan 30 folios distintos | Positiva | Aprobada | Después de `ASE-001` emite 30 turnos: 30 folios distintos, de `ASE-002` a `ASE-031` |
| `T-03` | Cada servicio tiene su propia serie | Positiva | Aprobada | Verifica `ASE-002`, `CON-001` y orden de llegada en `cola_pendiente()` |
| `T-04` | La numeración se reinicia al día siguiente | Positiva | Aprobada | `ASE-002` a las 23:59:59 y `ASE-001` a las 00:00:00 del día siguiente, usando `$momento` |
| `T-05` | La base rechaza folios duplicados y reutilizar un prefijo no choca | Negativa | Aprobada | Inserta directo en la base y verifica el error de cada `UNIQUE`; al reutilizar el prefijo `ASE` el mismo día sigue con `ASE-004` y `ASE-005` (`INC-05`) |
| `T-06` | No emite turno de servicio inactivo o inexistente | Negativa | Aprobada | Rechaza servicio inexistente (`99999`) y servicio desactivado (`INS`) |
| `T-07` | Llamar siguiente respeta el orden de llegada | Positiva | Aprobada | Llama `ASE-001` y `ASE-002` en orden; impide doble turno activo por operador |
| `T-08` | Flujo `llamado` -> `en_atencion` -> `atendido` y bitácora | Positiva | Aprobada | Rechaza salto directo `llamado` -> `atendido` y valida 3 registros en `atenciones` |
| `T-09` | No se puede regresar un turno atendido | Negativa | Aprobada | `ASE-001` atendido no puede pasar a `pendiente`, `llamado`, `en_atencion` ni `cancelado` |
| `T-10` | Llamar siguiente nunca toma un cancelado o atendido | Positiva | Aprobada | Llama y cancela `BEC-001` con motivo; al volver a filtrar por Becas devuelve `null` |
| `T-11` | Operar un turno inexistente se rechaza | Negativa | Aprobada | `cambiar_estado(99999, ...)` lanza `ReglaNegocioException` |
| `T-12` | Un operador no puede mover el turno de otro | Negativa | Aprobada | `operador3` no puede atender, cerrar ni cancelar `ASE-002` de `operador2`; el admin no puede atenderlo, solo cancelarlo, y la bitácora registra al admin |
| `T-13` | Cola vacía no genera error | Positiva | Aprobada | Con la cola vacía `llamar_siguiente()` devuelve `null` sin excepción |
| `T-14` | Login incorrecto se rechaza y bloquea al quinto intento | Negativa | Aprobada | Contraseña mala y usuario inexistente no validan; bloquea al quinto fallo por máximo 60 s, se libera al pasar el tiempo y se limpia al entrar bien |
| `T-15` | Prefijo repetido o inválido se rechaza | Negativa | Aprobada | Verifica `validate_servicio()` y restricciones `UNIQUE`/`CHECK` en SQLite |
| `T-16` | Métricas del día: conteos, promedios, día vacío y fecha inválida | Positiva | Aprobada | Verifica emitidos, en espera, en curso, atendidos, cancelados, promedios con `julianday()`, motivo de cancelación, día vacío, `fecha_valida()` y `duracion_legible()` |

## 2. Pruebas manuales

Verificadas sobre servidor local PHP con base SQLite temporal sembrada (`scripts/init-db.php --demo`):

| ID | Acción | Resultado esperado | Resultado obtenido | Evidencia | Estado |
|---|---|---|---|---|---|
| `M-01` | Pedir turno en el kiosco (`POST /index.php`) y recargar `ticket.php` | El ticket conserva el mismo folio | Emitió `ASE-003` en `/ticket.php?id=7` y mantuvo el folio tras recargar | [`docs/bocetos/ticket-escritorio.png`](bocetos/ticket-escritorio.png) | Aprobada |
| `M-02` | Como `admin`, crear el servicio `TIT` ("Titulación") en `servicios.php` | Aparece en el kiosco | `TIT` creado vía `POST /servicios.php` y mostrado en `/index.php` | [`docs/bocetos/prueba-m02-kiosco-tit.png`](bocetos/prueba-m02-kiosco-tit.png) | Aprobada |
| `M-03` | Llamar -> iniciar atención -> marcar atendido desde `panel.php` | La pantalla pública (`pantalla.php`) cambia sola | `/pantalla-estado.php` reflejó `ASE-001` en `Ventanilla 1` al llamar y volvió a `Sin llamados por ahora` al marcar atendido | [`docs/bocetos/prueba-m03-pantalla-vivo.png`](bocetos/prueba-m03-pantalla-vivo.png) | Aprobada |
| `M-04` (Negativa) | Intentar salto de estado no permitido (`llamado` -> `atendido` vía `POST /turno-accion.php`) | Mensaje de error, el estado no cambia | Mostró `"Transición no permitida: no se puede pasar de 'llamado' a 'atendido'."` y `ASE-001` permaneció en `llamado` | Respuesta HTTP y `/pantalla-estado.php` verificados | Aprobada |
| `M-05` (Negativa) | Iniciar sesión en `login.php` con contraseña incorrecta 5 veces seguidas y después con la correcta | Del 1.º al 4.º intento muestra `Usuario o contraseña incorrectos`; al 5.º muestra `Demasiados intentos. Espera N segundos` y no deja entrar ni con la contraseña correcta hasta que pasen 60 s | Intentos 1 a 4 con el error genérico; el 5.º mostró `Demasiados intentos. Espera 60 segundos.`; con la contraseña correcta siguió bloqueado y, pasado el minuto, entró a `panel.php` | [`docs/bocetos/login-error.png`](bocetos/login-error.png), [`docs/bocetos/prueba-m05-login-bloqueado.png`](bocetos/prueba-m05-login-bloqueado.png) | Aprobada |
| `M-06` (Negativa) | Iniciar sesión como `operador2` y abrir `/servicios.php` escribiendo la dirección | Página `403` y el enlace "Servicios" no aparece en su menú | Mostró `403 · No tienes permiso para entrar aquí`; `servicio-editar.php?id=1` y el POST a `servicio-estado.php` también respondieron `403` | [`docs/bocetos/prueba-m06-operador-403.png`](bocetos/prueba-m06-operador-403.png) | Aprobada |
| `M-07` (Negativa) | Con la cola de turnos vacía, iniciar sesión en `panel.php` y pulsar **Llamar siguiente** | Aviso informativo sin tronar ni generar error | Mostró `"No hay turnos en espera. La cola está vacía."` en `/panel.php` manteniendo `0 en fila` | [`docs/bocetos/prueba-m07-cola-vacia.png`](bocetos/prueba-m07-cola-vacia.png) | Aprobada |
| `M-08` (Negativa) | Abrir el kiosco (`/index.php`), desactivar el servicio `INS` y enviar el formulario ya abierto de `INS` | Mensaje de error claro y sin emitir turno | Redirigió a `/index.php` con `"Ese servicio no está disponible en este momento."` y la BD conservó `0` turnos emitidos | [`docs/bocetos/prueba-m08-servicio-inactivo.png`](bocetos/prueba-m08-servicio-inactivo.png) | Aprobada |
