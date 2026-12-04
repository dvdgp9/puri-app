<?php

declare(strict_types=1);

/**
 * Resumen de asistencia: media de asistentes y porcentajes por actividad.
 *
 * - % asistencia     = asistentes / suma de inscritos vigentes de cada día con lista.
 * - % ocupación      = inscritos (media de los días con lista) / plazas máximas.
 * - Aforo: el día suma los recuentos; % ocupación = media por recuento / plazas máximas.
 */

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

const INFORME_RESUMEN_MAX_ACTIVIDADES = 50;
const INFORME_RESUMEN_MAX_MESES = 24;

/** Plazas máximas de una actividad: vacío = sin límite; si no, entero entre 1 y 9999. */
function activityPlazasMax($value): ?int
{
    if ($value === null) return null;
    $value = trim((string) $value);
    if ($value === '') return null;
    if (!preg_match('/^\d{1,4}$/', $value) || (int) $value < 1) {
        throw new DomainException('Las plazas máximas deben ser un número entero entre 1 y 9999.');
    }
    return (int) $value;
}

function informeResumenNombre(array $actividad): string
{
    $nombre = html_entity_decode((string) $actividad['nombre'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $grupo = trim((string) ($actividad['grupo'] ?? ''));
    return $grupo !== '' ? "$nombre ($grupo)" : $nombre;
}

/** Meses (Y-m) entre dos fechas, ambos incluidos. */
function informeResumenMeses(string $desde, string $hasta): array
{
    $meses = [];
    $mes = new DateTimeImmutable(substr($desde, 0, 7) . '-01');
    $fin = new DateTimeImmutable(substr($hasta, 0, 7) . '-01');
    while ($mes <= $fin) {
        $meses[] = $mes->format('Y-m');
        $mes = $mes->modify('+1 month');
    }
    return $meses;
}

function informeResumenMesNombre(string $ym): string
{
    static $nombres = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    return $nombres[(int) substr($ym, 5, 2)] . ' ' . substr($ym, 0, 4);
}

/**
 * Métricas de una actividad sobre sus días (opcionalmente solo los de un mes).
 * $dias: [fecha => ['asistentes' => n, 'inscritos' => m]] o, en aforo, [fecha => ['personas' => n, 'recuentos' => k]].
 */
function informeResumenMetricas(array $actividad, ?string $mes = null): array
{
    $dias = $actividad['dias'];
    if ($mes !== null) {
        $dias = array_filter($dias, fn($fecha) => strpos($fecha, $mes) === 0, ARRAY_FILTER_USE_KEY);
    }
    $plazas = $actividad['plazas_max'] !== null ? (int) $actividad['plazas_max'] : null;
    $numDias = count($dias);

    if ($actividad['tipo_control'] === 'aforo') {
        $total = array_sum(array_column($dias, 'personas'));
        $recuentos = array_sum(array_column($dias, 'recuentos'));
        $media = $recuentos > 0 ? $total / $recuentos : null;
        return [
            'dias' => $numDias,
            'total' => $total,
            'recuentos' => $recuentos,
            'media' => $media,
            'pct_ocupacion' => ($media !== null && $plazas) ? $media / $plazas : null,
        ];
    }

    $total = array_sum(array_column($dias, 'asistentes'));
    $sumaInscritos = array_sum(array_column($dias, 'inscritos'));
    $inscritos = $numDias > 0 ? $sumaInscritos / $numDias : null;
    return [
        'dias' => $numDias,
        'total' => $total,
        'inscritos_media' => $inscritos,
        'media' => $numDias > 0 ? $total / $numDias : null,
        'pct_asistencia' => $sumaInscritos > 0 ? $total / $sumaInscritos : null,
        'pct_ocupacion' => ($inscritos !== null && $plazas) ? $inscritos / $plazas : null,
    ];
}

/** Totales de varias actividades de asistencia (el aforo no se mezcla). */
function informeResumenGlobal(array $actividades): array
{
    $total = $dias = $sumaInscritos = $inscritosConPlazas = $plazas = 0;
    $sinPlazas = 0;
    foreach ($actividades as $a) {
        if ($a['tipo_control'] === 'aforo') continue;
        $m = informeResumenMetricas($a);
        $total += $m['total'];
        $dias += $m['dias'];
        $sumaInscritos += array_sum(array_column($a['dias'], 'inscritos'));
        if (!$a['plazas_max']) {
            $sinPlazas++;
        } elseif ($m['inscritos_media'] !== null) {
            $inscritosConPlazas += $m['inscritos_media'];
            $plazas += $a['plazas_max'];
        }
    }
    return [
        'total' => $total,
        'dias' => $dias,
        'media' => $dias > 0 ? $total / $dias : null,
        'pct_asistencia' => $sumaInscritos > 0 ? $total / $sumaInscritos : null,
        'pct_ocupacion' => $plazas > 0 ? $inscritosConPlazas / $plazas : null,
        'sin_plazas' => $sinPlazas,
    ];
}

/**
 * Carga las actividades con sus datos diarios. Comprueba que el admin tenga acceso a todas.
 * @return array<int, array> actividades en el orden instalación / nombre / grupo
 */
/**
 * Valida la selección (actividades y fechas) de un informe. Devuelve los ids limpios.
 */
function informeResumenValidar(array $ids, string $desde, string $hasta): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
    if (!$ids) throw new DomainException('Selecciona al menos una actividad.');
    if (count($ids) > INFORME_RESUMEN_MAX_ACTIVIDADES) {
        throw new DomainException('Puedes elegir como máximo ' . INFORME_RESUMEN_MAX_ACTIVIDADES . ' actividades.');
    }
    foreach ([$desde, $hasta] as $fecha) {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if (!$d || $d->format('Y-m-d') !== $fecha) throw new DomainException('Fecha inválida.');
    }
    if ($desde > $hasta) throw new DomainException('La fecha de inicio es posterior a la de fin.');
    if (count(informeResumenMeses($desde, $hasta)) > INFORME_RESUMEN_MAX_MESES) {
        throw new DomainException('El periodo no puede superar ' . INFORME_RESUMEN_MAX_MESES . ' meses.');
    }
    return $ids;
}

/** Comprueba que el admin (null = superadmin) tenga asignados todos los centros de las actividades. */
function informeResumenPermisos(PDO $pdo, array $rows, ?int $adminId): void
{
    if ($adminId === null) return;
    $centros = array_values(array_unique(array_map(fn($r) => (int) $r['centro_id'], $rows)));
    $inC = implode(',', array_fill(0, count($centros), '?'));
    $acc = $pdo->prepare("SELECT COUNT(DISTINCT centro_id) FROM admin_asignaciones WHERE admin_id = ? AND centro_id IN ($inC)");
    $acc->execute(array_merge([$adminId], $centros));
    if ((int) $acc->fetchColumn() !== count($centros)) {
        throw new RuntimeException('No tienes permisos para generar informes de este centro', 403);
    }
}

function informeResumenCargar(PDO $pdo, array $ids, string $desde, string $hasta, ?int $adminId): array
{
    $ids = informeResumenValidar($ids, $desde, $hasta);

    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("
        SELECT a.id, a.nombre, a.grupo, a.tipo_control, a.plazas_max, a.fecha_inicio, a.fecha_fin,
               i.nombre AS instalacion_nombre, i.centro_id, c.nombre AS centro_nombre
        FROM actividades a
        JOIN instalaciones i ON i.id = a.instalacion_id
        JOIN centros c ON c.id = i.centro_id
        WHERE a.id IN ($in)
        ORDER BY i.nombre, a.nombre, a.grupo, a.id
    ");
    $stmt->execute($ids);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) !== count($ids)) throw new DomainException('Alguna actividad no existe.');
    informeResumenPermisos($pdo, $rows, $adminId);

    $actividades = [];
    foreach ($rows as $r) {
        $r['plazas_max'] = $r['plazas_max'] !== null ? (int) $r['plazas_max'] : null;
        $r['dias'] = [];
        $actividades[(int) $r['id']] = $r;
    }

    // Asistencia: asistentes por día y, de esos días, inscritos vigentes.
    $p = array_merge($ids, [$desde, $hasta]);
    $stmt = $pdo->prepare("
        SELECT actividad_id, fecha, SUM(asistio = 1) AS asistentes
        FROM asistencias
        WHERE actividad_id IN ($in) AND fecha BETWEEN ? AND ?
        GROUP BY actividad_id, fecha
    ");
    $stmt->execute($p);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $d) {
        if ($actividades[(int) $d['actividad_id']]['tipo_control'] === 'aforo') continue;
        $actividades[(int) $d['actividad_id']]['dias'][$d['fecha']] = ['asistentes' => (int) $d['asistentes'], 'inscritos' => 0];
    }
    $stmt = $pdo->prepare("
        SELECT s.actividad_id, s.fecha, COUNT(DISTINCT v.inscrito_id) AS inscritos
        FROM (SELECT DISTINCT actividad_id, fecha FROM asistencias WHERE actividad_id IN ($in) AND fecha BETWEEN ? AND ?) s
        JOIN inscritos ins ON ins.actividad_id = s.actividad_id
        JOIN inscrito_vigencias v ON v.inscrito_id = ins.id AND v.inicio <= s.fecha AND (v.fin IS NULL OR v.fin > s.fecha)
        GROUP BY s.actividad_id, s.fecha
    ");
    $stmt->execute($p);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $d) {
        $id = (int) $d['actividad_id'];
        if (isset($actividades[$id]['dias'][$d['fecha']])) {
            $actividades[$id]['dias'][$d['fecha']]['inscritos'] = (int) $d['inscritos'];
        }
    }
    foreach ($actividades as &$a) {
        // Si alguien asistió sin estar vigente (datos antiguos), cuenta al menos como inscrito.
        foreach ($a['dias'] as &$dia) $dia['inscritos'] = max($dia['inscritos'], $dia['asistentes']);
        unset($dia);
    }
    unset($a);

    // Aforo: personas del día (suma de recuentos) y número de recuentos.
    $stmt = $pdo->prepare("
        SELECT actividad_id, fecha, SUM(num_personas) AS personas, COUNT(*) AS recuentos
        FROM registros_aforo
        WHERE actividad_id IN ($in) AND fecha BETWEEN ? AND ?
        GROUP BY actividad_id, fecha
    ");
    $stmt->execute($p);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $d) {
        $id = (int) $d['actividad_id'];
        if ($actividades[$id]['tipo_control'] !== 'aforo') continue;
        $actividades[$id]['dias'][$d['fecha']] = ['personas' => (int) $d['personas'], 'recuentos' => (int) $d['recuentos']];
    }

    foreach ($actividades as &$a) ksort($a['dias']);
    unset($a);
    return array_values($actividades);
}

