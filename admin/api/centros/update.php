<?php
/**
 * Actualizar centro (nombre, dirección)
 */
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);

try {
    require_once '../../../config/config.php';
    require_once '../../auth_middleware.php';

    $admin = getAdminInfo();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $id = intval($input['id'] ?? 0);
    $nombre = trim($input['nombre'] ?? '');
    $direccion = trim($input['direccion'] ?? '');
    $password = trim($input['password'] ?? '');

    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ID inválido']);
        exit;
    }
    if ($nombre === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'El nombre del centro es obligatorio']);
        exit;
    }

    // Verificar existencia del centro
    $stmt = $pdo->prepare('SELECT id FROM centros WHERE id = ?');
    $stmt->execute([$id]);
    if (!$stmt->fetchColumn()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Centro no encontrado']);
        exit;
    }

    // Autorización: si no es superadmin, validar asignación
    if ($admin['role'] !== 'superadmin') {
        $stmt = $pdo->prepare('SELECT 1 FROM admin_asignaciones WHERE admin_id = ? AND centro_id = ?');
        $stmt->execute([$admin['id'], $id]);
        if (!$stmt->fetchColumn()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }
    }

    // Evitar duplicados por nombre (si cambia)
    $stmt = $pdo->prepare('SELECT id FROM centros WHERE nombre = ? AND id <> ?');
    $stmt->execute([$nombre, $id]);
    if ($stmt->fetch()) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Ya existe un centro con ese nombre']);
        exit;
    }

    // Activar las listas de espera es cosa de superadmins. Se comprueba antes de guardar nada.
    $changesWaitlists = array_key_exists('listas_espera_activas', $input);
    if ($changesWaitlists && $admin['role'] !== 'superadmin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Solo un superadmin puede activar o desactivar las listas de espera']);
        exit;
    }

    $stmt = $pdo->prepare('UPDATE centros SET nombre = ?, direccion = ? WHERE id = ?');
    $stmt->execute([$nombre, $direccion, $id]);

    if ($changesWaitlists) {
        $stmt = $pdo->prepare('UPDATE centros SET listas_espera_activas = ? WHERE id = ?');
        $stmt->execute([empty($input['listas_espera_activas']) ? 0 : 1, $id]);
    }

    // Actualizar contraseña si se proporciona
    if ($password !== '') {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('UPDATE centros SET password = ? WHERE id = ?');
        $stmt->execute([$hashed_password, $id]);
    }

    echo json_encode(['success' => true, 'message' => 'Centro actualizado']);
} catch (Exception $e) {
    error_log('Error en centros/update.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error interno del servidor']);
}
