<?php

require_once __DIR__ . '/roster.php';

const WAITLIST_STATES = ['espera' => 'A la espera / Sin contactar', 'asignada' => 'Plaza asignada', 'no_interesa' => 'No le interesa'];

/**
 * Campos que se leen del pegado, en el orden en que se reconocen las cabeceras.
 * La columna `piscina` guarda la instalación: se llamaba así cuando la lista era solo de piscinas.
 */
const WAITLIST_FIELDS = [
    'marca_temporal' => 'Fecha y hora de inscripción',
    'fecha_nacimiento' => 'Fecha de nacimiento',
    'telefono' => 'Teléfono',
    'email' => 'Email',
    'tutor' => 'Padre/madre/tutor',
    'piscina' => 'Instalación',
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
        'marca_temporal' => '/marca temporal|timestamp|fecha (y hora )?de (envio|solicitud|inscripcion)/',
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
    if (!array_intersect(WAITLIST_IDENTITY_FIELDS, $map)) {
        throw new DomainException('No se encuentra ninguna columna de nombre, apellidos, teléfono o email. Copia también la fila de cabecera de la hoja.');
    }

    $records = [];
    foreach (array_slice($rows, 1) as $offset => $cells) {
        $record = [];
        foreach ($map as $index => $field) $record[$field] = (string) ($cells[$index] ?? '');
        $records[$offset + 2] = $record;
    }
    $result = waitlistParseRecords($records, in_array('marca_temporal', $map, true));
    $result['columnas'] = array_values(array_map(static fn($f) => WAITLIST_FIELDS[$f], $map));
    return $result;
}

/**
 * Filas ya separadas por campo (tabla editable, Excel o pegado), indexadas por
 * su número de fila para los avisos. Devuelve las personas válidas y los avisos.
 */
function waitlistParseRecords(array $records, bool $warnMissingStamp = true): array
{
    $people = [];
    $warnings = [];
    foreach ($records as $line => $record) {
        $person = array_fill_keys(array_keys(WAITLIST_FIELDS), null);
        foreach (array_keys(WAITLIST_FIELDS) as $field) {
            $value = trim(preg_replace('/\s+/u', ' ', (string) ($record[$field] ?? '')));
            $person[$field] = $value === '' ? null : $value;
        }
        // Las filas vacías de la tabla no cuentan ni avisan.
        if (!array_filter($person, static fn($v) => $v !== null)) continue;
        if (!waitlistHasIdentity($person)) {
            $warnings[] = ['linea' => $line, 'mensaje' => 'Fila sin nombre, apellidos, teléfono ni email; no se importa.'];
            continue;
        }
        $person['nombre'] = $person['nombre'] ?? '';
        $person['apellidos'] = $person['apellidos'] ?? '';
        foreach (['marca_temporal' => true, 'fecha_nacimiento' => false] as $field => $withTime) {
            if ($person[$field] === null) continue;
            $parsed = waitlistParseDate($person[$field], $withTime);
            if ($parsed === null) $warnings[] = ['linea' => $line, 'mensaje' => WAITLIST_FIELDS[$field] . ' "' . $person[$field] . '" no se entiende; se deja vacía.'];
            $person[$field] = $parsed;
        }
        if ($person['marca_temporal'] === null && $warnMissingStamp) {
            $warnings[] = ['linea' => $line, 'mensaje' => 'Sin fecha y hora de inscripción: irá al final de la lista.'];
        }
        $person['linea'] = $line;
        $people[] = $person;
    }

    return ['personas' => $people, 'avisos' => $warnings];
}

/**
 * Lee un Excel (.xlsx) o CSV con las columnas de la lista de espera. Busca la
 * cabecera en las 10 primeras filas. Las fechas de Excel salen como texto
 * dd/mm/aaaa para que se vean igual que en la hoja y se puedan corregir.
 */
