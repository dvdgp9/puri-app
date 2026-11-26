<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);

try {
    // Cargar configuración y autenticación
    require_once '../../../config/config.php';
    require_once '../../auth_middleware.php';
    require_once '../../../includes/program_import.php';
    require_once '../../../includes/informe_resumen.php';
    
    // Verificar autenticación de admin
    $admin_info = getAdminInfo();

    // Solo aceptar POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Método no permitido']);
        exit;
    }

    // Obtener datos JSON
    $input = json_decode(file_get_contents('php://input'), true);

    if (!$input) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Datos inválidos']);
        exit;
    }

    // Validar campos requeridos
    $nombre = trim($input['nombre'] ?? '');
    $grupo = trim($input['grupo'] ?? '') ?: null;
    $instalacion_id = intval($input['instalacion_id'] ?? 0);
    $dias_semana = $input['dias_semana'] ?? [];
    $hora_inicio = trim($input['hora_inicio'] ?? '');
    $hora_fin = trim($input['hora_fin'] ?? '');
    $fecha_inicio = trim($input['fecha_inicio'] ?? '');
    $fecha_fin = trim($input['fecha_fin'] ?? '') ?: null;
    $tipo_control = trim($input['tipo_control'] ?? 'asistencia');
    $plazas_max = activityPlazasMax($input['plazas_max'] ?? null);
    
    // Validar tipo_control
    if (!in_array($tipo_control, ['asistencia', 'aforo'])) {
        $tipo_control = 'asistencia';
    }

    // Validaciones
    if (empty($nombre)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'El nombre es obligatorio']);
        exit;
    }

    if ($instalacion_id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Debe seleccionar una instalación']);
        exit;
    }

    if (empty($dias_semana) || !is_array($dias_semana)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Debe seleccionar al menos un día de la semana']);
        exit;
    }

    if (empty($hora_inicio) || empty($hora_fin)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Las horas de inicio y fin son obligatorias']);
        exit;
    }

    if (empty($fecha_inicio)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'La fecha de inicio es obligatoria']);
        exit;
    }

    $fecha_inicio = programDate($fecha_inicio);
    $fecha_fin = programDate($fecha_fin);
    if ($fecha_fin && $fecha_fin < $fecha_inicio) throw new DomainException('La fecha de fin es anterior al inicio.');
    // Verificar que la instalación existe
    $stmt = $pdo->prepare("SELECT id, centro_id FROM instalaciones WHERE id = ?");
    $stmt->execute([$instalacion_id]);
    
    $installation = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$installation) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Instalación no encontrada']);
        exit;
    }
    
    if ($admin_info['role'] !== 'superadmin') {
        $access = $pdo->prepare('SELECT 1 FROM admin_asignaciones WHERE admin_id = ? AND centro_id = ?');
        $access->execute([$admin_info['id'], $installation['centro_id']]);
        if (!$access->fetchColumn()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'No autorizado para esta instalación']);
            exit;
        }
    }
    $pdo->beginTransaction();
    $pdo->prepare('SELECT id FROM centros WHERE id = ? FOR UPDATE')->execute([$installation['centro_id']]);
    $editionId = editionResolve($pdo, (int) $installation['centro_id'], $input['edicion_id'] ?? null);
    if ($editionId === null) $editionId = editionCreate($pdo, (int) $installation['centro_id'], ['fecha_inicio' => $fecha_inicio, 'fecha_fin' => $fecha_fin]);
    // Preparar datos para inserción
    $dias_semana_string = implode(',', $dias_semana);
    $horario = implode(' y ', $dias_semana) . ' ' . $hora_inicio . '-' . $hora_fin; // Campo legacy
    
    // Crear la actividad
    $stmt = $pdo->prepare("
        INSERT INTO actividades (nombre, grupo, plazas_max, tipo_control, horario, dias_semana, hora_inicio, hora_fin, instalacion_id, fecha_inicio, fecha_fin, edicion_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    $result = $stmt->execute([
        $nombre,
        $grupo,
        $plazas_max,
        $tipo_control,
        $horario, 
        $dias_semana_string, 
        $hora_inicio, 
        $hora_fin, 
        $instalacion_id, 
        $fecha_inicio, 
        $fecha_fin,
        $editionId
    ]);
    
    if ($result) {
        $actividad_id = $pdo->lastInsertId();
        editionRecalculate($pdo, $editionId);
        $pdo->commit();
        
        echo json_encode([
            'success' => true, 
            'message' => 'Actividad creada exitosamente',
            'actividad_id' => $actividad_id
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Error al crear la actividad']);
    }
    
} catch (DomainException $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log("Error creating actividad: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error interno del servidor']);
}
?>
