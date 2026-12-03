<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo puede ejecutarse desde CLI.');
}

$tmpDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR
    . 'filacero_smoke_' . getmypid() . '_' . bin2hex(random_bytes(4)) . '.sqlite';

putenv('FILACERO_DB_PATH=' . $tmpDb);
$_ENV['FILACERO_DB_PATH'] = $tmpDb;

require dirname(__DIR__) . '/src/bootstrap.php';

register_shutdown_function(static function () use ($tmpDb): void {
    db_close();
    gc_collect_cycles();
    foreach ([$tmpDb, $tmpDb . '-wal', $tmpDb . '-shm'] as $archivo) {
        if (file_exists($archivo) && !@unlink($archivo)) {
            fwrite(STDERR, "Advertencia: no se pudo eliminar el archivo temporal {$archivo}\n");
        }
    }
});

$pasadas = 0;
$fallidas = 0;

/**
 * Verifica una condición booleana dentro de una prueba.
 */
function check(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

/**
 * Comprueba que una operación lance una excepción esperada.
 */
function debe_rechazar(callable $fn, string $mensaje): void
{
    try {
        $fn();
    } catch (Throwable) {
        return;
    }
    throw new RuntimeException($mensaje);
}

/**
 * Ejecuta un caso de prueba e imprime su resultado.
 */
function prueba(string $id, string $descripcion, callable $fn): void
{
    global $pasadas, $fallidas;
    try {
        $fn();
        $pasadas++;
        echo "[OK] {$id} — {$descripcion}\n";
    } catch (Throwable $ex) {
        $fallidas++;
        echo "[FAIL] {$id} — {$descripcion}: {$ex->getMessage()}\n";
    }
}

$schema = file_get_contents(dirname(__DIR__) . '/database/schema.sql');
if ($schema === false) {
    fwrite(STDERR, "No se pudo leer database/schema.sql.\n");
    exit(1);
}

$db = db();
$db->exec($schema);

$normPath = static fn(string $p): string => strtolower(str_replace('\\', '/', realpath($p) ?: $p));
$dbList = $db->query('PRAGMA database_list')->fetchAll();
$dbFile = (string) ($dbList[0]['file'] ?? '');
$demoDb = dirname(__DIR__) . '/storage/filacero.sqlite';
if ($normPath($dbFile) !== $normPath($tmpDb) || $normPath($dbFile) === $normPath($demoDb)) {
    fwrite(STDERR, "Abortado: la conexión no apunta a la base temporal ({$dbFile}).\n");
    exit(1);
}
unset($dbList, $db);

$serviciosIds = [];
foreach ([
    ['ASE', 'Asesoría Académica', 'Orientación sobre materias, cargas y tutorías.'],
    ['CON', 'Constancias y Kardex', 'Emisión de constancias de estudio e historial académico.'],
    ['BEC', 'Becas y Apoyos', 'Información y seguimiento de becas institucionales.'],
    ['INS', 'Inscripciones', 'Trámites de inscripción, reinscripción y bajas.'],
] as [$prefijo, $nombre, $descripcion]) {
    $serviciosIds[$prefijo] = create_servicio([
        'prefijo'     => $prefijo,
        'nombre'      => $nombre,
        'descripcion' => $descripcion,
        'activo'      => 1,
    ]);
}

$operadoresIds = [
    'admin'     => create_operador('Administración Demo', 'admin', 'Admin2026!', 'admin', 1),
    'operador2' => create_operador('Operador Demo 2', 'operador2', 'Operador2026!', 'operador', 2),
    'operador3' => create_operador('Operador Demo 3', 'operador3', 'Operador2026!', 'operador', 3),
];

prueba('T-01', 'Emitir turno genera ASE-001 en pendiente', static function () use ($serviciosIds): void {
    $turno = emitir_turno($serviciosIds['ASE']);
    check($turno['folio'] === 'ASE-001', 'Se esperaba folio ASE-001.');
    check($turno['estado'] === 'pendiente', 'Se esperaba estado pendiente.');
    check((int) $turno['consecutivo'] === 1, 'Se esperaba consecutivo 1.');

    $recuperado = find_turno((int) $turno['id']);
    check($recuperado !== null, 'find_turno() no recuperó el turno recién emitido.');
    check($recuperado['folio'] === 'ASE-001', 'El folio recuperado no coincide.');
    check($recuperado['servicio_prefijo'] === 'ASE', 'El prefijo del servicio recuperado no es ASE.');
});

prueba('T-03', 'Cada servicio tiene su propia serie y mantiene orden de llegada', static function () use ($serviciosIds): void {
    $segundoAse = emitir_turno($serviciosIds['ASE']);
    check($segundoAse['folio'] === 'ASE-002', 'Se esperaba ASE-002 como segundo turno de Asesoría.');
    check((int) $segundoAse['consecutivo'] === 2, 'Se esperaba consecutivo 2 para ASE-002.');

    $primeroCon = emitir_turno($serviciosIds['CON']);
    check($primeroCon['folio'] === 'CON-001', 'Se esperaba CON-001 al iniciar serie de Constancias.');
    check((int) $primeroCon['consecutivo'] === 1, 'Se esperaba consecutivo 1 para CON-001.');

    $cola = cola_pendiente();
    $folios = array_column($cola, 'folio');
    check($folios === ['ASE-001', 'ASE-002', 'CON-001'], 'La cola no conserva el orden de llegada esperado.');
});

prueba('T-06', 'No emite turno de servicio inactivo o inexistente', static function () use ($serviciosIds): void {
    debe_rechazar(
        static fn() => emitir_turno(99999),
        'Debe rechazarse emitir turno para un servicio inexistente.'
    );

    $desactivado = set_servicio_activo($serviciosIds['INS'], false);
    check($desactivado === true, 'set_servicio_activo() debe devolver true al desactivar INS.');

    debe_rechazar(
        static fn() => emitir_turno($serviciosIds['INS']),
        'Debe rechazarse emitir turno de un servicio inactivo.'
    );

    $reactivado = set_servicio_activo($serviciosIds['INS'], true);
    check($reactivado === true, 'set_servicio_activo() debe devolver true al reactivar INS.');
});

prueba('T-07', 'Llamar siguiente respeta el orden de llegada', static function () use ($operadoresIds): void {
    $llamado = llamar_siguiente($operadoresIds['admin'], 1);
    check($llamado !== null, 'llamar_siguiente() debe devolver un turno cuando hay cola.');
    check($llamado['folio'] === 'ASE-001', 'El primer llamado debe ser ASE-001.');
    check($llamado['estado'] === 'llamado', 'El turno llamado debe quedar en estado llamado.');
    check((int) $llamado['operador_id'] === $operadoresIds['admin'], 'El operador_id no coincide con admin.');
    check((int) $llamado['ventanilla'] === 1, 'La ventanilla debe ser 1.');
    check(!empty($llamado['llamado_en']), 'Debe registrarse llamado_en.');

    debe_rechazar(
        static fn() => llamar_siguiente($operadoresIds['admin'], 1),
        'Un operador con turno activo no debe poder llamar otro.'
    );

    $segundoLlamado = llamar_siguiente($operadoresIds['operador2'], 2);
    check($segundoLlamado !== null && $segundoLlamado['folio'] === 'ASE-002', 'El segundo llamado debe ser ASE-002.');
    check(array_column(cola_pendiente(), 'folio') === ['CON-001'], 'Solo debe quedar CON-001 en la cola pendiente.');
});

prueba('T-08', 'Flujo llamado -> en_atencion -> atendido y bitácora', static function () use ($operadoresIds): void {
    $adminId = $operadoresIds['admin'];
    $activo = turno_activo_de($adminId);
    check($activo !== null && $activo['folio'] === 'ASE-001', 'El turno activo de admin debe ser ASE-001.');
    $turnoId = (int) $activo['id'];

    debe_rechazar(
        static fn() => cambiar_estado($turnoId, 'atendido', $adminId),
        'No se debe permitir pasar directo de llamado a atendido.'
    );

    $enAtencion = cambiar_estado($turnoId, 'en_atencion', $adminId);
    check($enAtencion['estado'] === 'en_atencion', 'El turno debe pasar a en_atencion.');
    check(!empty($enAtencion['atencion_en']), 'Debe registrarse atencion_en.');

    $atendido = cambiar_estado($turnoId, 'atendido', $adminId);
    check($atendido['estado'] === 'atendido', 'El turno debe pasar a atendido.');
    check(!empty($atendido['cerrado_en']), 'Debe registrarse cerrado_en.');

    $stmt = db()->prepare('SELECT estado_anterior, estado_nuevo, operador_id FROM atenciones WHERE turno_id = :id ORDER BY id ASC');
    $stmt->execute([':id' => $turnoId]);
    $bitacora = $stmt->fetchAll();
    unset($stmt);

    check(count($bitacora) === 3, 'La bitácora debe registrar exactamente 3 transiciones.');
    $pares = array_map(static fn(array $r): array => [$r['estado_anterior'], $r['estado_nuevo']], $bitacora);
    check(
        $pares === [['pendiente', 'llamado'], ['llamado', 'en_atencion'], ['en_atencion', 'atendido']],
        'Las transiciones en bitácora no coinciden.'
    );
    foreach ($bitacora as $row) {
        check((int) $row['operador_id'] === $adminId, 'El operador_id en bitácora debe ser admin.');
    }
});

prueba('T-09', 'No se puede regresar un turno atendido', static function () use ($operadoresIds): void {
    $adminId = $operadoresIds['admin'];
    $stmt = db()->prepare("SELECT id FROM turnos WHERE folio = 'ASE-001' LIMIT 1");
    $stmt->execute();
    $atendidoId = (int) $stmt->fetchColumn();
    check($atendidoId > 0, 'No se encontró ASE-001 en estado atendido.');

    foreach (['pendiente', 'llamado', 'en_atencion', 'cancelado'] as $destino) {
        debe_rechazar(
            static fn() => cambiar_estado($atendidoId, $destino, $adminId),
            "No se debe permitir cambiar un turno atendido a {$destino}."
        );
    }
});

prueba('T-10', 'Llamar siguiente nunca toma un cancelado o atendido', static function () use ($operadoresIds, $serviciosIds): void {
    $adminId = $operadoresIds['admin'];
    $becId   = $serviciosIds['BEC'];

    // Emitir un turno de Becas (BEC-001), llamarlo y cancelarlo con motivo
    $bec1 = emitir_turno($becId);
    $llamado = llamar_siguiente($adminId, 1, $becId);
    check($llamado !== null && $llamado['folio'] === $bec1['folio'], 'Debe llamar BEC-001 al filtrar por Becas.');

    $cancelado = cambiar_estado((int) $bec1['id'], 'cancelado', $adminId, 'No se presentó');
    check($cancelado['estado'] === 'cancelado', 'BEC-001 debe quedar cancelado.');
    check($cancelado['motivo_cancelacion'] === 'No se presentó', 'Debe guardarse el motivo de cancelación.');

    // Como no hay más turnos pendientes de Becas (aunque haya cancelado y atendido), llamar por Becas devuelve null
    $vacioBec = llamar_siguiente($adminId, 1, $becId);
    check($vacioBec === null, 'No debe llamar turnos cancelados ni atendidos al filtrar por servicio.');
});

prueba('T-11', 'Operar un turno inexistente se rechaza', static function () use ($operadoresIds): void {
    debe_rechazar(
        static fn() => cambiar_estado(99999, 'en_atencion', $operadoresIds['admin']),
        'Debe rechazarse operar un turno inexistente.'
    );
});

prueba('T-12', 'Un operador no puede mover el turno de otro', static function () use ($operadoresIds): void {
    $operador2Id = $operadoresIds['operador2'];
    $operador3Id = $operadoresIds['operador3'];
    $adminId = $operadoresIds['admin'];

    $ajeno = turno_activo_de($operador2Id);
    check($ajeno !== null && $ajeno['folio'] === 'ASE-002', 'operador2 debe tener ASE-002 activo.');
    $turnoId = (int) $ajeno['id'];

    $mensaje = '';
    try {
        cambiar_estado($turnoId, 'en_atencion', $operador3Id);
    } catch (ReglaNegocioException $e) {
        $mensaje = $e->getMessage();
    }
    check(
        str_starts_with($mensaje, 'Ese turno lo está atendiendo otro operador'),
        'operador3 no debe poder atender el turno de operador2.'
    );

    foreach (['atendido', 'cancelado'] as $destino) {
        debe_rechazar(
            static fn() => cambiar_estado($turnoId, $destino, $operador3Id),
            "operador3 no debe poder pasar a {$destino} el turno de operador2."
        );
    }
    debe_rechazar(
        static fn() => cambiar_estado($turnoId, 'en_atencion', $adminId),
        'El admin no debe poder atender el turno de otro operador.'
    );
    check(find_turno($turnoId)['estado'] === 'llamado', 'ASE-002 debe seguir en llamado tras los rechazos.');

    $cancelado = cambiar_estado($turnoId, 'cancelado', $adminId, 'Cancelado por administración');
    check($cancelado['estado'] === 'cancelado', 'El admin sí debe poder cancelar el turno de otro operador.');

    $stmt = db()->prepare("SELECT operador_id FROM atenciones WHERE turno_id = :id AND estado_nuevo = 'cancelado'");
    $stmt->execute([':id' => $turnoId]);
    check((int) $stmt->fetchColumn() === $adminId, 'La bitácora debe registrar al admin como quien canceló.');
});

prueba('T-13', 'Cola vacía no genera error', static function () use ($operadoresIds): void {
    $adminId = $operadoresIds['admin'];

    // Consumir el único turno pendiente restante (CON-001)
    $con1 = llamar_siguiente($adminId, 1);
    check($con1 !== null && $con1['folio'] === 'CON-001', 'Debe tomar CON-001.');
    cambiar_estado((int) $con1['id'], 'cancelado', $adminId, 'Prueba de vaciado');

    // Con la cola completamente vacía, llamar_siguiente debe devolver null sin lanzar excepción
    $resultado = llamar_siguiente($adminId, 1);
    check($resultado === null, 'llamar_siguiente() debe devolver null cuando la cola está vacía.');
});

prueba('T-02', '30 turnos seguidos generan 30 folios distintos', static function () use ($serviciosIds): void {
    $momento = '2090-01-10 09:00:00';
    $primero = emitir_turno($serviciosIds['ASE'], $momento);
    check($primero['folio'] === 'ASE-001', 'El primer turno del día debe ser ASE-001.');

    $folios = [];
    for ($i = 0; $i < 30; $i++) {
        $folios[] = emitir_turno($serviciosIds['ASE'], $momento)['folio'];
    }
    check(count(array_unique($folios)) === 30, 'Los 30 folios deben ser distintos.');
    check($folios[0] === 'ASE-002', 'El primero de los 30 debe ser ASE-002.');
    check($folios[29] === 'ASE-031', 'El último de los 30 debe ser ASE-031.');
});

prueba('T-04', 'La numeración se reinicia al día siguiente', static function () use ($serviciosIds): void {
    $aseId = $serviciosIds['ASE'];
    emitir_turno($aseId, '2090-02-10 23:59:59');
    $ultimo = emitir_turno($aseId, '2090-02-10 23:59:59');
    check($ultimo['folio'] === 'ASE-002', 'El último turno del día debe ser ASE-002.');

    $siguiente = emitir_turno($aseId, '2090-02-11 00:00:00');
    check($siguiente['folio'] === 'ASE-001', 'El primer turno del día siguiente debe ser ASE-001.');
    check($siguiente['fecha'] === '2090-02-11', 'El turno debe quedar con la fecha del día siguiente.');
    check((int) $siguiente['consecutivo'] === 1, 'El consecutivo debe reiniciar en 1.');
});

prueba('T-05', 'La base rechaza folios duplicados y reutilizar un prefijo no choca', static function () use ($serviciosIds): void {
    $aseId = $serviciosIds['ASE'];
    $conId = $serviciosIds['CON'];
    $momento = '2090-03-10 09:00:00';
    emitir_turno($aseId, $momento);

    $insertar = static function (int $servicioId, int $consecutivo, string $folio): string {
        $stmt = db()->prepare(
            'INSERT INTO turnos(servicio_id, fecha, consecutivo, folio, estado, creado_en)
             VALUES(?, ?, ?, ?, ?, ?)'
        );
        try {
            $stmt->execute([$servicioId, '2090-03-10', $consecutivo, $folio, 'pendiente', '2090-03-10 09:00:00']);
        } catch (PDOException $ex) {
            return $ex->getMessage();
        }
        return '';
    };
    check(
        str_contains($insertar($conId, 99, 'ASE-001'), 'UNIQUE constraint failed: turnos.fecha, turnos.folio'),
        'La base debe rechazar un folio repetido el mismo día.'
    );
    check(
        str_contains($insertar($aseId, 1, 'ASE-099'), 'UNIQUE constraint failed: turnos.servicio_id, turnos.fecha, turnos.consecutivo'),
        'La base debe rechazar un consecutivo repetido del mismo servicio y día.'
    );

    $momento = '2090-03-11 09:00:00';
    for ($i = 0; $i < 3; $i++) {
        emitir_turno($aseId, $momento);
    }
    $cambiar = db()->prepare('UPDATE servicios SET prefijo = ? WHERE id = ?');
    $cambiar->execute(['TMP', $aseId]);
    try {
        $cambiar->execute(['ASE', $conId]);
        $folios = [
            emitir_turno($conId, $momento)['folio'],
            emitir_turno($conId, $momento)['folio'],
        ];
        check($folios === ['ASE-004', 'ASE-005'], 'Al reutilizar un prefijo se debe avanzar al siguiente folio libre.');
    } finally {
        $cambiar->execute(['CON', $conId]);
        $cambiar->execute(['ASE', $aseId]);
    }
});

prueba('T-14', 'Login incorrecto se rechaza y bloquea al quinto intento', static function (): void {
    $_SESSION = [];

    check(verificar_credenciales('admin', 'ClaveMala') === null, 'Una contraseña incorrecta no debe iniciar sesión.');
    check(verificar_credenciales('nadie', 'Admin2026!') === null, 'Un usuario que no existe no debe iniciar sesión.');
    check(verificar_credenciales('admin', 'Admin2026!') !== null, 'Las credenciales correctas sí deben validar.');

    for ($intento = 1; $intento <= LOGIN_INTENTOS_MAXIMOS - 1; $intento++) {
        registrar_intento_fallido();
        check(!login_bloqueado(), "No debe bloquear en el intento {$intento}.");
    }

    registrar_intento_fallido();
    check(login_bloqueado(), 'Debe bloquear al quinto intento fallido.');
    $restantes = segundos_bloqueo_restantes();
    check($restantes > 0 && $restantes <= LOGIN_SEGUNDOS_BLOQUEO, 'El bloqueo debe durar como máximo 60 segundos.');

    $_SESSION['bloqueado_hasta'] = time() - 1;
    check(!login_bloqueado(), 'El bloqueo debe terminar al pasar el tiempo.');

    registrar_intento_fallido();
    limpiar_intentos_login();
    check(!isset($_SESSION['intentos_login']) && !isset($_SESSION['bloqueado_hasta']), 'Entrar bien debe limpiar los intentos.');

    $_SESSION = [];
});

prueba('T-15', 'Prefijo repetido o inválido se rechaza', static function (): void {
    $errRepetido = validate_servicio(['prefijo' => 'ASE', 'nombre' => 'Otro servicio', 'descripcion' => '']);
    check(isset($errRepetido['prefijo']), 'validate_servicio() debe rechazar prefijo repetido ASE.');

    $errDigitos = validate_servicio(['prefijo' => 'A1', 'nombre' => 'Con número', 'descripcion' => '']);
    check(isset($errDigitos['prefijo']), 'validate_servicio() debe rechazar prefijo con números A1.');

    $errCorto = validate_servicio(['prefijo' => 'A', 'nombre' => 'Muy corto', 'descripcion' => '']);
    check(isset($errCorto['prefijo']), 'validate_servicio() debe rechazar prefijo corto A.');

    $errLargo = validate_servicio(['prefijo' => 'ABCDE', 'nombre' => 'Muy largo', 'descripcion' => '']);
    check(isset($errLargo['prefijo']), 'validate_servicio() debe rechazar prefijo largo ABCDE.');

    $errValido = validate_servicio(['prefijo' => 'TIT', 'nombre' => 'Titulación', 'descripcion' => 'Trámites de titulación']);
    check($errValido === [], 'validate_servicio() debe aceptar datos válidos para TIT.');

    debe_rechazar(
        static fn() => create_servicio(['prefijo' => 'ASE', 'nombre' => 'Duplicado']),
        'Debe rechazarse en BD un prefijo repetido.'
    );
    debe_rechazar(
        static fn() => create_servicio(['prefijo' => 'A', 'nombre' => 'Muy corto']),
        'Debe rechazarse en BD un prefijo menor a 2 caracteres.'
    );
    debe_rechazar(
        static fn() => create_servicio(['prefijo' => 'ABCDE', 'nombre' => 'Muy largo']),
        'Debe rechazarse en BD un prefijo mayor a 4 caracteres.'
    );
});

prueba('T-16', 'Métricas del día: conteos, promedios, día vacío y fecha inválida', static function (): void {
    $pdo = db();
    $servicioId = (int) $pdo->query('SELECT id FROM servicios WHERE activo = 1 ORDER BY id LIMIT 1')->fetchColumn();
    $dia = '2030-03-10';

    $ids = [];
    foreach (['09:00:00', '09:00:10', '09:00:20', '09:00:30', '09:00:40'] as $hora) {
        $ids[] = (int) emitir_turno($servicioId, "{$dia} {$hora}")['id'];
    }
    [$a, $b, $c, $d, $f] = $ids;

    $fijar = $pdo->prepare(
        'UPDATE turnos
            SET estado = :estado, llamado_en = :llamado, atencion_en = :atencion,
                cerrado_en = :cerrado, motivo_cancelacion = :motivo
          WHERE id = :id'
    );
    $poner = static function (int $id, string $estado, ?string $ll, ?string $at, ?string $ce, ?string $mo) use ($fijar): void {
        $fijar->execute([
            ':estado' => $estado, ':llamado' => $ll, ':atencion' => $at,
            ':cerrado' => $ce, ':motivo' => $mo, ':id' => $id,
        ]);
    };

    // A: espera 60 s, atención 120 s
    $poner($a, 'atendido', "{$dia} 09:01:00", "{$dia} 09:01:30", "{$dia} 09:03:30", null);
    // B: espera 120 s, atención 30 s
    $poner($b, 'atendido', "{$dia} 09:02:10", "{$dia} 09:02:20", "{$dia} 09:02:50", null);
    // C: cancelado con motivo, espera 180 s
    $poner($c, 'cancelado', "{$dia} 09:03:20", null, "{$dia} 09:05:00", 'No se presentó');
    // D: se queda pendiente
    // F: llamado, espera 200 s
    $poner($f, 'llamado', "{$dia} 09:04:00", null, null, null);

    $m = metricas_del_dia($dia);
    check($m['fecha'] === $dia, 'La fecha devuelta debe ser la consultada.');
    check($m['emitidos'] === 5, "Emitidos debe ser 5, fue {$m['emitidos']}.");
    check($m['en_espera'] === 1, "En espera debe ser 1, fue {$m['en_espera']}.");
    check($m['en_curso'] === 1, "En curso debe ser 1, fue {$m['en_curso']}.");
    check($m['atendidos'] === 2, "Atendidos debe ser 2, fue {$m['atendidos']}.");
    check($m['cancelados'] === 1, "Cancelados debe ser 1, fue {$m['cancelados']}.");
    check(
        $m['en_espera'] + $m['en_curso'] + $m['atendidos'] + $m['cancelados'] === $m['emitidos'],
        'Los conteos por estado deben sumar los emitidos.'
    );
    check($m['espera_promedio'] === 140, 'Espera promedio debe ser 140 s, fue ' . var_export($m['espera_promedio'], true) . '.');
    check($m['atencion_promedio'] === 75, 'Atención promedio debe ser 75 s, fue ' . var_export($m['atencion_promedio'], true) . '.');
    check(count($m['motivos']) === 1, 'Debe listarse 1 cancelación.');
    check($m['motivos'][0]['motivo_cancelacion'] === 'No se presentó', 'Debe recuperarse el motivo de cancelación.');

    $vacio = metricas_del_dia('2030-03-11');
    check(
        $vacio['emitidos'] === 0 && $vacio['en_espera'] === 0 && $vacio['atendidos'] === 0 && $vacio['cancelados'] === 0,
        'Un día sin turnos debe tener todos los conteos en 0.'
    );
    check($vacio['espera_promedio'] === null && $vacio['atencion_promedio'] === null, 'Un día sin turnos debe tener promedios null.');
    check($vacio['motivos'] === [], 'Un día sin turnos no debe tener motivos.');

    check(fecha_valida('2026-12-01'), 'Debe aceptar una fecha válida.');
    check(fecha_valida('2028-02-29'), 'Debe aceptar el 29 de febrero de un año bisiesto.');
    foreach (['2026-02-31', '2026-13-01', 'hola', '', '01-12-2026', '2026-1-5'] as $mala) {
        check(!fecha_valida($mala), "Debe rechazar la fecha '{$mala}'.");
    }

    check(duracion_legible(null) === '—', 'Sin dato debe mostrarse como —.');
    check(duracion_legible(45) === '45 s', '45 segundos mal formateado.');
    check(duracion_legible(200) === '3 min 20 s', '200 segundos mal formateado.');
});

$total = $pasadas + $fallidas;
echo "\nResumen: {$pasadas}/{$total} pruebas OK (base temporal limpia)\n";
exit($fallidas === 0 ? 0 : 1);
