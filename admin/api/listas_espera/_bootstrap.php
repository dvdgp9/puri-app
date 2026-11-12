<?php

header('Content-Type: application/json; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../auth_middleware.php';
require_once __DIR__ . '/../../../includes/listas_espera.php';

$admin_info = getAdminInfo();

class WaitlistApiException extends RuntimeException
{
    public $httpStatus;

    public function __construct(int $httpStatus, string $message)
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
    }
}

function waitlistFail(int $status, string $message): void
{
    throw new WaitlistApiException($status, $message);
}

function waitlistRespond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode(['success' => $status < 400] + $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function waitlistReadJson(): array
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') waitlistFail(405, 'Método no permitido.');
    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input)) waitlistFail(400, 'Datos inválidos.');
    return $input;
}

function waitlistRequireCenter(PDO $pdo, array $admin, int $centerId): void
{
    if ($centerId <= 0) waitlistFail(400, 'Centro inválido.');
    if (!waitlistCanAccessCenter($pdo, $admin, $centerId)) waitlistFail(403, 'No autorizado para este centro.');
    if (!waitlistCenterEnabled($pdo, $centerId)) waitlistFail(403, 'Las listas de espera no están activadas en este centro.');
}

function waitlistRequireList(PDO $pdo, array $admin, int $listId): array
{
    $stmt = $pdo->prepare('SELECT id, centro_id, nombre, created_at FROM listas_espera WHERE id = ?');
    $stmt->execute([$listId]);
    $list = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$list) waitlistFail(404, 'Lista de espera no encontrada.');
    waitlistRequireCenter($pdo, $admin, (int) $list['centro_id']);
    return $list;
}

function waitlistRequirePerson(PDO $pdo, array $admin, int $personId): array
{
    $stmt = $pdo->prepare('SELECT * FROM lista_espera_personas WHERE id = ?');
    $stmt->execute([$personId]);
    $person = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$person) waitlistFail(404, 'Persona no encontrada en la lista de espera.');
    $person['lista'] = waitlistRequireList($pdo, $admin, (int) $person['lista_id']);
    return $person;
}

/** Ejecuta el endpoint y traduce los errores a JSON. */
function waitlistRun(PDO $pdo, string $context, callable $handler): void
{
    try {
        waitlistRespond($handler());
    } catch (WaitlistApiException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        waitlistRespond(['message' => $e->getMessage()], $e->httpStatus);
    } catch (DomainException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        waitlistRespond(['message' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($context . ': ' . $e->getMessage());
        waitlistRespond(['message' => 'Error interno del servidor.'], 500);
    }
}