/** Datos para la vista previa de la pantalla de informes. */
function informeResumenVistaPrevia(array $actividades): array
{
    $filas = [];
    foreach ($actividades as $a) {
        $filas[] = ['id' => (int) $a['id'], 'nombre' => informeResumenNombre($a), 'instalacion' => $a['instalacion_nombre'],
            'tipo_control' => $a['tipo_control'], 'plazas_max' => $a['plazas_max']] + informeResumenMetricas($a);
    }
    return ['global' => informeResumenGlobal($actividades), 'actividades' => $filas];
}

// ---------------------------------------------------------------------------
// Excel
// ---------------------------------------------------------------------------

function informeResumenCol(int $i): string
{
    return Coordinate::stringFromColumnIndex($i);
}

function informeResumenHojaTitulo(string $titulo): string
{
    return mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], '-', $titulo), 0, 31);
}

function informeResumenEstilos(): array
{
    $borde = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]]];
    return [
        'titulo' => ['font' => ['bold' => true, 'size' => 14]],
        'sub' => ['font' => ['size' => 10, 'color' => ['rgb' => '475569']]],
        'cabecera' => $borde + ['font' => ['bold' => true, 'size' => 10], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'CBD5E1']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true]],
        'celda' => $borde + ['alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]],
        'texto' => $borde + ['alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT]],
        'calc' => $borde + ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]],
        'total' => $borde + ['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF3C7']], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]],
        'finde' => ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8FAFC']]],
        'sin_dia' => ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']]],
        'mes' => ['font' => ['bold' => true, 'size' => 12], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']]],
    ];
}

