<?php
/**
 * Carga personas pegando el listado de la hoja del formulario.
 * Sin "confirmar" solo devuelve la vista previa; las solicitudes ya cargadas no se repiten.
 */
require_once __DIR__ . '/_bootstrap.php';

waitlistRun($pdo, 'Error importando lista de espera', function () use ($pdo, $admin_info) {
    $input = waitlistReadJson();
    $list = waitlistRequireList($pdo, $admin_info, (int) ($input['lista_id'] ?? 0));
    // La tabla de «Cargar personas» manda las filas ya separadas por campo; el texto pegado sigue valiendo.
    if (isset($input['filas']) && is_array($input['filas'])) {
        if (count($input['filas']) > 5000) waitlistFail(400, 'Como máximo 5.000 filas por carga.');
        $records = [];
        foreach (array_values($input['filas']) as $index => $row) $records[$index + 1] = is_array($row) ? $row : [];
        $parsed = waitlistParseRecords($records);
        if (!$parsed['personas'] && !$parsed['avisos']) waitlistFail(400, 'La tabla está vacía: carga un Excel o escribe las personas.');
    } else {
        $parsed = waitlistParsePaste((string) ($input['texto'] ?? ''));
    }

    $stmt = $pdo->prepare('SELECT nombre, apellidos, marca_temporal, telefono, email FROM lista_espera_personas WHERE lista_id = ?');
    $stmt->execute([$list['id']]);
    $seen = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $seen[waitlistPersonKey($row)] = true;

    $new = [];
    $duplicates = 0;
    foreach ($parsed['personas'] as $person) {
        $key = waitlistPersonKey($person);
        if (isset($seen[$key])) { $duplicates++; continue; }
        $seen[$key] = true;
        $new[] = $person;
    }

    $summary = [
        'nuevas' => count($new),
        'duplicadas' => $duplicates,
        'avisos' => $parsed['avisos'],
        'columnas' => $parsed['columnas'] ?? [],
        'muestra' => array_map(static fn($p) => trim($p['nombre'] . ' ' . $p['apellidos']) ?: ($p['telefono'] ?? $p['email'] ?? 'Sin nombre'), array_slice($new, 0, 8)),
    ];
    if (empty($input['confirmar'])) return ['vista_previa' => $summary];

    $pdo->beginTransaction();
    $insert = $pdo->prepare(
        'INSERT INTO lista_espera_personas
            (lista_id, marca_temporal, nombre, apellidos, fecha_nacimiento, tutor, piscina, telefono, email, updated_by_admin_id)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($new as $p) {
        $insert->execute([
            $list['id'], $p['marca_temporal'], mb_substr($p['nombre'], 0, 100, 'UTF-8'), mb_substr($p['apellidos'], 0, 150, 'UTF-8'),
            $p['fecha_nacimiento'], $p['tutor'] === null ? null : mb_substr($p['tutor'], 0, 200, 'UTF-8'),
            $p['piscina'] === null ? null : mb_substr($p['piscina'], 0, 150, 'UTF-8'),
            $p['telefono'] === null ? null : mb_substr($p['telefono'], 0, 50, 'UTF-8'),
            $p['email'] === null ? null : mb_substr($p['email'], 0, 150, 'UTF-8'),
            (int) $admin_info['id'],
        ]);
    }
    $pdo->commit();

    return ['importadas' => count($new), 'duplicadas' => $duplicates, 'message' => count($new) . ' personas añadidas a la lista'];
});
