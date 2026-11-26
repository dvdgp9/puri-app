<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);

try {
    require_once '../../../config/config.php';
    require_once '../../auth_middleware.php';
    require_once '../../../includes/program_import.php';
    require_once '../../../includes/informe_resumen.php';

    $admin_info = getAdminInfo();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Datos inválidos']);
        exit;
    }

    $id = intval($input['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID inválido']);
        exit;
    }

    // Cargar actividad y su instalación/centro
    $stmt = $pdo->prepare("SELECT a.id, a.instalacion_id, a.edicion_id, a.fecha_inicio, a.fecha_fin, i.centro_id FROM actividades a INNER JOIN instalaciones i ON i.id = a.instalacion_id WHERE a.id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Actividad no encontrada']);
        exit;
    }

    if ($admin_info['role'] !== 'superadmin') {
        $stmt = $pdo->prepare("SELECT 1 FROM admin_asignaciones WHERE admin_id = ? AND centro_id = ?");
        $stmt->execute([$admin_info['id'], $row['centro_id']]);
        if (!$stmt->fetchColumn()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'No autorizado']);
            exit;
        }
    }

    // Campos a actualizar (opcionales)
    $nombre = isset($input['nombre']) ? trim($input['nombre']) : null;
    $grupo = array_key_exists('grupo', $input) ? (trim((string)$input['grupo']) ?: null) : null;
    $dias_semana = $input['dias_semana'] ?? null; // puede ser array o string
    $hora_inicio = array_key_exists('hora_inicio', $input) ? trim((string)$input['hora_inicio']) : null;
    $hora_fin = array_key_exists('hora_fin', $input) ? trim((string)$input['hora_fin']) : null;
    $fecha_inicio = array_key_exists('fecha_inicio', $input) ? trim((string)$input['fecha_inicio']) : null;
    $fecha_fin = array_key_exists('fecha_fin', $input) ? (trim((string)$input['fecha_fin']) ?: null) : null;
    $tipo_control = array_key_exists('tipo_control', $input) ? trim((string)$input['tipo_control']) : null;
    // Solo se cambia si el formulario lo envía (vacío = sin indicar)
    $plazas_max = array_key_exists('plazas_max', $input) ? activityPlazasMax($input['plazas_max']) : null;
    
    // Validar tipo_control si se proporciona
    if ($tipo_control !== null && !in_array($tipo_control, ['asistencia', 'aforo'])) {
        $tipo_control = null; // Ignorar valor inválido
    }

    if ($nombre !== null && $nombre === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'El nombre no puede estar vacío']);
        exit;
    }

    if (array_key_exists('fecha_inicio', $input)) {
        $fecha_inicio = programDate($fecha_inicio);
        if (!$fecha_inicio) throw new DomainException('La fecha de inicio es obligatoria.');
    }
    if (array_key_exists('fecha_fin', $input)) $fecha_fin = programDate($fecha_fin);
    $effectiveStart = $fecha_inicio ?? $row['fecha_inicio'];
    $effectiveEnd = array_key_exists('fecha_fin', $input) ? $fecha_fin : $row['fecha_fin'];
    if ($effectiveEnd && $effectiveEnd < $effectiveStart) throw new DomainException('La fecha de fin es anterior al inicio.');
    // Normalizar dias_semana
    if ($dias_semana !== null) {
        if (is_array($dias_semana)) {
            $dias_semana_string = implode(',', $dias_semana);
        } else {
            $dias_semana_string = trim((string)$dias_semana);
        }
    }

    // Construir SET dinámico
    $fields = [];
    $params = [];
    if ($nombre !== null) { $fields[] = 'nombre = ?'; $params[] = $nombre; }
    if ($grupo !== null || array_key_exists('grupo', $input)) { $fields[] = 'grupo = ?'; $params[] = $grupo; }
    if (isset($dias_semana_string)) { $fields[] = 'dias_semana = ?'; $params[] = $dias_semana_string; }
    if ($hora_inicio !== null) { $fields[] = 'hora_inicio = ?'; $params[] = $hora_inicio; }
    if ($hora_fin !== null) { $fields[] = 'hora_fin = ?'; $params[] = $hora_fin; }
    if ($fecha_inicio !== null) { $fields[] = 'fecha_inicio = ?'; $params[] = $fecha_inicio; }
    if ($fecha_fin !== null || array_key_exists('fecha_fin', $input)) { $fields[] = 'fecha_fin = ?'; $params[] = $fecha_fin; }
    if ($tipo_control !== null) { $fields[] = 'tipo_control = ?'; $params[] = $tipo_control; }
    if (array_key_exists('plazas_max', $input)) { $fields[] = 'plazas_max = ?'; $params[] = $plazas_max; }

    if (empty($fields)) {
        echo json_encode(['success' => true, 'message' => 'Sin cambios']);
        exit;
    }

    // Campo legacy horario si hay datos suficientes
    if ($nombre !== null || isset($dias_semana_string) || $hora_inicio !== null || $hora_fin !== null) {
        // reconstruir horario si tenemos dias y horas
        if (isset($dias_semana_string) && $hora_inicio !== null && $hora_fin !== null) {
            $dias_arr = array_filter(array_map('trim', explode(',', $dias_semana_string)));
            $horario = (empty($dias_arr) ? '' : implode(' y ', $dias_arr)) . ' ' . $hora_inicio . '-' . $hora_fin;
            $fields[] = 'horario = ?';
            $params[] = trim($horario);
        }
    }

    $pdo->beginTransaction();
    $pdo->prepare('SELECT id FROM centros WHERE id = ? FOR UPDATE')->execute([$row['centro_id']]);
    $currentStmt = $pdo->prepare('SELECT fecha_inicio, fecha_fin FROM actividades WHERE id = ? FOR UPDATE');
    $currentStmt->execute([$id]);
    $current = $currentStmt->fetch(PDO::FETCH_ASSOC);
    if (!$current) throw new DomainException('Actividad no encontrada.');
    $effectiveStart = $fecha_inicio ?? $current['fecha_inicio'];
    $effectiveEnd = array_key_exists('fecha_fin', $input) ? $fecha_fin : $current['fecha_fin'];
    if ($effectiveEnd && $effectiveEnd < $effectiveStart) throw new DomainException('La fecha de fin es anterior al inicio.');
    $params[] = $id;
    $sql = 'UPDATE actividades SET ' . implode(', ', $fields) . ' WHERE id = ?';
    $stmt = $pdo->prepare($sql);
    $ok = $stmt->execute($params);

    if ($ok) {
        if ($fecha_inicio !== null) rosterAdvanceActivityStart($pdo, $id, $current['fecha_inicio'], $fecha_inicio);
        if ($row['edicion_id']) editionRecalculate($pdo, (int) $row['edicion_id']);
        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Actividad actualizada']);
    } else {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Error al actualizar la actividad']);
    }
} catch (DomainException $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Error in actividades/update.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error interno del servidor']);
}
