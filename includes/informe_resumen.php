<?php

declare(strict_types=1);

/**
 * Resumen de asistencia: media de asistentes y porcentajes por actividad.
 *
 * - % asistencia     = asistentes / suma de inscritos vigentes de cada día con lista.
 * - % sobre plazas   = asistentes / (plazas máximas × días con lista).
 * - Aforo: el día suma los recuentos; % sobre plazas = media por recuento / plazas máximas.
 */

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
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
            'pct_plazas' => ($media !== null && $plazas) ? $media / $plazas : null,
        ];
    }

    $total = array_sum(array_column($dias, 'asistentes'));
    $sumaInscritos = array_sum(array_column($dias, 'inscritos'));
    return [
        'dias' => $numDias,
        'total' => $total,
        'inscritos_media' => $numDias > 0 ? $sumaInscritos / $numDias : null,
        'media' => $numDias > 0 ? $total / $numDias : null,
        'pct_asistencia' => $sumaInscritos > 0 ? $total / $sumaInscritos : null,
        'pct_plazas' => ($numDias > 0 && $plazas) ? $total / ($plazas * $numDias) : null,
    ];
}

/** Totales de varias actividades de asistencia (mismas fórmulas que la fila «Total» del Excel). */
function informeResumenGlobal(array $actividades): array
{
    $total = $dias = $sumaInscritos = $totalConPlazas = $capacidad = 0;
    $sinPlazas = 0;
    foreach ($actividades as $a) {
        if ($a['tipo_control'] === 'aforo') continue;
        $m = informeResumenMetricas($a);
        $total += $m['total'];
        $dias += $m['dias'];
        $sumaInscritos += array_sum(array_column($a['dias'], 'inscritos'));
        if ($a['plazas_max']) {
            $totalConPlazas += $m['total'];
            $capacidad += $a['plazas_max'] * $m['dias'];
        } else {
            $sinPlazas++;
        }
    }
    return [
        'total' => $total,
        'dias' => $dias,
        'media' => $dias > 0 ? $total / $dias : null,
        'pct_asistencia' => $sumaInscritos > 0 ? $total / $sumaInscritos : null,
        'pct_plazas' => $capacidad > 0 ? $totalConPlazas / $capacidad : null,
        'sin_plazas' => $sinPlazas,
    ];
}

/**
 * Carga las actividades con sus datos diarios. Comprueba que el admin tenga acceso a todas.
 * @return array<int, array> actividades en el orden instalación / nombre / grupo
 */
function informeResumenCargar(PDO $pdo, array $ids, string $desde, string $hasta, ?int $adminId): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
    if (!$ids) throw new DomainException('Selecciona al menos una actividad.');
    if (count($ids) > INFORME_RESUMEN_MAX_ACTIVIDADES) throw new DomainException('Demasiadas actividades seleccionadas.');
    foreach ([$desde, $hasta] as $fecha) {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if (!$d || $d->format('Y-m-d') !== $fecha) throw new DomainException('Fecha inválida.');
    }
    if ($desde > $hasta) throw new DomainException('La fecha de inicio es posterior a la de fin.');
    if (count(informeResumenMeses($desde, $hasta)) > INFORME_RESUMEN_MAX_MESES) {
        throw new DomainException('El periodo no puede superar ' . INFORME_RESUMEN_MAX_MESES . ' meses.');
    }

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

    if ($adminId !== null) {
        $centros = array_values(array_unique(array_map(fn($r) => (int) $r['centro_id'], $rows)));
        $inC = implode(',', array_fill(0, count($centros), '?'));
        $acc = $pdo->prepare("SELECT COUNT(DISTINCT centro_id) FROM admin_asignaciones WHERE admin_id = ? AND centro_id IN ($inC)");
        $acc->execute(array_merge([$adminId], $centros));
        if ((int) $acc->fetchColumn() !== count($centros)) {
            throw new RuntimeException('No tienes permisos para generar informes de este centro', 403);
        }
    }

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
    ];
}

/**
 * Genera el libro: una hoja por mes (asistencia), «Resumen» y, si hay actividades de aforo, «Aforo».
 * Las columnas calculadas llevan fórmulas para que se recalculen si se corrige un dato a mano.
 */
