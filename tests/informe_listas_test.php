<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/informe_resumen.php';
require_once __DIR__ . '/../includes/informe_listas.php';

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

// Dos actividades de instalaciones distintas, una sin listas y una de aforo: todo en una hoja.
$natacion = ['id' => 1, 'nombre' => 'Natación', 'grupo' => 'G1', 'horario' => 'L-X 10:00', 'tipo_control' => 'asistencia',
    'instalacion_nombre' => 'Piscina Norte', 'centro_nombre' => 'Centro',
    'fechas' => ['2026-09-07', '2026-09-09'],
    'inscritos' => [['id' => 10, 'nombre' => 'Ana', 'apellidos' => 'García'], ['id' => 11, 'nombre' => 'Luis', 'apellidos' => 'Pérez']],
    'asistencias' => [10 => ['2026-09-07' => 1, '2026-09-09' => 1], 11 => ['2026-09-07' => 0, '2026-09-09' => 1]],
    'observaciones' => ['2026-09-09' => 'Clase &quot;libre&quot;']];
$aquagym = ['id' => 2, 'nombre' => 'Aquagym', 'grupo' => null, 'horario' => 'M-J 18:00', 'tipo_control' => 'asistencia',
    'instalacion_nombre' => 'Piscina Sur', 'centro_nombre' => 'Centro',
    'fechas' => ['2026-09-08'],
    'inscritos' => [['id' => 20, 'nombre' => 'Juan', 'apellidos' => 'López']],
    'asistencias' => [20 => ['2026-09-08' => 1]], 'observaciones' => []];
$vacia = ['id' => 3, 'nombre' => 'Yoga', 'grupo' => null, 'horario' => '', 'tipo_control' => 'asistencia',
    'instalacion_nombre' => 'Sala', 'centro_nombre' => 'Centro', 'fechas' => [], 'inscritos' => [], 'asistencias' => [], 'observaciones' => []];
$libre = ['id' => 4, 'nombre' => 'Nado libre', 'grupo' => null, 'horario' => null, 'tipo_control' => 'aforo',
    'instalacion_nombre' => 'Piscina Sur', 'centro_nombre' => 'Centro',
    'registros' => [['fecha' => '2026-09-07', 'hora' => '10:00:00', 'num_personas' => 12], ['fecha' => '2026-09-07', 'hora' => '12:00:00', 'num_personas' => 8]]];

$book = informeListasExcel([$natacion, $aquagym, $vacia, $libre], '2026-09-01', '2026-09-30');
check($book->getSheetNames() === ['Asistencias'], 'Una sola hoja.');
$s = $book->getActiveSheet();
$v = fn($c) => $s->getCell($c)->getValue();

check($v('A4') === 'PISCINA NORTE · Natación (G1) · L-X 10:00', 'Título del primer bloque.');
check($v('A5') === 'Nombre completo' && $v('B5') === '7/09' && $v('C5') === '9/09' && $v('D5') === 'Total', 'Cabecera con fechas.');
check($v('A6') === 'García, Ana' && $v('B6') === 'X' && $v('C6') === 'X' && $v('D6') === 2, 'Fila de Ana.');
check($v('B7') === null && $v('C7') === 'X' && $v('D7') === 1, 'Fila de Luis (no vino el 7).');
check($v('A8') === 'Total asistentes' && $v('B8') === 1 && $v('C8') === 2 && $v('D8') === 3, 'Totales por día.');
check($v('A9') === 'Observaciones' && $v('C9') === 'Clase "libre"', 'Observaciones.');

check($v('A12') === 'PISCINA SUR · Aquagym · M-J 18:00' && $v('B13') === '8/09' && $v('A14') === 'López, Juan', 'Segundo bloque debajo.');
check($v('A19') === 'SALA · Yoga' && $v('A20') === 'No se ha pasado lista en este periodo.', 'Actividad sin listas.');
check($v('A23') === 'PISCINA SUR · Nado libre (AFORO)' && $v('C25') === 12 && $v('C26') === 8, 'Bloque de aforo.');
check($v('A27') === 'Total día' && $v('C27') === 20 && $v('A28') === 'TOTAL PERIODO' && $v('C28') === 20, 'Totales de aforo.');

echo "informe_listas_test: OK\n";
