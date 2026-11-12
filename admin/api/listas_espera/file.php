<?php
/**
 * Lee un Excel o CSV y devuelve sus filas para rellenar la tabla de «Cargar personas».
 * No guarda nada: se revisa y se confirma después con import.php.
 */
require_once __DIR__ . '/_bootstrap.php';

waitlistRun($pdo, 'Error leyendo archivo de lista de espera', function () use ($pdo, $admin_info) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') waitlistFail(405, 'Método no permitido.');
    waitlistRequireList($pdo, $admin_info, (int) ($_POST['lista_id'] ?? 0));
    $file = $_FILES['archivo'] ?? null;
    if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) waitlistFail(400, 'Selecciona un archivo válido.');
    if ($file['size'] > 5 * 1024 * 1024) waitlistFail(400, 'El archivo supera 5 MB.');
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $sheet = isset($_POST['hoja']) && $_POST['hoja'] !== '' ? (string) $_POST['hoja'] : null;
    try {
        return waitlistSpreadsheet($file['tmp_name'], $extension, $sheet);
    } catch (DomainException $e) {
        throw $e;
    } catch (Throwable $e) {
        error_log('Error leyendo archivo de lista de espera: ' . $e->getMessage());
        throw new DomainException('No se pudo leer el archivo. Comprueba que es un Excel (.xlsx) o CSV válido.');
    }
});
