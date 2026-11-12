<?php
/**
 * La persona acepta plaza: se inscribe en una o varias actividades de su
 * lista, igual que un alta manual, y queda marcada como "Plaza asignada".
 */
require_once __DIR__ . '/_bootstrap.php';

waitlistRun($pdo, 'Error asignando plaza desde lista de espera', function () use ($pdo, $admin_info) {
    $input = waitlistReadJson();
    $person = waitlistRequirePerson($pdo, $admin_info, (int) ($input['persona_id'] ?? 0));
    $personId = (int) $person['id'];
    if (trim($person['nombre']) === '' || trim($person['apellidos']) === '') {
        waitlistFail(400, 'Faltan el nombre o los apellidos de esta persona; edítala antes de inscribirla.');
    }

    $requested = array_values(array_unique(array_filter(array_map('intval', (array) ($input['actividad_ids'] ?? [])))));
    if (!$requested) waitlistFail(400, 'Elige al menos una actividad.');
    $stmt = $pdo->prepare(
        'SELECT a.id, a.nombre, a.grupo, i.nombre AS instalacion
         FROM lista_espera_actividades la
         JOIN actividades a ON a.id = la.actividad_id
         JOIN instalaciones i ON i.id = a.instalacion_id
         WHERE la.lista_id = ?'
    );
    $stmt->execute([$person['lista_id']]);
    $allowed = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $allowed[(int) $row['id']] = $row;
    foreach ($requested as $activityId) {
        if (!isset($allowed[$activityId])) waitlistFail(400, 'Solo se puede asignar plaza en las actividades de esta lista.');
    }

    $today = date('Y-m-d');
    $labels = [];
    $results = [];
    $pdo->beginTransaction();
    $lock = $pdo->prepare('SELECT id FROM actividades WHERE id = ? FOR UPDATE');
    $place = $pdo->prepare(
        'INSERT INTO lista_espera_plazas (persona_id, actividad_id, inscrito_id) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE inscrito_id = VALUES(inscrito_id)'
    );
    foreach ($requested as $activityId) {
        $lock->execute([$activityId]);
        $result = rosterEnsureActive($pdo, $activityId, $person['nombre'], $person['apellidos'], $today);
        $place->execute([$personId, $activityId, $result['id']]);
        $label = waitlistActivityLabel($allowed[$activityId]);
        $labels[] = $label;
        $results[] = ['actividad' => $label, 'accion' => $result['accion']];
    }
    $pdo->prepare("UPDATE lista_espera_personas SET estado = 'asignada', updated_by_admin_id = ? WHERE id = ?")
        ->execute([(int) $admin_info['id'], $personId]);
    $note = trim((string) ($input['comentario'] ?? ''));
    waitlistComment($pdo, $personId, (int) $admin_info['id'], 'Plaza asignada en ' . implode(', ', $labels) . ($note !== '' ? "\n" . $note : ''));
    $pdo->commit();

    $already = count(array_filter($results, static fn($r) => $r['accion'] === 'mantenido'));
    $message = 'Inscrito en ' . implode(', ', $labels);
    if ($already) $message .= ' (ya estaba inscrito en ' . $already . ')';
    return ['resultados' => $results, 'message' => $message];
});
