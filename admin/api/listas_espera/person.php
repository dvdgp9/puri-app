<?php
/**
 * Seguimiento de una persona: cambiar estado, datos de contacto y añadir
 * comentarios ("he llamado y no contesta"). Con accion=eliminar la quita de la lista.
 */
require_once __DIR__ . '/_bootstrap.php';

waitlistRun($pdo, 'Error actualizando persona de lista de espera', function () use ($pdo, $admin_info) {
    $input = waitlistReadJson();
    $person = waitlistRequirePerson($pdo, $admin_info, (int) ($input['persona_id'] ?? 0));
    $personId = (int) $person['id'];
    $adminId = (int) $admin_info['id'];

    if (($input['accion'] ?? '') === 'eliminar') {
        $pdo->prepare('DELETE FROM lista_espera_personas WHERE id = ?')->execute([$personId]);
        return ['message' => 'Persona quitada de la lista'];
    }

    $changes = [];
    $params = [];
    $notes = [];
    if (array_key_exists('estado', $input) && $input['estado'] !== $person['estado']) {
        if (!isset(WAITLIST_STATES[$input['estado']])) waitlistFail(400, 'Estado no válido.');
        $changes[] = 'estado = ?';
        $params[] = $input['estado'];
        $notes[] = 'Estado: ' . WAITLIST_STATES[$input['estado']];
    }
    foreach (['telefono' => 50, 'email' => 150] as $field => $max) {
        if (!array_key_exists($field, $input)) continue;
        $value = trim((string) $input[$field]);
        if (mb_strlen($value, 'UTF-8') > $max) waitlistFail(400, 'El campo ' . $field . ' es demasiado largo.');
        if ($field === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) waitlistFail(400, 'El email no es válido.');
        $changes[] = "$field = ?";
        $params[] = $value === '' ? null : $value;
    }
    $comment = trim((string) ($input['comentario'] ?? ''));
    if (!$changes && $comment === '') waitlistFail(400, 'No hay cambios que guardar.');

    $pdo->beginTransaction();
    if ($changes) {
        $changes[] = 'updated_by_admin_id = ?';
        $params[] = $adminId;
        $params[] = $personId;
        $pdo->prepare('UPDATE lista_espera_personas SET ' . implode(', ', $changes) . ' WHERE id = ?')->execute($params);
    }
    // El cambio de estado y la nota quedan juntos en el historial compartido.
    if ($notes || $comment !== '') {
        waitlistComment($pdo, $personId, $adminId, implode("\n", array_filter([implode('. ', $notes), $comment])));
    }
    $pdo->commit();

    return ['message' => 'Cambios guardados'];
});
