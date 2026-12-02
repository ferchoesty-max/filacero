<?php
declare(strict_types=1);


function fecha_valida(string $fecha): bool
{
    $dt = DateTime::createFromFormat('!Y-m-d', $fecha);
    return $dt !== false && $dt->format('Y-m-d') === $fecha;
}

function metricas_del_dia(string $fecha): array
{
    $pdo = db();

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS emitidos,
                COALESCE(SUM(estado = 'pendiente'), 0) AS en_espera,
                COALESCE(SUM(estado IN ('llamado', 'en_atencion')), 0) AS en_curso,
                COALESCE(SUM(estado = 'atendido'), 0) AS atendidos,
                COALESCE(SUM(estado = 'cancelado'), 0) AS cancelados
           FROM turnos
          WHERE fecha = :fecha"
    );
    $stmt->execute([':fecha' => $fecha]);
    $conteos = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare(
        "SELECT AVG(strftime('%s', llamado_en) - strftime('%s', creado_en))
           FROM turnos
          WHERE fecha = :fecha AND llamado_en IS NOT NULL"
    );
    $stmt->execute([':fecha' => $fecha]);
    $espera = $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT AVG(strftime('%s', cerrado_en) - strftime('%s', atencion_en))
           FROM turnos
          WHERE fecha = :fecha AND estado = 'atendido'
            AND atencion_en IS NOT NULL AND cerrado_en IS NOT NULL"
    );
    $stmt->execute([':fecha' => $fecha]);
    $atencion = $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT t.folio, s.nombre AS servicio_nombre, t.motivo_cancelacion, t.cerrado_en
           FROM turnos t
           JOIN servicios s ON s.id = t.servicio_id
          WHERE t.fecha = :fecha AND t.estado = 'cancelado'
          ORDER BY t.id ASC"
    );
    $stmt->execute([':fecha' => $fecha]);

    return [
        'fecha'             => $fecha,
        'emitidos'          => (int) $conteos['emitidos'],
        'en_espera'         => (int) $conteos['en_espera'],
        'en_curso'          => (int) $conteos['en_curso'],
        'atendidos'         => (int) $conteos['atendidos'],
        'cancelados'        => (int) $conteos['cancelados'],
        'espera_promedio'   => $espera === null || $espera === false ? null : (int) round((float) $espera),
        'atencion_promedio' => $atencion === null || $atencion === false ? null : (int) round((float) $atencion),
        'motivos'           => $stmt->fetchAll(PDO::FETCH_ASSOC),
    ];
}

function duracion_legible(?int $segundos): string
{
    if ($segundos === null) {
        return '—';
    }
    if ($segundos < 60) {
        return $segundos . ' s';
    }
    return intdiv($segundos, 60) . ' min ' . ($segundos % 60) . ' s';
}