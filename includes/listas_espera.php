<?php

require_once __DIR__ . '/roster.php';

const WAITLIST_STATES = ['espera' => 'A la espera / Sin contactar', 'asignada' => 'Plaza asignada', 'no_interesa' => 'No le interesa'];

/** Campos que se leen del pegado, en el orden en que se reconocen las cabeceras. */
const WAITLIST_FIELDS = [
    'marca_temporal' => 'Marca temporal',
    'fecha_nacimiento' => 'Fecha de nacimiento',
    'telefono' => 'Teléfono',
    'email' => 'Email',
    'tutor' => 'Padre/madre/tutor',
    'piscina' => 'Piscina',
    'apellidos' => 'Apellidos',
    'nombre' => 'Nombre',
];

function waitlistNormalizeHeader(string $value): string
{
    $value = mb_strtolower(trim($value), 'UTF-8');
    $value = strtr($value, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    return preg_replace('/\s+/u', ' ', $value);
}

/**
 * Asigna un campo a una cabecera. El orden importa: "Teléfono del padre" es
 * teléfono y "Nombre padre/madre/tutor" es tutor, no nombre.
 */
function waitlistHeaderField(string $header): ?string
{
    $h = waitlistNormalizeHeader($header);
    if ($h === '') return null;
    $patterns = [
        'marca_temporal' => '/marca temporal|timestamp|fecha de (envio|solicitud|inscripcion)/',
        'fecha_nacimiento' => '/nacimiento/',
        'telefono' => '/telefono|movil|tlf|telf/',
        'email' => '/e-?mail|correo/',
        'tutor' => '/padre|madre|tutor/',
        'piscina' => '/piscina|instalacion/',
        'apellidos' => '/apellido/',
        'nombre' => '/nombre/',
    ];
    foreach ($patterns as $field => $pattern) {
        if (preg_match($pattern, $h)) return $field;
    }
    return null;
}

/** Celdas separadas por tabulador, respetando las comillas que añade Google Sheets. */
function waitlistSplitRows(string $text): array
{
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
    $firstLine = strtok($text, "\n") ?: '';
    $delimiter = "\t";
    if (strpos($firstLine, "\t") === false) {
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';
    }

    $rows = [];
    $row = [];
    $cell = '';
    $quoted = false;
    $length = strlen($text);
    for ($i = 0; $i < $length; $i++) {
        $char = $text[$i];
        if ($quoted) {
            if ($char === '"' && ($text[$i + 1] ?? '') === '"') { $cell .= '"'; $i++; }
            elseif ($char === '"') $quoted = false;
            else $cell .= $char;
        } elseif ($char === '"' && $cell === '') {
            $quoted = true;
        } elseif ($char === $delimiter) {
            $row[] = $cell; $cell = '';
        } elseif ($char === "\n") {
            $row[] = $cell; $rows[] = $row; $row = []; $cell = '';
        } else {
            $cell .= $char;
        }
    }
    if ($cell !== '' || $row) { $row[] = $cell; $rows[] = $row; }
    return $rows;
}

/** Acepta 03/11/2026 9:05:01, 3-11-2026, 2026-11-03 10:00... Devuelve null si no es una fecha. */
function waitlistParseDate(string $value, bool $withTime): ?string
{
    $value = trim($value);
    if ($value === '') return null;
    if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})(?:[ T,]+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $value, $m)) {
        [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } elseif (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T]+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $value, $m)) {
        [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } else {
        return null;
    }
    if (!checkdate($mo, $d, $y)) return null;
    $date = sprintf('%04d-%02d-%02d', $y, $mo, $d);
    if (!$withTime) return $date;
    $hour = (int) ($m[4] ?? 0);
    $minute = (int) ($m[5] ?? 0);
    $second = (int) ($m[6] ?? 0);
    if ($hour > 23 || $minute > 59 || $second > 59) return null;
    return sprintf('%s %02d:%02d:%02d', $date, $hour, $minute, $second);
}

/**
 * Lee el listado pegado desde la hoja del formulario. La primera fila con
 * contenido es la cabecera. Devuelve las filas válidas y los avisos por línea.
 */
