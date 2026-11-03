<?php
/** Listas de espera de un centro y actividades a las que se pueden aplicar. */
require_once __DIR__ . '/_bootstrap.php';

waitlistRun($pdo, 'Error listando listas de espera', function () use ($pdo, $admin_info) {
    $centerId = (int) ($_GET['centro_id'] ?? 0);
    waitlistRequireCenter($pdo, $admin_info, $centerId);

    $stmt = $pdo->prepare(
        "SELECT l.id, l.nombre, l.created_at,
                COUNT(p.id) AS total,
                COALESCE(SUM(p.estado = 'espera'), 0) AS espera,
                COALESCE(SUM(p.estado = 'asignada'), 0) AS asignada,
                COALESCE(SUM(p.estado = 'no_interesa'), 0) AS no_interesa
         FROM listas_espera l
         LEFT JOIN lista_espera_personas p ON p.lista_id = l.id
         WHERE l.centro_id = ?
         GROUP BY l.id, l.nombre, l.created_at
         ORDER BY l.nombre"
    );
    $stmt->execute([$centerId]);
    $lists = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare(
        'SELECT la.lista_id, la.actividad_id FROM lista_espera_actividades la
         JOIN listas_espera l ON l.id = la.lista_id WHERE l.centro_id = ?'
    );
    $stmt->execute([$centerId]);
    $byList = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $byList[(int) $row['lista_id']][] = (int) $row['actividad_id'];

    foreach ($lists as &$list) {
        $list['id'] = (int) $list['id'];
        foreach (['total', 'espera', 'asignada', 'no_interesa'] as $count) $list[$count] = (int) $list[$count];
        $list['actividad_ids'] = $byList[$list['id']] ?? [];
    }
    unset($list);

    // Las actividades ya finalizadas siguen apareciendo si alguna lista las usa,
    // para poder moverla a las del curso nuevo.
    $activities = waitlistCenterActivities($pdo, $centerId);
    $known = array_map('intval', array_column($activities, 'id'));
    $used = array_values(array_diff(array_unique(array_merge([], ...array_values($byList))), $known));
    if ($used) {
        $placeholders = implode(',', array_fill(0, count($used), '?'));
        $stmt = $pdo->prepare(
            "SELECT a.id, a.nombre, a.grupo, a.dias_semana, a.hora_inicio, a.hora_fin, a.fecha_inicio, a.fecha_fin,
                    i.id AS instalacion_id, i.nombre AS instalacion,
                    (SELECT COUNT(*) FROM inscritos ins WHERE ins.actividad_id = a.id AND ins.activo = 1) AS inscritos, 1 AS finalizada
             FROM actividades a JOIN instalaciones i ON i.id = a.instalacion_id
             WHERE a.id IN ($placeholders) ORDER BY i.nombre, a.nombre"
        );
        $stmt->execute($used);
        $activities = array_merge($activities, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }
    foreach ($activities as &$activity) {
        $activity['id'] = (int) $activity['id'];
        $activity['inscritos'] = (int) $activity['inscritos'];
        $activity['finalizada'] = !empty($activity['finalizada']);
        $activity['etiqueta'] = waitlistActivityLabel($activity);
    }
    unset($activity);

    return ['listas' => $lists, 'actividades' => $activities];
});
