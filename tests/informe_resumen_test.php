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
check(near($m['pct_ocupacion'], (32 / 3) / 15), '% ocupación = inscritos (media) / plazas.');
check(near($m['inscritos_media'], 32 / 3), 'Plazas ocupadas = media de inscritos.');
$sep = informeResumenMetricas($g1, '2026-09');
check($sep['total'] === 18 && near($sep['pct_asistencia'], 0.9), 'Métricas de un mes.');
check(informeResumenMetricas($ad)['pct_ocupacion'] === null, 'Sin plazas no hay % ocupación.');
$af = informeResumenMetricas($libre);
check($af['recuentos'] === 4 && near($af['media'], 65 / 4) && near($af['pct_ocupacion'], 65 / 4 / 30), 'Aforo: media por recuento y % ocupación.');

$g = informeResumenGlobal([$g1, $ad, $libre]);
check($g['total'] === 31 && $g['dias'] === 4 && $g['sin_plazas'] === 1, 'El global no mezcla aforo.');
check(near($g['pct_asistencia'], 31 / 37), '% asistencia global.');
check(near($g['pct_ocupacion'], (32 / 3) / 15), 'El % ocupación global solo usa actividades con plazas.');
check(informeResumenNombre($g1) === 'Natación infantil (G1)' && informeResumenNombre($ad) === 'Adultos', 'Nombre con grupo.');
check(informeResumenMeses('2026-09-15', '2026-11-02') === ['2026-09', '2026-10', '2026-11'], 'Meses del periodo.');

// Excel: una pestaña por mes, cada una con una tabla limpia (cabecera en la fila 1, una fila por actividad).
// Columnas: A Instalación, B Actividad, C Grupo, D Tipo, E Plazas, F Inscritos, G..AK días 1-31,
// AL Total, AM Días con datos, AN Media, AO % asistencia, AP % ocupación.
$book = informeResumenExcel([$g1, $ad, $libre], '2026-09-01', '2026-10-31');
check($book->getSheetNames() === ['Septiembre 2026', 'Octubre 2026'], 'Una pestaña por mes: ' . implode(', ', $book->getSheetNames()));
$sep = $book->getSheetByName('Septiembre 2026');
$oct = $book->getSheetByName('Octubre 2026');
$v = fn($sheet, $cell) => $sheet->getCell($cell)->getCalculatedValue();
check($sep->getMergeCells() === [] && $oct->getMergeCells() === [], 'Sin celdas combinadas.');
check($v($sep, 'A1') === 'Instalación' && $v($sep, 'F1') === 'Inscritos' && (int) $v($sep, 'G1') === 1 && (int) $v($sep, 'AK1') === 31
    && $v($sep, 'AL1') === 'Total' && $v($sep, 'AO1') === '% asistencia' && $v($sep, 'AP1') === '% ocupación', 'Cabecera única en la fila 1.');
check($sep->getHighestRow() === 4, 'Una fila por actividad, sin filas de total.');
check($v($sep, 'B2') === 'Natación infantil' && $v($sep, 'C2') === 'G1' && $v($sep, 'D2') === 'Asistencia' && (int) $v($sep, 'E2') === 15, 'Datos de la actividad.');
check((int) $v($sep, 'M2') === 8 && (int) $v($sep, 'O2') === 10, 'Asistentes en la columna de su día (7 y 9).');
check((int) $v($sep, 'AL2') === 18 && (int) $v($sep, 'AM2') === 2 && near((float) $v($sep, 'AN2'), 9.0), 'Total, días y media con fórmulas.');
check(near((float) $v($sep, 'F2'), 10.0) && near((float) $v($sep, 'AO2'), 0.9), '% asistencia sobre los inscritos (plazas ocupadas).');
check(near((float) $v($sep, 'AP2'), 10 / 15), '% ocupación = inscritos / plazas.');
check((int) $v($sep, 'AL3') === 0 && $v($sep, 'AO3') === '' && $v($sep, 'AP3') === '', 'Actividad sin datos ese mes: fila con ceros y % vacíos.');
check($v($sep, 'D4') === 'Aforo' && (int) $v($sep, 'M4') === 45 && near((float) $v($sep, 'AN4'), 15.0) && near((float) $v($sep, 'AP4'), 0.5), 'Aforo en la misma tabla.');
check(near((float) $v($oct, 'AO2'), 0.75) && near((float) $v($oct, 'AP2'), 0.8) && (int) $v($oct, 'T2') === 9, 'Octubre: 9 de 12 inscritos el día 14.');
check(near((float) $v($oct, 'AO3'), 0.8) && $v($oct, 'AP3') === '', 'Sin plazas: % ocupación vacío.');
check((string) $sep->getAutoFilter()->getRange() === 'A1:AP4' && $sep->getFreezePane() === 'G2', 'Filtro y paneles inmovilizados.');

echo "informe_resumen_test: OK\n";
