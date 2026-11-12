<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/listas_espera.php';

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

// Copiado de Google Sheets: tabuladores, cabeceras del formulario y una celda con salto de línea.
$paste = "Marca temporal\tNombre\tApellidos\tFecha de nacimiento\tNombre padre/madre/tutor\tTeléfono de contacto\tCorreo electrónico\tPiscina en la que está interesado\n"
    . "03/11/2026 9:05:01\tLucía\tGarcía  López\t12/05/2018\tAna López\t600 111 222\tana@example.com\tPiscina Norte\n"
    . "\n"
    . "2/11/2026 18:30:00\tMarco\tRuiz\t31/02/2019\t\"Pedro\nRuiz\"\t\t\tPiscina Sur\n"
    . "ayer\t\t\t\tSolo el tutor\t\t\t\n"
    . "\t\t\t\t\t611 222 333\t\tPiscina Norte\n";
$parsed = waitlistParsePaste($paste);
check(count($parsed['personas']) === 3, 'Deben leerse las filas con nombre, apellidos, teléfono o email.');
[$lucia, $marco, $soloTelefono] = $parsed['personas'];
check($soloTelefono['nombre'] === '' && $soloTelefono['telefono'] === '611 222 333', 'Ningún dato es obligatorio: basta con el teléfono.');
check($lucia['marca_temporal'] === '2026-11-03 09:05:01', 'La marca temporal debe convertirse a DATETIME.');
check($lucia['apellidos'] === 'García López', 'Los espacios repetidos deben colapsarse.');
check($lucia['fecha_nacimiento'] === '2018-05-12', 'La fecha de nacimiento debe leerse en formato español.');
check($lucia['tutor'] === 'Ana López', '"Nombre padre/madre/tutor" es el tutor, no el nombre.');
check($lucia['telefono'] === '600 111 222' && $lucia['email'] === 'ana@example.com', 'Teléfono y correo deben reconocerse.');
check($lucia['piscina'] === 'Piscina Norte', 'La instalación debe reconocerse aunque la columna diga piscina.');
check($marco['fecha_nacimiento'] === null, 'Una fecha imposible se deja vacía.');
check($marco['tutor'] === 'Pedro Ruiz', 'Las celdas entre comillas pueden contener saltos de línea.');
check(count($parsed['avisos']) === 3, 'Deben avisarse la fecha imposible, la fila sin datos de la persona y la que no tiene fecha de inscripción.');

check(waitlistHeaderField('Fecha y hora de inscripción') === 'marca_temporal', 'La nueva cabecera de fecha de inscripción debe reconocerse.');
check(waitlistHeaderField('Instalación') === 'piscina', 'La cabecera Instalación debe reconocerse.');
check(waitlistHeaderField('Teléfono del padre/madre') === 'telefono', 'El teléfono del tutor es teléfono.');
check(waitlistHeaderField('Email del tutor') === 'email', 'El email del tutor es email.');
check(waitlistParseDate('2026-11-03', true) === '2026-11-03 00:00:00', 'Se aceptan fechas ISO.');

try {
    waitlistParsePaste("Lucía\tGarcía\n");
    throw new RuntimeException('Sin cabecera debe pedirse la fila de cabecera.');
} catch (DomainException $expected) {
    // Correcto.
}

check(waitlistPersonKey($lucia) === waitlistPersonKey(['nombre' => 'LUCÍA', 'apellidos' => 'garcía lópez', 'marca_temporal' => '2026-11-03 09:05:01']),
    'La misma solicitud pegada dos veces debe reconocerse.');
check(waitlistPersonKey($lucia) !== waitlistPersonKey(['nombre' => 'Lucía', 'apellidos' => 'García López', 'marca_temporal' => '2026-11-04 10:00:00']),
    'Otra solicitud de la misma persona es otra entrada.');

check(waitlistPersonKey($soloTelefono) !== waitlistPersonKey(['nombre' => '', 'apellidos' => '', 'marca_temporal' => null, 'telefono' => '699 000 000', 'email' => null]),
    'Dos personas sin nombre no deben confundirse si tienen distinto contacto.');

// Añadir o editar a mano desde el formulario.
$manual = waitlistPersonFromForm(['marca_temporal' => '2026-11-12T10:30', 'email' => 'ana@example.com', 'fecha_nacimiento' => '2018-05-14']);
check($manual['marca_temporal'] === '2026-11-12 10:30:00' && $manual['fecha_nacimiento'] === '2018-05-14', 'Las fechas del formulario deben guardarse en formato de base de datos.');
check($manual['nombre'] === '' && $manual['apellidos'] === '' && $manual['piscina'] === null, 'Los campos vacíos no son obligatorios.');
foreach ([
    'sin ningún dato de la persona' => ['tutor' => 'Solo el tutor'],
    'email incorrecto' => ['nombre' => 'Ana', 'email' => 'ana@'],
    'fecha imposible' => ['nombre' => 'Ana', 'fecha_nacimiento' => '2018-02-31'],
] as $case => $input) {
    try {
        waitlistPersonFromForm($input);
        throw new RuntimeException("Debe rechazarse un alta $case.");
    } catch (DomainException $expected) {
        // Correcto.
    }
}

