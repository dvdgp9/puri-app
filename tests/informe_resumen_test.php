<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/informe_resumen.php';

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function near(?float $a, ?float $b): bool
{
    return $a !== null && $b !== null && abs($a - $b) < 1e-9;
}

// Plazas máximas
check(activityPlazasMax('') === null && activityPlazasMax(null) === null, 'Vacío = sin plazas.');
check(activityPlazasMax(' 25 ') === 25, 'Se aceptan enteros con espacios.');
foreach (['0', '-3', '2.5', 'veinte', '10000'] as $bad) {
    try { activityPlazasMax($bad); throw new LogicException("Debía rechazar $bad"); } catch (DomainException $e) {}
}

// Una actividad con 10 inscritos (12 desde el 13/10), 15 plazas y otra sin plazas.
$g1 = ['id' => 1, 'nombre' => 'Natación infantil', 'grupo' => 'G1', 'tipo_control' => 'asistencia', 'plazas_max' => 15,
    'instalacion_nombre' => 'Piscina Norte', 'centro_nombre' => 'Centro', 'dias' => [
        '2026-09-07' => ['asistentes' => 8, 'inscritos' => 10],
        '2026-09-09' => ['asistentes' => 10, 'inscritos' => 10],
        '2026-10-14' => ['asistentes' => 9, 'inscritos' => 12],
    ]];
$ad = ['id' => 2, 'nombre' => 'Adultos', 'grupo' => null, 'tipo_control' => 'asistencia', 'plazas_max' => null,
    'instalacion_nombre' => 'Piscina Norte', 'centro_nombre' => 'Centro', 'dias' => [
        '2026-10-01' => ['asistentes' => 4, 'inscritos' => 5],
    ]];
$libre = ['id' => 3, 'nombre' => 'Nado libre', 'grupo' => null, 'tipo_control' => 'aforo', 'plazas_max' => 30,
    'instalacion_nombre' => 'Piscina Norte', 'centro_nombre' => 'Centro', 'dias' => [
        '2026-09-07' => ['personas' => 45, 'recuentos' => 3],
        '2026-10-02' => ['personas' => 20, 'recuentos' => 1],
    ]];

$m = informeResumenMetricas($g1);
check($m['total'] === 27 && $m['dias'] === 3, 'Total y días con datos.');
check(near($m['media'], 9.0), 'Media = 27 / 3.');
check(near($m['pct_asistencia'], 27 / 32), '% asistencia = asistentes / suma de inscritos de cada día.');
check(near($m['pct_plazas'], 27 / 45), '% sobre plazas = asistentes / (15 × 3).');
check(near($m['inscritos_media'], 32 / 3), 'Plazas ocupadas = media de inscritos.');
$sep = informeResumenMetricas($g1, '2026-09');
check($sep['total'] === 18 && near($sep['pct_asistencia'], 0.9), 'Métricas de un mes.');
check(informeResumenMetricas($ad)['pct_plazas'] === null, 'Sin plazas no hay % sobre plazas.');
$af = informeResumenMetricas($libre);
check($af['recuentos'] === 4 && near($af['media'], 65 / 4) && near($af['pct_plazas'], 65 / 4 / 30), 'Aforo: media por recuento y % sobre plazas.');

$g = informeResumenGlobal([$g1, $ad, $libre]);
check($g['total'] === 31 && $g['dias'] === 4 && $g['sin_plazas'] === 1, 'El global no mezcla aforo.');
check(near($g['pct_asistencia'], 31 / 37), '% asistencia global.');
check(near($g['pct_plazas'], 27 / 45), 'El % sobre plazas global solo usa actividades con plazas.');
check(informeResumenNombre($g1) === 'Natación infantil (G1)' && informeResumenNombre($ad) === 'Adultos', 'Nombre con grupo.');
check(informeResumenMeses('2026-09-15', '2026-11-02') === ['2026-09', '2026-10', '2026-11'], 'Meses del periodo.');

// Excel: las fórmulas deben dar lo mismo que el cálculo en PHP.
$book = informeResumenExcel([$g1, $ad, $libre], '2026-09-01', '2026-10-31');
check($book->getSheetNames() === ['Resumen', 'Septiembre 2026', 'Octubre 2026', 'Aforo'], 'Hojas: Resumen, una por mes y Aforo.');
$res = $book->getSheetByName('Resumen');
$val = fn($sheet, $cell) => $sheet->getCell($cell)->getCalculatedValue();
check($val($res, 'B5') === 'Natación infantil (G1)', 'Primera fila del resumen.');
check((int) $val($res, 'F5') === 27 && (int) $val($res, 'E5') === 3, 'Resumen: total y días desde las hojas mensuales.');
check(near((float) $val($res, 'H5'), 27 / 32), 'Resumen: % asistencia con fórmulas.');
check(near((float) $val($res, 'I5'), 27 / 45), 'Resumen: % sobre plazas con fórmulas.');
check($val($res, 'I6') === '', 'Resumen: sin plazas queda vacío.');
check(near((float) $val($res, 'H7'), 31 / 37) && near((float) $val($res, 'I7'), 27 / 45), 'Resumen: fila Total.');
$sepSheet = $book->getSheetByName('Septiembre 2026');
check($val($sepSheet, 'K5') === 8 && $val($sepSheet, 'M5') === 10, 'Asistentes en la columna de su día (7 y 9).');
// Septiembre tiene 30 días: columnas E..AH, luego Total (AI), Días (AJ), Media (AK), % (AL), % plazas (AM)
check((int) $val($sepSheet, 'AI5') === 18 && near((float) $val($sepSheet, 'AL5'), 0.9) && near((float) $val($sepSheet, 'AM5'), 18 / 30), 'Hoja mensual con fórmulas.');
$aforo = $book->getSheetByName('Aforo');
check($val($aforo, 'C5') === 'Nado libre' && (int) $val($aforo, 'AJ5') === 45 && near((float) $val($aforo, 'AM5'), 15 / 30), 'Hoja de aforo.');

echo "informe_resumen_test: OK\n";
