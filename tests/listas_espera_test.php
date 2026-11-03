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
    . "ayer\t\tSin nombre\t\t\t\t\t\n";
$parsed = waitlistParsePaste($paste);
check(count($parsed['personas']) === 2, 'Deben leerse dos personas con nombre.');
[$lucia, $marco] = $parsed['personas'];
check($lucia['marca_temporal'] === '2026-11-03 09:05:01', 'La marca temporal debe convertirse a DATETIME.');
check($lucia['apellidos'] === 'García López', 'Los espacios repetidos deben colapsarse.');
check($lucia['fecha_nacimiento'] === '2018-05-12', 'La fecha de nacimiento debe leerse en formato español.');
check($lucia['tutor'] === 'Ana López', '"Nombre padre/madre/tutor" es el tutor, no el nombre.');
check($lucia['telefono'] === '600 111 222' && $lucia['email'] === 'ana@example.com', 'Teléfono y correo deben reconocerse.');
check($lucia['piscina'] === 'Piscina Norte', 'La piscina debe reconocerse.');
check($marco['fecha_nacimiento'] === null, 'Una fecha imposible se deja vacía.');
check($marco['tutor'] === 'Pedro Ruiz', 'Las celdas entre comillas pueden contener saltos de línea.');
check(count($parsed['avisos']) === 2, 'Deben avisarse la fecha imposible y la fila sin nombre.');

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

// Asignar plaza usa el mismo alta que el resto de la app.
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE inscritos (id INTEGER PRIMARY KEY AUTOINCREMENT, actividad_id INT, nombre TEXT, apellidos TEXT, activo INT, alta_at TEXT, baja_at TEXT)');
$pdo->exec('CREATE TABLE inscrito_vigencias (id INTEGER PRIMARY KEY AUTOINCREMENT, inscrito_id INT, inicio TEXT, fin TEXT)');
$first = rosterEnsureActive($pdo, 7, $lucia['nombre'], $lucia['apellidos'], '2026-11-03');
$again = rosterEnsureActive($pdo, 7, 'lucía', 'garcía lópez', '2026-11-04');
check($first['accion'] === 'nuevo' && $again['accion'] === 'mantenido' && $again['id'] === $first['id'], 'No debe inscribirse dos veces en la misma actividad.');

fwrite(STDOUT, "[OK] Listas de espera: pegado desde Sheets, avisos y alta en actividad.\n");