/**
 * Genera el libro del resumen: una pestaña por mes, cada una con UNA tabla limpia
 * (una sola fila de cabecera, una fila por actividad/grupo, sin títulos, totales ni celdas
 * combinadas) para que se puedan hacer tablas dinámicas directamente.
 *
 * Columnas: Instalación | Actividad | Grupo | Tipo | Plazas | Inscritos | días 1-31 |
 *           Total | Días con datos | Media | % asistencia | % ocupación
 * - % asistencia = total / (inscritos × días con datos), con inscritos = media de inscritos vigentes
 *   de los días con lista (equivale a asistentes / suma de inscritos de cada día).
 * - % ocupación = inscritos / plazas. En aforo: media por recuento / aforo máximo.
 * Las filas de asistencia llevan fórmulas para que se recalculen si se corrige un dato a mano.
 */
function informeResumenExcel(array $actividades, string $desde, string $hasta): Spreadsheet
{
    $e = informeResumenEstilos();
    $book = new Spreadsheet();
    $book->removeSheetByIndex(0);
    $col = 'informeResumenCol';
    $pct = '0.0%';
    $dec = '0.0';

    $c0 = 7;                                   // G = día 1
    $first = $col($c0);
    $L = $col($c0 + 30);                       // AK = día 31
    [$T, $D, $M, $PA, $PO] = array_map($col, range($c0 + 31, $c0 + 35));
    $cabecera = ['Instalación', 'Actividad', 'Grupo', 'Tipo', 'Plazas', 'Inscritos'];
    $calculadas = ['Total', 'Días con datos', 'Media', '% asistencia', '% ocupación'];

    foreach (informeResumenMeses($desde, $hasta) as $mes) {
        $sheet = $book->createSheet();
        $sheet->setTitle(informeResumenHojaTitulo(informeResumenMesNombre($mes)));
        $diasMes = (int) date('t', strtotime("$mes-01"));

        foreach ($cabecera as $i => $t) $sheet->setCellValue($col($i + 1) . '1', $t);
        for ($d = 1; $d <= 31; $d++) $sheet->setCellValue($col($c0 + $d - 1) . '1', $d);
        foreach ($calculadas as $i => $t) $sheet->setCellValue($col($c0 + 31 + $i) . '1', $t);
        $sheet->getStyle("A1:{$PO}1")->applyFromArray($e['cabecera']);
        $sheet->getRowDimension(1)->setRowHeight(30);

        $row = 2;
        foreach ($actividades as $a) {
            $aforo = $a['tipo_control'] === 'aforo';
            $m = informeResumenMetricas($a, $mes);
            $sheet->setCellValueExplicit("A$row", (string) $a['instalacion_nombre'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("B$row", (string) $a['nombre'], DataType::TYPE_STRING);
            if ($a['grupo'] !== null && $a['grupo'] !== '') $sheet->setCellValueExplicit("C$row", (string) $a['grupo'], DataType::TYPE_STRING);
            $sheet->setCellValue("D$row", $aforo ? 'Aforo' : 'Asistencia');
            if ($a['plazas_max']) $sheet->setCellValue("E$row", $a['plazas_max']);
            foreach ($a['dias'] as $fecha => $dia) {
                if (strpos($fecha, $mes) !== 0) continue;
                $sheet->setCellValue($col($c0 + (int) substr($fecha, 8, 2) - 1) . $row, $aforo ? $dia['personas'] : $dia['asistentes']);
            }
            $sheet->setCellValue("$T$row", "=SUM($first$row:$L$row)");
            $sheet->setCellValue("$D$row", "=COUNT($first$row:$L$row)");
            if ($aforo) {
                // Aforo: media por recuento (un día puede tener varios recuentos) y % sobre el aforo máximo.
                if ($m['media'] !== null) $sheet->setCellValue("$M$row", $m['media']);
                if ($m['pct_ocupacion'] !== null) $sheet->setCellValue("$PO$row", $m['pct_ocupacion']);
            } else {
                if ($m['inscritos_media'] !== null) $sheet->setCellValue("F$row", $m['inscritos_media']);
                $sheet->setCellValue("$M$row", "=IF($D$row=0,\"\",$T$row/$D$row)");
                $sheet->setCellValue("$PA$row", "=IF(OR(F$row=\"\",F$row=0,$D$row=0),\"\",$T$row/(F$row*$D$row))");
                $sheet->setCellValue("$PO$row", "=IF(OR(E$row=\"\",E$row=0,F$row=\"\"),\"\",F$row/E$row)");
            }
            $row++;
        }
        $last = max(2, $row - 1);
        $sheet->getStyle("A2:D$last")->applyFromArray($e['texto']);
        $sheet->getStyle("E2:$L$last")->applyFromArray($e['celda']);
        $sheet->getStyle("{$T}2:$PO$last")->applyFromArray($e['calc']);
        $sheet->getStyle("F2:F$last")->getNumberFormat()->setFormatCode($dec);
        $sheet->getStyle("{$M}2:$M$last")->getNumberFormat()->setFormatCode($dec);
        $sheet->getStyle("{$PA}2:$PO$last")->getNumberFormat()->setFormatCode($pct);
        // Días que no tiene el mes, en gris (vacíos).
        for ($d = $diasMes + 1; $d <= 31; $d++) {
            $c = $col($c0 + $d - 1);
            $sheet->getStyle("{$c}1:$c$last")->applyFromArray($e['sin_dia']);
        }

        $sheet->getColumnDimension('A')->setWidth(24);
        $sheet->getColumnDimension('B')->setWidth(28);
        $sheet->getColumnDimension('C')->setWidth(12);
        $sheet->getColumnDimension('D')->setWidth(11);
        foreach (['E', 'F'] as $c) $sheet->getColumnDimension($c)->setWidth(9);
        for ($d = 1; $d <= 31; $d++) $sheet->getColumnDimension($col($c0 + $d - 1))->setWidth(4.5);
        foreach ([$T, $D, $M, $PA, $PO] as $c) $sheet->getColumnDimension($c)->setWidth(11);
        $sheet->setAutoFilter("A1:$PO$last");
        $sheet->freezePane('G2');
        $sheet->setSelectedCell('A1');
    }
    $book->setActiveSheetIndex(0);
    return $book;
}
