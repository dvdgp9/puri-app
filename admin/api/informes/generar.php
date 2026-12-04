<?php
/**
 * Listas de asistencia de las actividades elegidas en un solo Excel y una sola hoja
 * (un bloque por actividad). POST actividad_ids[] (o actividad_id), fecha_inicio, fecha_fin.
 */

require_once '../../../config/config.php';
require_once '../../auth_middleware.php';
require_once '../../../vendor/autoload.php';
require_once '../../../includes/informe_resumen.php';
require_once '../../../includes/informe_listas.php';

use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function listasError(int $code, string $message): void
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') listasError(405, 'Método no permitido');

$ids = $_POST['actividad_ids'] ?? ($_POST['actividad_id'] ?? []);
if (!is_array($ids)) $ids = explode(',', (string) $ids);
$desde = (string) ($_POST['fecha_inicio'] ?? '');
$hasta = (string) ($_POST['fecha_fin'] ?? '');

try {
    $adminId = isSuperAdmin() ? null : (int) $_SESSION['admin_id'];
    $actividades = informeListasCargar($pdo, $ids, $desde, $hasta, $adminId);
    $book = informeListasExcel($actividades, $desde, $hasta);

    $slug = fn($s) => trim(preg_replace('/[^a-z0-9]+/i', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $s) ?: ''), '_');
    $instalaciones = array_unique(array_column($actividades, 'instalacion_nombre'));
    $nombre = count($actividades) === 1 ? informeResumenNombre($actividades[0]) . '_' . $actividades[0]['instalacion_nombre'] : implode('_', $instalaciones);
    $filename = sprintf('Asistencias_%s_%s_a_%s.xlsx', mb_substr($slug($nombre), 0, 120) ?: 'actividades', $desde, $hasta);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    (new Xlsx($book))->save('php://output');
    exit;
} catch (DomainException $e) {
    listasError(422, $e->getMessage());
} catch (RuntimeException $e) {
    if ($e->getCode() === 403) listasError(403, $e->getMessage());
    error_log('Error en API informes/generar: ' . $e->getMessage());
    listasError(500, 'Error interno del servidor');
} catch (Throwable $e) {
    error_log('Error en API informes/generar: ' . $e->getMessage());
    listasError(500, 'Error interno del servidor');
}
