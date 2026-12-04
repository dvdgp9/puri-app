<?php
/**
 * Resumen de asistencia de varias actividades.
 * POST actividad_ids[] (o actividad_ids "1,2,3"), fecha_inicio, fecha_fin, formato = json | xlsx
 */

require_once '../../../config/config.php';
require_once '../../auth_middleware.php';
require_once '../../../vendor/autoload.php';
require_once '../../../includes/informe_resumen.php';

use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$formato = ($_POST['formato'] ?? 'json') === 'xlsx' ? 'xlsx' : 'json';

function resumenError(string $formato, int $code, string $message): void
{
    http_response_code($code);
    if ($formato === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo $message;
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') resumenError($formato, 405, 'Método no permitido');

$ids = $_POST['actividad_ids'] ?? [];
if (!is_array($ids)) $ids = explode(',', (string) $ids);

try {
    $adminId = isSuperAdmin() ? null : (int) $_SESSION['admin_id'];
    $actividades = informeResumenCargar($pdo, $ids, (string) ($_POST['fecha_inicio'] ?? ''), (string) ($_POST['fecha_fin'] ?? ''), $adminId);
    $desde = (string) $_POST['fecha_inicio'];
    $hasta = (string) $_POST['fecha_fin'];

    if ($formato === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true] + informeResumenVistaPrevia($actividades), JSON_UNESCAPED_UNICODE);
        exit;
    }

    $book = informeResumenExcel($actividades, $desde, $hasta);
    $slug = fn($s) => trim(preg_replace('/[^a-z0-9]+/i', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $s) ?: ''), '_');
    $instalaciones = array_unique(array_column($actividades, 'instalacion_nombre'));
    $filename = sprintf('Resumen_asistencia_%s_%s_a_%s.xlsx', mb_substr($slug(implode('_', $instalaciones)), 0, 120) ?: 'actividades', $desde, $hasta);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    (new Xlsx($book))->save('php://output');
    exit;
} catch (DomainException $e) {
    resumenError($formato, 422, $e->getMessage());
} catch (RuntimeException $e) {
    if ($e->getCode() === 403) resumenError($formato, 403, $e->getMessage());
    error_log('Error en API informes/resumen: ' . $e->getMessage());
    resumenError($formato, 500, 'Error interno del servidor');
} catch (Throwable $e) {
    error_log('Error en API informes/resumen: ' . $e->getMessage());
    resumenError($formato, 500, 'Error interno del servidor');
}
