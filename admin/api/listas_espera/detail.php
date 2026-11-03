<?php
/** Personas de una lista por orden de llegada, con su historial y plazas. */
require_once __DIR__ . '/_bootstrap.php';

waitlistRun($pdo, 'Error cargando lista de espera', function () use ($pdo, $admin_info) {
    $list = waitlistRequireList($pdo, $admin_info, (int) ($_GET['lista_id'] ?? 0));
    $listId = (int) $list['id'];

    $stmt = $pdo->prepare(
        'SELECT p.id, p.marca_temporal, p.nombre, p.apellidos, p.fecha_nacimiento, p.tutor, p.piscina,
                p.telefono, p.email, p.estado, p.updated_at
         FROM lista_espera_personas p
         WHERE p.lista_id = ?
         ORDER BY p.marca_temporal IS NULL, p.marca_temporal, p.id'
    );
    $stmt->execute([$listId]);
    $people = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare(
        'SELECT c.id, c.persona_id, c.texto, c.created_at, a.username AS autor
         FROM lista_espera_comentarios c
         JOIN lista_espera_personas p ON p.id = c.persona_id
         LEFT JOIN admins a ON a.id = c.admin_id
         WHERE p.lista_id = ?
         ORDER BY c.created_at DESC, c.id DESC'
    );
    $stmt->execute([$listId]);
    $comments = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $comments[(int) $row['persona_id']][] = $row;

    $stmt = $pdo->prepare(
        'SELECT pl.persona_id, a.id, a.nombre, a.grupo, i.nombre AS instalacion
         FROM lista_espera_plazas pl
         JOIN lista_espera_personas p ON p.id = pl.persona_id
         JOIN actividades a ON a.id = pl.actividad_id
         JOIN instalaciones i ON i.id = a.instalacion_id
         WHERE p.lista_id = ?
         ORDER BY pl.created_at'
    );
    $stmt->execute([$listId]);
    $places = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $places[(int) $row['persona_id']][] = ['id' => (int) $row['id'], 'etiqueta' => waitlistActivityLabel($row)];
    }

    foreach ($people as $index => &$person) {
        $person['id'] = (int) $person['id'];
        $person['orden'] = $index + 1;
        $person['comentarios'] = $comments[$person['id']] ?? [];
        $person['plazas'] = $places[$person['id']] ?? [];
    }
    unset($person);

    $stmt = $pdo->prepare('SELECT actividad_id FROM lista_espera_actividades WHERE lista_id = ?');
    $stmt->execute([$listId]);
    $list['id'] = $listId;
    $list['actividad_ids'] = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    return ['lista' => $list, 'personas' => $people, 'estados' => WAITLIST_STATES];
});
