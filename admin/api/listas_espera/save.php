<?php
/**
 * Crea una lista de espera o cambia su nombre y actividades.
 * Cambiar las actividades es lo que permite "mover" la lista a otro curso.
 */
require_once __DIR__ . '/_bootstrap.php';

waitlistRun($pdo, 'Error guardando lista de espera', function () use ($pdo, $admin_info) {
    $input = waitlistReadJson();
    $listId = (int) ($input['id'] ?? 0);
    $name = trim((string) ($input['nombre'] ?? ''));
    if ($name === '') waitlistFail(400, 'El nombre de la lista es obligatorio.');
    if (mb_strlen($name, 'UTF-8') > 150) waitlistFail(400, 'El nombre no puede superar 150 caracteres.');

    $isNew = $listId <= 0;
    if (!$isNew) {
        $centerId = (int) waitlistRequireList($pdo, $admin_info, $listId)['centro_id'];
    } else {
        $centerId = (int) ($input['centro_id'] ?? 0);
        waitlistRequireCenter($pdo, $admin_info, $centerId);
    }
    $activityIds = waitlistValidateActivities($pdo, $centerId, (array) ($input['actividad_ids'] ?? []));

    $pdo->beginTransaction();
    if (!$isNew) {
        $pdo->prepare('UPDATE listas_espera SET nombre = ? WHERE id = ?')->execute([$name, $listId]);
        $pdo->prepare('DELETE FROM lista_espera_actividades WHERE lista_id = ?')->execute([$listId]);
    } else {
        $pdo->prepare('INSERT INTO listas_espera (centro_id, nombre, created_by_admin_id) VALUES (?, ?, ?)')
            ->execute([$centerId, $name, (int) $admin_info['id']]);
        $listId = (int) $pdo->lastInsertId();
    }
    $link = $pdo->prepare('INSERT INTO lista_espera_actividades (lista_id, actividad_id) VALUES (?, ?)');
    foreach ($activityIds as $activityId) $link->execute([$listId, $activityId]);
    $pdo->commit();

    return ['id' => $listId, 'message' => $isNew ? 'Lista de espera creada' : 'Lista de espera actualizada'];
});
