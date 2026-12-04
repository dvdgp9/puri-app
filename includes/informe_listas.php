<?php

declare(strict_types=1);

/**
 * Listas de asistencia de varias actividades en un solo Excel y una sola hoja:
 * un bloque por actividad, uno debajo de otro, con una X en cada día que vino cada persona.
 * Las actividades de aforo muestran sus recuentos (fecha, hora y personas).
 * Usa la validación y los permisos de informe_resumen.php.
 */

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Carga las actividades con lo necesario para sus listas.
 * @return array<int, array> en el orden instalación / nombre / grupo
 */
function informeListasCargar(PDO $pdo, array $ids, string $desde, string $hasta, ?int $adminId): array
{
    $ids = informeResumenValidar($ids, $desde, $hasta);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("
        SELECT a.id, a.nombre, a.grupo, a.horario, a.tipo_control,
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

    $aforo = $pdo->prepare("SELECT fecha, hora, num_personas FROM registros_aforo WHERE actividad_id = ? AND fecha BETWEEN ? AND ? ORDER BY fecha, hora");
    $fechas = $pdo->prepare("SELECT DISTINCT fecha FROM asistencias WHERE actividad_id = ? AND fecha BETWEEN ? AND ? ORDER BY fecha");
    // Inscritos vigentes en algún momento del periodo, o que tienen asistencias en él.
    $inscritos = $pdo->prepare("
        SELECT id, nombre, apellidos
        FROM inscritos
        WHERE actividad_id = ? AND (EXISTS (
            SELECT 1 FROM inscrito_vigencias v
            WHERE v.inscrito_id = inscritos.id AND v.inicio <= ? AND (v.fin IS NULL OR v.fin > ?)
        ) OR EXISTS (
            SELECT 1 FROM asistencias a WHERE a.usuario_id = inscritos.id AND a.actividad_id = inscritos.actividad_id AND a.fecha BETWEEN ? AND ?
        ))
        ORDER BY apellidos, nombre
    ");
    $asistencias = $pdo->prepare("SELECT usuario_id, fecha, asistio FROM asistencias WHERE actividad_id = ? AND fecha BETWEEN ? AND ?");
    $observaciones = $pdo->prepare("SELECT fecha, observacion FROM observaciones WHERE actividad_id = ? AND fecha BETWEEN ? AND ? ORDER BY fecha");

    $actividades = [];
    foreach ($rows as $a) {
        $id = (int) $a['id'];
        if ($a['tipo_control'] === 'aforo') {
            $aforo->execute([$id, $desde, $hasta]);
            $a['registros'] = $aforo->fetchAll(PDO::FETCH_ASSOC);
            $actividades[] = $a;
            continue;
        }
        $fechas->execute([$id, $desde, $hasta]);
        $a['fechas'] = $fechas->fetchAll(PDO::FETCH_COLUMN);
        $inscritos->execute([$id, $hasta, $desde, $desde, $hasta]);
        $a['inscritos'] = $inscritos->fetchAll(PDO::FETCH_ASSOC);
        $a['asistencias'] = [];
        $asistencias->execute([$id, $desde, $hasta]);
        foreach ($asistencias->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $a['asistencias'][(int) $r['usuario_id']][$r['fecha']] = (int) $r['asistio'];
        }
        $a['observaciones'] = [];
        $observaciones->execute([$id, $desde, $hasta]);
        foreach ($observaciones->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $a['observaciones'][$r['fecha']] = $r['observacion'];
        }
        $actividades[] = $a;
    }
    return $actividades;
}

function informeListasExcel(array $actividades, string $desde, string $hasta): Spreadsheet
{
    $e = informeResumenEstilos();
    $bloque = ['font' => ['bold' => true, 'size' => 12], 'fill' => $e['mes']['fill']];
    $obs = $e['texto'] + ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F3F4F6']]];
    $col = 'informeResumenCol';

    $book = new Spreadsheet();
    $sheet = $book->getActiveSheet();
    $sheet->setTitle('Asistencias');
    $centro = implode(', ', array_unique(array_column($actividades, 'centro_nombre')));
    $sheet->setCellValue('A1', 'LISTAS DE ASISTENCIA');
    $sheet->setCellValue('A2', $centro . ' · Periodo: ' . date('d/m/Y', strtotime($desde)) . ' a ' . date('d/m/Y', strtotime($hasta)));
    $sheet->getStyle('A1')->applyFromArray($e['titulo']);
    $sheet->getStyle('A2')->applyFromArray($e['sub']);

    $row = 4;
    $maxCol = 3;
    foreach ($actividades as $a) {
        $titulo = mb_strtoupper((string) $a['instalacion_nombre']) . ' · ' . informeResumenNombre($a);
        $horario = trim(html_entity_decode((string) ($a['horario'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($horario !== '') $titulo .= ' · ' . $horario;

        if ($a['tipo_control'] === 'aforo') {
            $sheet->setCellValue("A$row", $titulo . ' (AFORO)');
            $sheet->getStyle("A$row:C$row")->applyFromArray($bloque);
            $row++;
            foreach (['Fecha', 'Hora', 'Nº personas'] as $i => $t) $sheet->setCellValue($col($i + 1) . $row, $t);
            $sheet->getStyle("A$row:C$row")->applyFromArray($e['cabecera']);
            $row++;
            if (!$a['registros']) {
                $sheet->setCellValue("A$row", 'No hay recuentos de aforo en este periodo.');
                $sheet->getStyle("A$row")->applyFromArray($e['sub']);
                $row += 3;
                continue;
            }
            $total = 0;
            $porDia = [];
            foreach ($a['registros'] as $r) $porDia[$r['fecha']][] = $r;
            foreach ($porDia as $fecha => $registros) {
                foreach ($registros as $r) {
                    $sheet->setCellValue("A$row", date('d/m/Y', strtotime($fecha)));
                    $sheet->setCellValue("B$row", substr((string) $r['hora'], 0, 5));
                    $sheet->setCellValue("C$row", (int) $r['num_personas']);
                    $sheet->getStyle("A$row:C$row")->applyFromArray($e['celda']);
                    $row++;
                }
                $dia = array_sum(array_map(fn($r) => (int) $r['num_personas'], $registros));
                $total += $dia;
                $sheet->setCellValue("A$row", 'Total día');
                $sheet->setCellValue("C$row", $dia);
                $sheet->getStyle("A$row:C$row")->applyFromArray($e['total']);
                $row++;
            }
            $sheet->setCellValue("A$row", 'TOTAL PERIODO');
            $sheet->setCellValue("C$row", $total);
            $sheet->getStyle("A$row:C$row")->applyFromArray($e['total']);
            $row += 3;
            continue;
        }

        $fechas = $a['fechas'];
        $lastCol = $col(max(3, count($fechas) + 2));
        $maxCol = max($maxCol, count($fechas) + 2);
        $sheet->setCellValue("A$row", $titulo);
        $sheet->getStyle("A$row:$lastCol$row")->applyFromArray($bloque);
        $row++;
        if (!$fechas) {
            $sheet->setCellValue("A$row", 'No se ha pasado lista en este periodo.');
            $sheet->getStyle("A$row")->applyFromArray($e['sub']);
            $row += 3;
            continue;
        }

        $totalCol = $col(count($fechas) + 2);
        $sheet->setCellValue("A$row", 'Nombre completo');
        foreach ($fechas as $i => $fecha) {
            $sheet->setCellValue($col($i + 2) . $row, ltrim(date('d', strtotime($fecha)), '0') . '/' . date('m', strtotime($fecha)));
        }
        $sheet->setCellValue("$totalCol$row", 'Total');
        $sheet->getStyle("A$row:$totalCol$row")->applyFromArray($e['cabecera']);
        $row++;

        $porFecha = array_fill_keys($fechas, 0);
        foreach ($a['inscritos'] as $p) {
            $sheet->setCellValue("A$row", $p['apellidos'] . ', ' . $p['nombre']);
            $total = 0;
            foreach ($fechas as $i => $fecha) {
                if (($a['asistencias'][(int) $p['id']][$fecha] ?? 0) === 1) {
                    $sheet->setCellValue($col($i + 2) . $row, 'X');
                    $total++;
                    $porFecha[$fecha]++;
                }
            }
            $sheet->setCellValue("$totalCol$row", $total);
            $sheet->getStyle("A$row:$totalCol$row")->applyFromArray($e['celda']);
            $sheet->getStyle("A$row")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $row++;
        }

        $sheet->setCellValue("A$row", 'Total asistentes');
        foreach ($fechas as $i => $fecha) $sheet->setCellValue($col($i + 2) . $row, $porFecha[$fecha]);
        $sheet->setCellValue("$totalCol$row", array_sum($porFecha));
        $sheet->getStyle("A$row:$totalCol$row")->applyFromArray($e['total']);
        $sheet->getStyle("A$row")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $row++;

        $sheet->setCellValue("A$row", 'Observaciones');
        foreach ($fechas as $i => $fecha) {
            if (isset($a['observaciones'][$fecha])) {
                $sheet->setCellValue($col($i + 2) . $row, html_entity_decode((string) $a['observaciones'][$fecha], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }
        $sheet->getStyle("A$row:$totalCol$row")->applyFromArray($obs);
        $row += 3;
    }

    $sheet->getColumnDimension('A')->setWidth(36);
    for ($i = 2; $i <= $maxCol; $i++) $sheet->getColumnDimension($col($i))->setWidth(8);
    $sheet->freezePane('B1');
    $sheet->setSelectedCell('A1');
    return $book;
}
