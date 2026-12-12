<?php

/**
 * Devuelve la hora de un rango de atención como minutos desde medianoche.
 */
function minutos_hora_atencion(string $hora): ?int
{
    $hora = trim($hora);
    if (!preg_match('/^(\d{1,2})(?::(\d{2}))?\s*(AM|PM)?$/i', $hora, $m)) {
        return null;
    }

    $horas = (int)$m[1];
    $minutos = isset($m[2]) ? (int)$m[2] : 0;
    $meridiano = strtoupper($m[3] ?? '');
    if ($meridiano === 'PM' && $horas < 12) $horas += 12;
    if ($meridiano === 'AM' && $horas === 12) $horas = 0;
    if ($horas > 23 || $minutos > 59) return null;

    return ($horas * 60) + $minutos;
}

/**
 * Genera turnos cada hora, dejando una hora de preparación antes del cierre.
 * El rango de apertura/cierre es la fuente principal de verdad. Esto evita
 * que los turnos antiguos de horarios_recogida dejen el punto sin opciones
 * después de cambiar el horario desde el panel.
 */
function turnos_desde_horario_atencion(string $horario): array
{
    if (!preg_match('/(\d{1,2}(?::\d{2})?\s*(?:AM|PM)?)\s*(?:-|–|—|a)\s*(\d{1,2}(?::\d{2})?\s*(?:AM|PM)?)/iu', $horario, $m)) {
        return [];
    }

    $apertura = minutos_hora_atencion($m[1]);
    $cierre = minutos_hora_atencion($m[2]);
    if ($apertura === null || $cierre === null) return [];
    if ($cierre <= $apertura) $cierre += 24 * 60;

    $inicio = $apertura + 60;
    $fin = $cierre - 60;
    $turnos = [];
    for ($minuto = $inicio; $minuto <= $fin; $minuto += 60) {
        $hora = $minuto % (24 * 60);
        $horas = intdiv($hora, 60);
        $minutos = $hora % 60;
        $turnos[] = date('h:i A', mktime($horas, $minutos, 0, 1, 1, 2000));
    }
    return $turnos;
}

/**
 * Devuelve los turnos activos por punto. Los puntos sin turnos explícitos
 * usan su rango de apertura/cierre para no quedar inutilizables.
 */
function horarios_activos_por_punto(PDO $pdo): array
{
    $puntos = $pdo->query(
        "SELECT p.id, p.horario_atencion
         FROM puntos_recogida p
         JOIN sucursales s ON s.id = p.sucursal_id
         WHERE p.activo = 1 AND s.activo = 1
         ORDER BY p.id"
    )->fetchAll();

    $turnos = $pdo->query(
        "SELECT h.punto_id, h.hora
         FROM horarios_recogida h
         JOIN puntos_recogida p ON p.id = h.punto_id
         JOIN sucursales s ON s.id = p.sucursal_id
         WHERE h.activo = 1 AND p.activo = 1 AND s.activo = 1
         ORDER BY h.punto_id, h.id"
    )->fetchAll();

    $por_punto = [];
    foreach ($turnos as $turno) {
        $por_punto[(int)$turno['punto_id']][] = (string)$turno['hora'];
    }

    foreach ($puntos as $punto) {
        $punto_id = (int)$punto['id'];
        $turnos_por_rango = turnos_desde_horario_atencion((string)$punto['horario_atencion']);
        if (!empty($turnos_por_rango)) {
            // El horario que el administrador acaba de guardar reemplaza los
            // slots persistidos anteriormente. Así abrir/cerrar el local se
            // refleja inmediatamente en web y API.
            $por_punto[$punto_id] = $turnos_por_rango;
        } elseif (!isset($por_punto[$punto_id])) {
            $por_punto[$punto_id] = [];
        }
    }

    $resultado = [];
    foreach ($por_punto as $punto_id => $horas) {
        foreach (array_values(array_unique($horas)) as $hora) {
            $resultado[] = ['punto_id' => $punto_id, 'hora' => $hora];
        }
    }
    return $resultado;
}

function horario_disponible_en_punto(PDO $pdo, int $punto_id, string $hora): bool
{
    foreach (horarios_activos_por_punto($pdo) as $turno) {
        if ((int)$turno['punto_id'] === $punto_id && (string)$turno['hora'] === $hora) return true;
    }
    return false;
}