function informeResumenExcel(array $actividades, string $desde, string $hasta): Spreadsheet
{
    $e = informeResumenEstilos();
    $book = new Spreadsheet();
    $book->removeSheetByIndex(0);
    $asistencia = array_values(array_filter($actividades, fn($a) => $a['tipo_control'] !== 'aforo'));
    $aforo = array_values(array_filter($actividades, fn($a) => $a['tipo_control'] === 'aforo'));
    $centro = implode(', ', array_unique(array_column($actividades, 'centro_nombre')));
    $instalaciones = implode(', ', array_unique(array_column($actividades, 'instalacion_nombre')));
    $periodo = 'Periodo: ' . date('d/m/Y', strtotime($desde)) . ' a ' . date('d/m/Y', strtotime($hasta));
    $pct = '0.0%';
    $dec = '0.0';
    $letras = [1 => 'L', 'M', 'X', 'J', 'V', 'S', 'D'];

    // Posición de cada actividad en cada hoja mensual, para las fórmulas del resumen.
    $refs = [];
    $meses = informeResumenMeses($desde, $hasta);

    if ($asistencia) {
        foreach ($meses as $mes) {
            $sheet = $book->createSheet();
            $titulo = informeResumenHojaTitulo(informeResumenMesNombre($mes));
            $sheet->setTitle($titulo);
            $diasMes = (int) date('t', strtotime("$mes-01"));
            $c0 = 5; // primera columna de días
            $cTotal = $c0 + $diasMes;
            [$L, $T, $D, $M, $PA, $PP] = array_map('informeResumenCol', [$c0 + $diasMes - 1, $cTotal, $cTotal + 1, $cTotal + 2, $cTotal + 3, $cTotal + 4]);
            $first = informeResumenCol($c0);

            $sheet->setCellValue('A1', 'CONTROL DE ASISTENCIA POR GRUPO — ' . mb_strtoupper(informeResumenMesNombre($mes)));
            $sheet->setCellValue('A2', "$centro · $instalaciones · $periodo");
            $sheet->getStyle('A1')->applyFromArray($e['titulo']);
            $sheet->getStyle('A2')->applyFromArray($e['sub']);
            $sheet->mergeCells("A1:{$PP}1");
            $sheet->mergeCells("A2:{$PP}2");

            $cab = ['Instalación', 'Actividad / grupo', 'Plazas máx.', 'Plazas ocupadas'];
            foreach ($cab as $i => $t) $sheet->setCellValue(informeResumenCol($i + 1) . '4', $t);
            for ($d = 1; $d <= $diasMes; $d++) {
                $col = informeResumenCol($c0 + $d - 1);
                $n = (int) date('N', strtotime(sprintf('%s-%02d', $mes, $d)));
                $sheet->setCellValue($col . '3', $letras[$n]);
                $sheet->setCellValue($col . '4', $d);
                $sheet->getColumnDimension($col)->setWidth(4.5);
                if ($n >= 6) $sheet->getStyle("{$col}3:{$col}" . (5 + count($asistencia)))->applyFromArray($e['finde']);
            }
            foreach (['Total asistentes', 'Días con datos', 'Media asistentes', '% asistencia', '% sobre plazas'] as $i => $t) {
                $sheet->setCellValue(informeResumenCol($cTotal + $i) . '4', $t);
            }
            $sheet->getStyle("{$first}3:{$L}3")->getFont()->setSize(8)->getColor()->setRGB('64748B');
            $sheet->getStyle("{$first}3:{$L}3")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("A4:{$PP}4")->applyFromArray($e['cabecera']);
            $sheet->getRowDimension(4)->setRowHeight(30);

            $row = 5;
            foreach ($asistencia as $a) {
                $m = informeResumenMetricas($a, $mes);
                $sheet->setCellValue("A$row", $a['instalacion_nombre']);
                $sheet->setCellValue("B$row", informeResumenNombre($a));
                if ($a['plazas_max']) $sheet->setCellValue("C$row", $a['plazas_max']);
                if ($m['inscritos_media'] !== null) $sheet->setCellValue("D$row", $m['inscritos_media']);
                foreach ($a['dias'] as $fecha => $dia) {
                    if (strpos($fecha, $mes) !== 0) continue;
                    $sheet->setCellValue(informeResumenCol($c0 + (int) substr($fecha, 8, 2) - 1) . $row, $dia['asistentes']);
                }
                $sheet->setCellValue("$T$row", "=SUM($first$row:$L$row)");
                $sheet->setCellValue("$D$row", "=COUNT($first$row:$L$row)");
                $sheet->setCellValue("$M$row", "=IF($D$row=0,\"\",$T$row/$D$row)");
                $sheet->setCellValue("$PA$row", "=IF(OR(D$row=\"\",D$row=0,$D$row=0),\"\",$T$row/(D$row*$D$row))");
                $sheet->setCellValue("$PP$row", "=IF(OR(C$row=\"\",C$row=0,$D$row=0),\"\",$T$row/(C$row*$D$row))");
                $sheet->getStyle("A$row:B$row")->applyFromArray($e['texto']);
                $sheet->getStyle("C$row:$L$row")->applyFromArray($e['celda']);
                $sheet->getStyle("$T$row:$PP$row")->applyFromArray($e['calc']);
                $refs[(int) $a['id']][] = ['hoja' => $titulo, 'fila' => $row, 'T' => $T, 'D' => $D];
                $row++;
            }
            $last = $row - 1;
            $sheet->setCellValue("A$row", 'Total');
            $sheet->setCellValue("$T$row", "=SUM({$T}5:$T$last)");
            $sheet->setCellValue("$D$row", "=SUM({$D}5:$D$last)");
            $sheet->setCellValue("$M$row", "=IF($D$row=0,\"\",$T$row/$D$row)");
            $sheet->setCellValue("$PA$row", "=IF(SUMPRODUCT(D5:D$last,{$D}5:$D$last)=0,\"\",$T$row/SUMPRODUCT(D5:D$last,{$D}5:$D$last))");
            $sheet->setCellValue("$PP$row", "=IF(SUMPRODUCT(C5:C$last,{$D}5:$D$last)=0,\"\",SUMPRODUCT((C5:C$last>0)*{$T}5:$T$last)/SUMPRODUCT(C5:C$last,{$D}5:$D$last))");
            $sheet->getStyle("A$row:$PP$row")->applyFromArray($e['total']);
            $sheet->getStyle("A$row")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

            $sheet->getStyle("D5:D$row")->getNumberFormat()->setFormatCode($dec);
            $sheet->getStyle("{$M}5:$M$row")->getNumberFormat()->setFormatCode($dec);
            $sheet->getStyle("{$PA}5:$PP$row")->getNumberFormat()->setFormatCode($pct);
            $sheet->getColumnDimension('A')->setWidth(22);
            $sheet->getColumnDimension('B')->setWidth(34);
            foreach (['C', 'D'] as $c) $sheet->getColumnDimension($c)->setWidth(10);
            foreach ([$T, $D, $M, $PA, $PP] as $c) $sheet->getColumnDimension($c)->setWidth(11);
            $sheet->freezePane('E5');
        }
    }

    // Resumen de todo el periodo
    $res = $book->createSheet(0);
    $res->setTitle('Resumen');
    $res->setCellValue('A1', 'RESUMEN DE ASISTENCIA');
    $res->setCellValue('A2', "$centro · $instalaciones · $periodo");
    $res->getStyle('A1')->applyFromArray($e['titulo']);
    $res->getStyle('A2')->applyFromArray($e['sub']);
    $res->mergeCells('A1:I1');
    $res->mergeCells('A2:I2');
    $row = 4;
    if ($asistencia) {
        $cab = ['Instalación', 'Actividad / grupo', 'Plazas máx.', 'Plazas ocupadas (media)', 'Días con datos', 'Total asistentes', 'Media asistentes', '% asistencia', '% sobre plazas'];
        foreach ($cab as $i => $t) $res->setCellValue(informeResumenCol($i + 1) . $row, $t);
        $res->getStyle("A$row:I$row")->applyFromArray($e['cabecera']);
        $res->getRowDimension($row)->setRowHeight(30);
        $first = ++$row;
        foreach ($asistencia as $a) {
            $res->setCellValue("A$row", $a['instalacion_nombre']);
            $res->setCellValue("B$row", informeResumenNombre($a));
            if ($a['plazas_max']) $res->setCellValue("C$row", $a['plazas_max']);
            $sumT = $sumD = $sumOcup = [];
            foreach ($refs[(int) $a['id']] ?? [] as $r) {
                $h = "'" . str_replace("'", "''", $r['hoja']) . "'!";
                $sumT[] = $h . $r['T'] . $r['fila'];
                $sumD[] = $h . $r['D'] . $r['fila'];
                $sumOcup[] = 'N(' . $h . 'D' . $r['fila'] . ')*' . $h . $r['D'] . $r['fila'];
            }
            $res->setCellValue("E$row", '=' . implode('+', $sumD));
            $res->setCellValue("F$row", '=' . implode('+', $sumT));
            // Columnas auxiliares (ocultas): suma de inscritos de los días, capacidad y asistentes con plazas.
            $res->setCellValue("K$row", '=' . implode('+', $sumOcup));
            $res->setCellValue("L$row", "=IF(N(C$row)=0,0,C$row*E$row)");
            $res->setCellValue("M$row", "=IF(N(C$row)=0,0,F$row)");
            $res->setCellValue("D$row", "=IF(E$row=0,\"\",K$row/E$row)");
            $res->setCellValue("G$row", "=IF(E$row=0,\"\",F$row/E$row)");
            $res->setCellValue("H$row", "=IF(OR(D$row=\"\",D$row=0),\"\",F$row/(D$row*E$row))");
            $res->setCellValue("I$row", "=IF(OR(C$row=\"\",C$row=0,E$row=0),\"\",F$row/(C$row*E$row))");
            $res->getStyle("A$row:B$row")->applyFromArray($e['texto']);
            $res->getStyle("C$row:E$row")->applyFromArray($e['celda']);
            $res->getStyle("F$row:I$row")->applyFromArray($e['calc']);
            $row++;
        }
        $last = $row - 1;
        $res->setCellValue("A$row", 'Total');
        $res->setCellValue("E$row", "=SUM(E$first:E$last)");
        $res->setCellValue("F$row", "=SUM(F$first:F$last)");
        $res->setCellValue("G$row", "=IF(E$row=0,\"\",F$row/E$row)");
        $res->setCellValue("H$row", "=IF(SUM(K$first:K$last)=0,\"\",F$row/SUM(K$first:K$last))");
        $res->setCellValue("I$row", "=IF(SUM(L$first:L$last)=0,\"\",SUM(M$first:M$last)/SUM(L$first:L$last))");
        foreach (['K', 'L', 'M'] as $c) $res->getColumnDimension($c)->setVisible(false);
        $res->getStyle("A$row:I$row")->applyFromArray($e['total']);
        $res->getStyle("A$row")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $res->getStyle("D$first:D$row")->getNumberFormat()->setFormatCode($dec);
        $res->getStyle("G$first:G$row")->getNumberFormat()->setFormatCode($dec);
        $res->getStyle("H$first:I$row")->getNumberFormat()->setFormatCode($pct);
        $row += 2;
    }
    if ($aforo) {
        $res->setCellValue("A$row", 'Actividades de aforo');
        $res->getStyle("A$row")->getFont()->setBold(true);
        $row++;
        foreach (['Instalación', 'Actividad', 'Plazas máx.', 'Días con datos', 'Recuentos', 'Total personas', 'Media por recuento', '% sobre plazas'] as $i => $t) {
            $res->setCellValue(informeResumenCol($i + 1) . $row, $t);
        }
        $res->getStyle("A$row:H$row")->applyFromArray($e['cabecera']);
        $res->getRowDimension($row)->setRowHeight(30);
        $first = ++$row;
        foreach ($aforo as $a) {
            $m = informeResumenMetricas($a);
            $res->setCellValue("A$row", $a['instalacion_nombre']);
            $res->setCellValue("B$row", informeResumenNombre($a));
            if ($a['plazas_max']) $res->setCellValue("C$row", $a['plazas_max']);
            $res->setCellValue("D$row", $m['dias']);
            $res->setCellValue("E$row", $m['recuentos']);
            $res->setCellValue("F$row", $m['total']);
            $res->setCellValue("G$row", "=IF(E$row=0,\"\",F$row/E$row)");
            $res->setCellValue("H$row", "=IF(OR(C$row=\"\",C$row=0,E$row=0),\"\",G$row/C$row)");
            $res->getStyle("A$row:B$row")->applyFromArray($e['texto']);
            $res->getStyle("C$row:F$row")->applyFromArray($e['celda']);
            $res->getStyle("G$row:H$row")->applyFromArray($e['calc']);
            $row++;
        }
        $res->getStyle("G$first:G$row")->getNumberFormat()->setFormatCode($dec);
        $res->getStyle("H$first:H$row")->getNumberFormat()->setFormatCode($pct);
        $row++;
    }
    $res->setCellValue("A$row", '% asistencia = asistentes / inscritos de cada día con lista. % sobre plazas = asistentes / (plazas máximas × días con datos). En aforo, % sobre plazas = media por recuento / plazas máximas.');
    $res->getStyle("A$row")->applyFromArray($e['sub']);
    $res->mergeCells("A$row:I$row");
    $res->getStyle("A$row")->getAlignment()->setWrapText(true);
    $res->getRowDimension($row)->setRowHeight(30);
    $res->getColumnDimension('A')->setWidth(22);
    $res->getColumnDimension('B')->setWidth(34);
    foreach (range('C', 'I') as $c) $res->getColumnDimension($c)->setWidth(13);

    // Aforo: una fila por actividad y mes
    if ($aforo) {
        $sheet = $book->createSheet();
        $sheet->setTitle('Aforo');
        $sheet->setCellValue('A1', 'CONTROL DE AFORO — PERSONAS POR DÍA');
        $sheet->setCellValue('A2', "$centro · $instalaciones · $periodo · cada día suma todos sus recuentos");
        $sheet->getStyle('A1')->applyFromArray($e['titulo']);
        $sheet->getStyle('A2')->applyFromArray($e['sub']);
        $sheet->mergeCells("A1:AM1"); // 4 columnas + 31 días + 4 calculadas
        $sheet->mergeCells("A2:AM2");
        $c0 = 5;
        $cT = $c0 + 31;
        [$L, $T, $R, $M, $P] = array_map('informeResumenCol', [$c0 + 30, $cT, $cT + 1, $cT + 2, $cT + 3]);
        $first = informeResumenCol($c0);
        foreach (['Mes', 'Instalación', 'Actividad', 'Plazas máx.'] as $i => $t) $sheet->setCellValue(informeResumenCol($i + 1) . '4', $t);
        for ($d = 1; $d <= 31; $d++) {
            $sheet->setCellValue(informeResumenCol($c0 + $d - 1) . '4', $d);
            $sheet->getColumnDimension(informeResumenCol($c0 + $d - 1))->setWidth(4.5);
        }
        foreach (['Total personas', 'Recuentos', 'Media por recuento', '% sobre plazas'] as $i => $t) $sheet->setCellValue(informeResumenCol($cT + $i) . '4', $t);
        $sheet->getStyle("A4:{$P}4")->applyFromArray($e['cabecera']);
        $sheet->getRowDimension(4)->setRowHeight(30);
        $row = 5;
        foreach ($meses as $mes) {
            foreach ($aforo as $a) {
                $m = informeResumenMetricas($a, $mes);
                $sheet->setCellValue("A$row", informeResumenMesNombre($mes));
                $sheet->setCellValue("B$row", $a['instalacion_nombre']);
                $sheet->setCellValue("C$row", informeResumenNombre($a));
                if ($a['plazas_max']) $sheet->setCellValue("D$row", $a['plazas_max']);
                foreach ($a['dias'] as $fecha => $dia) {
                    if (strpos($fecha, $mes) !== 0) continue;
                    $sheet->setCellValue(informeResumenCol($c0 + (int) substr($fecha, 8, 2) - 1) . $row, $dia['personas']);
                }
                $sheet->setCellValue("$T$row", "=SUM($first$row:$L$row)");
                $sheet->setCellValue("$R$row", $m['recuentos']);
                $sheet->setCellValue("$M$row", "=IF($R$row=0,\"\",$T$row/$R$row)");
                $sheet->setCellValue("$P$row", "=IF(OR(D$row=\"\",D$row=0,$R$row=0),\"\",$M$row/D$row)");
                $sheet->getStyle("A$row:C$row")->applyFromArray($e['texto']);
                $sheet->getStyle("D$row:$R$row")->applyFromArray($e['celda']);
                $sheet->getStyle("$T$row")->applyFromArray($e['calc']);
                $sheet->getStyle("$M$row:$P$row")->applyFromArray($e['calc']);
                $row++;
            }
        }
        $sheet->getStyle("{$M}5:$M$row")->getNumberFormat()->setFormatCode($dec);
        $sheet->getStyle("{$P}5:$P$row")->getNumberFormat()->setFormatCode($pct);
        $sheet->getColumnDimension('A')->setWidth(17);
        $sheet->getColumnDimension('B')->setWidth(22);
        $sheet->getColumnDimension('C')->setWidth(26);
        foreach (['D', $T, $R, $M, $P] as $c) $sheet->getColumnDimension($c)->setWidth(11);
        $sheet->freezePane('E5');
    }

    $book->setActiveSheetIndex(0);
    return $book;
}