function waitlistParsePaste(string $text): array
{
    $rows = array_values(array_filter(waitlistSplitRows($text), static fn($r) => trim(implode('', $r)) !== ''));
    if (!$rows) throw new DomainException('No hay nada que importar: pega el listado con su fila de cabecera.');

    $map = [];
    foreach ($rows[0] as $index => $header) {
        $field = waitlistHeaderField($header);
        if ($field !== null && !in_array($field, $map, true)) $map[$index] = $field;
    }
    $missing = array_diff(['nombre', 'apellidos'], $map);
    if ($missing) {
        throw new DomainException('No se encuentran las columnas de ' . implode(' y ', array_map(static fn($f) => mb_strtolower(WAITLIST_FIELDS[$f], 'UTF-8'), $missing))
            . '. Copia también la fila de cabecera de la hoja.');
    }

    $people = [];
    $warnings = [];
    foreach (array_slice($rows, 1) as $offset => $cells) {
        $line = $offset + 2;
        $person = array_fill_keys(array_keys(WAITLIST_FIELDS), null);
        foreach ($map as $index => $field) {
            $value = trim(preg_replace('/\s+/u', ' ', (string) ($cells[$index] ?? '')));
            $person[$field] = $value === '' ? null : $value;
        }
        if ($person['nombre'] === null) {
            $warnings[] = ['linea' => $line, 'mensaje' => 'Fila sin nombre; no se importa.'];
            continue;
        }
        $person['apellidos'] = $person['apellidos'] ?? '';
        foreach (['marca_temporal' => true, 'fecha_nacimiento' => false] as $field => $withTime) {
            if ($person[$field] === null) continue;
            $parsed = waitlistParseDate($person[$field], $withTime);
            if ($parsed === null) $warnings[] = ['linea' => $line, 'mensaje' => WAITLIST_FIELDS[$field] . ' "' . $person[$field] . '" no se entiende; se deja vacía.'];
            $person[$field] = $parsed;
        }
        if ($person['marca_temporal'] === null && in_array('marca_temporal', $map, true)) {
            $warnings[] = ['linea' => $line, 'mensaje' => 'Sin marca temporal: irá al final de la lista.'];
        }
        $person['linea'] = $line;
        $people[] = $person;
    }

    return [
        'personas' => $people,
        'avisos' => $warnings,
        'columnas' => array_values(array_map(static fn($f) => WAITLIST_FIELDS[$f], $map)),
    ];
}

/** Una misma solicitud pegada dos veces no se duplica. */
function waitlistPersonKey(array $person): string
{
    return rosterKey((string) $person['nombre'], (string) $person['apellidos']) . "\x1f" . ($person['marca_temporal'] ?? '');
}

function waitlistCanAccessCenter(PDO $pdo, array $admin, int $centerId): bool
{
    if ($admin['role'] === 'superadmin') {
        $stmt = $pdo->prepare('SELECT 1 FROM centros WHERE id = ?');
        $stmt->execute([$centerId]);
    } else {
        $stmt = $pdo->prepare('SELECT 1 FROM admin_asignaciones WHERE admin_id = ? AND centro_id = ?');
        $stmt->execute([$admin['id'], $centerId]);
    }
    return (bool) $stmt->fetchColumn();
}

/** Actividades vigentes del centro, para elegir a cuáles se aplica una lista. */
function waitlistCenterActivities(PDO $pdo, int $centerId): array
{
    $stmt = $pdo->prepare(
        "SELECT a.id, a.nombre, a.grupo, a.dias_semana, a.hora_inicio, a.hora_fin, a.fecha_inicio, a.fecha_fin,
                i.id AS instalacion_id, i.nombre AS instalacion,
                (SELECT COUNT(*) FROM inscritos ins WHERE ins.actividad_id = a.id AND ins.activo = 1) AS inscritos
         FROM actividades a
         JOIN instalaciones i ON i.id = a.instalacion_id
         WHERE i.centro_id = ? AND a.retirada_at IS NULL AND (a.fecha_fin IS NULL OR a.fecha_fin >= CURDATE())
         ORDER BY i.nombre, a.nombre, a.grupo"
    );
    $stmt->execute([$centerId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Valida que todas las actividades pertenecen al centro. */
function waitlistValidateActivities(PDO $pdo, int $centerId, array $activityIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $activityIds), static fn($id) => $id > 0)));
    if (!$ids) throw new DomainException('Elige al menos una actividad para la lista de espera.');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT a.id FROM actividades a JOIN instalaciones i ON i.id = a.instalacion_id WHERE i.centro_id = ? AND a.id IN ($placeholders)");
    $stmt->execute(array_merge([$centerId], $ids));
    if (count($stmt->fetchAll(PDO::FETCH_COLUMN)) !== count($ids)) throw new DomainException('Alguna actividad no pertenece a este centro.');
    return $ids;
}

function waitlistComment(PDO $pdo, int $personId, ?int $adminId, string $text): void
{
    $pdo->prepare('INSERT INTO lista_espera_comentarios (persona_id, admin_id, texto) VALUES (?, ?, ?)')->execute([$personId, $adminId, $text]);
}

function waitlistActivityLabel(array $activity): string
{
    return trim($activity['nombre'] . ($activity['grupo'] ? ' · ' . $activity['grupo'] : '') . ($activity['instalacion'] ? ' (' . $activity['instalacion'] . ')' : ''));
}
