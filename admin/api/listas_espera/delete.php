<?php
/** Elimina una lista de espera con sus personas y comentarios. No toca a los inscritos. */
require_once __DIR__ . '/_bootstrap.php';

waitlistRun($pdo, 'Error eliminando lista de espera', function () use ($pdo, $admin_info) {
    $input = waitlistReadJson();
    $listId = (int) ($input['id'] ?? 0);
    waitlistRequireList($pdo, $admin_info, $listId);
    $pdo->prepare('DELETE FROM listas_espera WHERE id = ?')->execute([$listId]);
    return ['message' => 'Lista de espera eliminada'];
});