// Excel con fechas de verdad (no texto), una fila de título encima de la cabecera y una hoja de instrucciones.
require_once __DIR__ . '/../vendor/autoload.php';
$book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
$sheet = $book->getActiveSheet();
$sheet->setTitle('Respuestas');
$sheet->fromArray([['Listado de espera'], ['Marca temporal', 'Nombre', 'Apellidos', 'Fecha de nacimiento', 'Piscina', 'Teléfono']], null, 'A1');
$sheet->setCellValue('A3', \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(new DateTime('2026-11-03 09:05:01')));
$sheet->getStyle('A3')->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm:ss');
$sheet->fromArray(['Lucía', 'García López'], null, 'B3');
$sheet->setCellValue('D3', \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(new DateTime('2018-05-12')));
$sheet->getStyle('D3')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
$sheet->fromArray(['Piscina Norte', '600111222'], null, 'E3');
$book->createSheet()->setTitle('Cómo usarlo')->setCellValue('A1', 'Copia la hoja Respuestas');
$xlsx = tempnam(sys_get_temp_dir(), 'espera') . '.xlsx';
(new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($xlsx);
$read = waitlistSpreadsheet($xlsx, 'xlsx');
unlink($xlsx);
check(!$read['necesita_hoja'] && $read['hoja'] === 'Respuestas' && count($read['rows']) === 1, 'Se lee la única hoja con listado, aunque la cabecera no esté en la primera fila.');
check($read['rows'][0]['marca_temporal'] === '03/11/2026 09:05:01' && $read['rows'][0]['fecha_nacimiento'] === '12/05/2018', 'Las fechas de Excel se muestran como dd/mm/aaaa.');
$fromFile = waitlistParseRecords([3 => $read['rows'][0]]);
check($fromFile['personas'][0]['marca_temporal'] === '2026-11-03 09:05:01' && $fromFile['personas'][0]['piscina'] === 'Piscina Norte', 'Lo leído del Excel se guarda igual que lo pegado.');

$csv = tempnam(sys_get_temp_dir(), 'espera') . '.csv';
file_put_contents($csv, "Nombre;Apellidos;Teléfono\nMarco;Ruiz;611222333\n;;\n");
$read = waitlistSpreadsheet($csv, 'csv');
unlink($csv);
check(count($read['rows']) === 1 && $read['rows'][0]['telefono'] === '611222333', 'Se leen CSV separados por punto y coma.');

$table = waitlistParseRecords([1 => ['nombre' => 'Ana'], 2 => [], 3 => ['tutor' => 'Solo tutor']]);
check(count($table['personas']) === 1 && count($table['avisos']) === 2, 'Tabla editable: las filas vacías no cuentan y la que solo tiene tutor avisa.');

// Asignar plaza usa el mismo alta que el resto de la app.
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE inscritos (id INTEGER PRIMARY KEY AUTOINCREMENT, actividad_id INT, nombre TEXT, apellidos TEXT, activo INT, alta_at TEXT, baja_at TEXT)');
$pdo->exec('CREATE TABLE inscrito_vigencias (id INTEGER PRIMARY KEY AUTOINCREMENT, inscrito_id INT, inicio TEXT, fin TEXT)');
// Solo los centros activados por un superadmin tienen listas de espera.
$pdo->exec('CREATE TABLE centros (id INTEGER PRIMARY KEY, nombre TEXT, listas_espera_activas INT NOT NULL DEFAULT 0)');
$pdo->exec("INSERT INTO centros (id, nombre, listas_espera_activas) VALUES (1, 'Mallorca', 1), (2, 'Otro', 0)");
check(waitlistCenterEnabled($pdo, 1) && !waitlistCenterEnabled($pdo, 2) && !waitlistCenterEnabled($pdo, 99), 'Las listas de espera solo existen en los centros activados.');

$first = rosterEnsureActive($pdo, 7, $lucia['nombre'], $lucia['apellidos'], '2026-11-03');
$again = rosterEnsureActive($pdo, 7, 'lucía', 'garcía lópez', '2026-11-04');
check($first['accion'] === 'nuevo' && $again['accion'] === 'mantenido' && $again['id'] === $first['id'], 'No debe inscribirse dos veces en la misma actividad.');

fwrite(STDOUT, "[OK] Listas de espera: pegado desde Sheets, avisos y alta en actividad.\n");
