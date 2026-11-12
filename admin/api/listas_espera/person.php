<?php
/**
 * Personas de una lista: añadir a mano (accion=crear), editar sus datos,
 * cambiar el estado y añadir comentarios ("he llamado y no contesta").
 * Con accion=eliminar la quita de la lista.
 */
require_once __DIR__ . '/_bootstrap.php';

const WAITLIST_SAVED_FIELDS = ['marca_temporal', 'nombre', 'apellidos', 'fecha_nacimiento', 'tutor', 'piscina', 'telefono', 'email'];

waitlistRun($pdo, 'Error actualizando persona de lista de espera', function () use ($pdo, $admin_info) {
    $input = waitlistReadJson();
    $adminId = (int) $admin_info['id'];

    if (($input['accion'] ?? '') === 'crear') {
        $list = waitlistRequireList($pdo, $admin_info, (int) ($input['lista_id'] ?? 0));
        $data = waitlistPersonFromForm((array) ($input['datos'] ?? []));
        $estado = $input['estado'] ?? 'espera';
        if (!isset(WAITLIST_STATES[$estado])) waitlistFail(400, 'Estado no válido.');
        // Una plaza asignada se registra al inscribir, no al dar de alta.
        if ($estado === 'asignada') $estado = 'espera';

        $pdo->beginTransaction();
        $pdo->prepare(
            'INSERT INTO lista_espera_personas (lista_id, ' . implode(', ', WAITLIST_SAVED_FIELDS) . ', estado, updated_by_admin_id)
             VALUES (?, ' . implode(', ', array_fill(0, count(WAITLIST_SAVED_FIELDS), '?')) . ', ?, ?)'
        )->execute(array_merge([$list['id']], array_map(static fn($f) => $data[$f], WAITLIST_SAVED_FIELDS), [$estado, $adminId]));
        $personId = (int) $pdo->lastInsertId();
        $comment = trim((string) ($input['comentario'] ?? ''));
        waitlistComment($pdo, $personId, $adminId, 'Añadida a mano a la lista' . ($comment !== '' ? "\n" . $comment : ''));
        $pdo->commit();

        return ['id' => $personId, 'message' => 'Persona añadida a la lista'];
    }

    $person = waitlistRequirePerson($pdo, $admin_info, (int) ($input['persona_id'] ?? 0));
    $personId = (int) $person['id'];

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
    if (isset($input['datos']) && is_array($input['datos'])) {
        $data = waitlistPersonFromForm($input['datos']);
        $edited = [];
        foreach (WAITLIST_SAVED_FIELDS as $field) {
            if ((string) $data[$field] === (string) ($person[$field] ?? '')) continue;
            $changes[] = "$field = ?";
            $params[] = $data[$field];
            $edited[] = mb_strtolower(WAITLIST_FIELDS[$field], 'UTF-8');
        }
        if ($edited) $notes[] = 'Datos editados: ' . implode(', ', $edited);
    }
    $comment = trim((string) ($input['comentario'] ?? ''));
    if (!$changes && $comment === '') return ['message' => 'No había cambios que guardar'];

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