function waitlistSpreadsheet(string $path, string $extension, ?string $selectedSheet = null): array
{
    require_once __DIR__ . '/../vendor/autoload.php';
    if (!in_array($extension, ['xlsx', 'csv'], true)) throw new DomainException('Selecciona un archivo Excel (.xlsx) o CSV.');
    $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReader($extension === 'xlsx' ? 'Xlsx' : 'Csv');
    if ($extension === 'xlsx') {
        foreach ($reader->listWorksheetInfo($path) as $info) {
            if ($info['totalRows'] > 5010 || $info['totalColumns'] > 50) throw new DomainException('La hoja supera 5.000 filas o 50 columnas.');
        }
    } else {
        $handle = fopen($path, 'r');
        if (!$handle) throw new DomainException('No se pudo abrir el CSV.');
        $firstLine = (string) fgets($handle);
        fclose($handle);
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        if (substr_count($firstLine, "\t") > max(substr_count($firstLine, ';'), substr_count($firstLine, ','))) $delimiter = "\t";
        $reader->setDelimiter($delimiter);
        $reader->setInputEncoding('UTF-8');
    }
    $workbook = $reader->load($path);
    try {
        $lists = [];
        foreach ($workbook->getWorksheetIterator() as $sheet) {
            if ($selectedSheet !== null && $sheet->getTitle() !== $selectedSheet) continue;
            $lastRow = $sheet->getHighestDataRow();
            $lastColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
            if ($lastRow > 5010 || $lastColumn > 50) throw new DomainException('La hoja supera 5.000 filas o 50 columnas.');
            $headers = null;
            $headerRow = null;
            for ($r = 1; $r <= min(10, $lastRow); $r++) {
                $mapped = [];
                for ($c = 1; $c <= $lastColumn; $c++) {
                    $field = waitlistHeaderField((string) $sheet->getCell([$c, $r])->getValue());
                    if ($field !== null && !in_array($field, $mapped, true)) $mapped[$c] = $field;
                }
                if (array_intersect(WAITLIST_IDENTITY_FIELDS, $mapped) && count($mapped) >= 2) {
                    $headers = $mapped; $headerRow = $r; break;
                }
            }
            if (!$headers) continue;
            $rows = [];
            for ($r = $headerRow + 1; $r <= $lastRow; $r++) {
                $row = array_fill_keys(array_keys(WAITLIST_FIELDS), '');
                foreach ($headers as $column => $field) {
                    $cell = $sheet->getCell([$column, $r]);
                    // Nunca se ejecutan fórmulas: se usa el último valor guardado en el archivo.
                    $value = $cell->getDataType() === 'f' ? $cell->getOldCalculatedValue() : $cell->getValue();
                    if (is_numeric($value) && in_array($field, ['marca_temporal', 'fecha_nacimiento'], true) && \PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
                        $date = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value);
                        $value = $date->format($field === 'marca_temporal' ? 'd/m/Y H:i:s' : 'd/m/Y');
                    }
                    $row[$field] = trim((string) $value);
                }
                if (implode('', $row) !== '') $rows[] = $row;
            }
            if ($rows) $lists[$sheet->getTitle()] = ['rows' => $rows, 'columnas' => array_values(array_map(static fn($f) => WAITLIST_FIELDS[$f], $headers))];
        }
        if (!$lists) throw new DomainException('No se encontró una hoja con columnas de nombre, apellidos, teléfono o email.');
        if (count($lists) > 1) return ['necesita_hoja' => true, 'hojas' => array_keys($lists)];
        return ['necesita_hoja' => false, 'hoja' => array_key_first($lists)] + reset($lists);
    } finally {
        $workbook->disconnectWorksheets();
    }
}

/**
 * Una misma solicitud pegada dos veces no se duplica. Sin nombre ni apellidos
 * se distingue por el contacto, para no juntar a dos personas anónimas.
 */
function waitlistPersonKey(array $person): string
{
    $key = rosterKey((string) $person['nombre'], (string) $person['apellidos']) . "\x1f" . ($person['marca_temporal'] ?? '');
    if (trim($person['nombre'] . $person['apellidos']) === '') {
        $key .= "\x1f" . mb_strtolower(trim(($person['telefono'] ?? '') . "\x1f" . ($person['email'] ?? '')), 'UTF-8');
    }
    return $key;
}

/** Ningún dato es obligatorio, pero hace falta al menos uno para saber quién es. */
const WAITLIST_IDENTITY_FIELDS = ['nombre', 'apellidos', 'telefono', 'email'];

function waitlistHasIdentity(array $person): bool
{
    foreach (WAITLIST_IDENTITY_FIELDS as $field) {
        if (trim((string) ($person[$field] ?? '')) !== '') return true;
    }
    return false;
}

/**
 * Datos de una persona escritos a mano (añadir o editar). Devuelve los valores
 * listos para guardar; nombre y apellidos van como texto vacío si no se ponen.
 */
function waitlistPersonFromForm(array $input): array
{
    $limits = ['nombre' => 100, 'apellidos' => 150, 'tutor' => 200, 'piscina' => 150, 'telefono' => 50, 'email' => 150];
    $person = [];
    foreach ($limits as $field => $max) {
        $value = trim(preg_replace('/\s+/u', ' ', (string) ($input[$field] ?? '')));
        if (mb_strlen($value, 'UTF-8') > $max) {
            throw new DomainException('El campo ' . mb_strtolower(WAITLIST_FIELDS[$field], 'UTF-8') . " admite como máximo $max caracteres.");
        }
        $person[$field] = $value === '' ? null : $value;
    }
    if (!waitlistHasIdentity($person)) {
        throw new DomainException('Rellena al menos el nombre, los apellidos, el teléfono o el email.');
    }
    if ($person['email'] !== null && !filter_var($person['email'], FILTER_VALIDATE_EMAIL)) {
        throw new DomainException('El email no es válido.');
    }
    $person['nombre'] = $person['nombre'] ?? '';
    $person['apellidos'] = $person['apellidos'] ?? '';

    // El navegador manda 2026-11-12T10:30 (fecha y hora) y 2018-05-14 (nacimiento).
    $person['marca_temporal'] = null;
    $stamp = str_replace('T', ' ', trim((string) ($input['marca_temporal'] ?? '')));
    if ($stamp !== '') {
        $person['marca_temporal'] = waitlistParseDate($stamp, true);
        if ($person['marca_temporal'] === null) throw new DomainException('La fecha y hora de inscripción no es válida.');
    }
    $person['fecha_nacimiento'] = null;
    $birth = trim((string) ($input['fecha_nacimiento'] ?? ''));
    if ($birth !== '') {
        $person['fecha_nacimiento'] = waitlistParseDate($birth, false);
        if ($person['fecha_nacimiento'] === null) throw new DomainException('La fecha de nacimiento no es válida.');
    }
    return $person;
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

/** Las listas de espera solo existen en los centros que las tienen activadas (un superadmin lo decide). */
function waitlistCenterEnabled(PDO $pdo, int $centerId): bool
{
    $stmt = $pdo->prepare('SELECT listas_espera_activas FROM centros WHERE id = ?');
    $stmt->execute([$centerId]);
    return (int) $stmt->fetchColumn() === 1;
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
