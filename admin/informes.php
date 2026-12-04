<?php
/**
 * Generador de Informes - Panel Admin
 * Varias instalaciones y actividades a la vez (hasta 50); cada descarga es un solo Excel
 */

require_once '../config/config.php';
require_once 'auth_middleware.php';

$admin_info = getAdminInfo();

// Obtener centros según permisos
if (isSuperAdmin()) {
    $stmt = $pdo->query("SELECT id, nombre FROM centros ORDER BY nombre");
} else {
    $stmt = $pdo->prepare("
        SELECT c.id, c.nombre
        FROM centros c
        INNER JOIN admin_asignaciones aa ON aa.centro_id = c.id
        WHERE aa.admin_id = ?
        ORDER BY c.nombre
    ");
    $stmt->execute([$_SESSION['admin_id']]);
}
$centros = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generador de Informes - Admin Puri</title>
    <link rel="stylesheet" href="assets/css/admin.css">
    <link href="https://fonts.googleapis.com/css2?family=GeistSans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        .informes-container {
            max-width: 900px;
            margin: 0 auto;
        }
        
        .step-section {
            background: white;
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 24px;
            border: 1px solid var(--admin-border);
        }
        
        .step-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }
        
        .step-number {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: var(--admin-primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 14px;
        }
        
        .step-title {
            font-size: 18px;
            font-weight: 600;
            color: var(--text-color);
        }
        
        .step-disabled {
            opacity: 0.5;
            pointer-events: none;
        }
        
        .step-disabled .step-number {
            background: #9ca3af;
        }
        
        /* Actividades grid */
        .actividades-search {
            margin-bottom: 16px;
        }
        
        .actividades-filters {
            display: flex;
            gap: 12px;
            margin-bottom: 16px;
            flex-wrap: wrap;
        }
        
        .filter-btn {
            padding: 6px 14px;
            border: 1px solid var(--admin-border);
            border-radius: 20px;
            background: white;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .filter-btn:hover {
            border-color: var(--admin-primary);
        }
        
        .filter-btn.active {
            background: var(--admin-primary);
            color: white;
            border-color: var(--admin-primary);
        }
        
        .actividades-grid {
            display: grid;
            gap: 12px;
            max-height: 400px;
            overflow-y: auto;
            padding-right: 8px;
        }
        
        .actividad-card {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 16px;
            border: 2px solid var(--admin-border);
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.2s;
            background: white;
        }
        
        .actividad-card:hover {
            border-color: var(--admin-primary);
            background: #f8fafc;
        }
        
        .actividad-card.selected {
            border-color: var(--admin-primary);
            background: #eff6ff;
        }
        
        .actividad-card.finalizada {
            background: #fafafa;
        }
        
        .actividad-card.finalizada .actividad-nombre {
            color: #6b7280;
        }
        
        .actividad-checkbox {
            width: 20px;
            height: 20px;
            border: 2px solid #d1d5db;
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 2px;
        }
        
        .actividad-card.selected .actividad-checkbox {
            background: var(--admin-primary);
            border-color: var(--admin-primary);
        }
        
        .actividad-checkbox svg {
            display: none;
            width: 14px;
            height: 14px;
            color: white;
        }
        
        .actividad-card.selected .actividad-checkbox svg {
            display: block;
        }
        
        .actividad-info {
            flex: 1;
            min-width: 0;
        }
        
        .actividad-nombre {
            font-weight: 600;
            color: var(--text-color);
            margin-bottom: 4px;
        }
        
        .actividad-meta {
            font-size: 13px;
            color: var(--text-muted);
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        
        .actividad-meta span {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .actividad-badge {
            font-size: 11px;
            padding: 2px 8px;
            border-radius: 12px;
            font-weight: 500;
        }
        
        .badge-activa {
            background: #dcfce7;
            color: #166534;
        }
        
        .badge-finalizada {
            background: #f3f4f6;
            color: #6b7280;
        }
        
        .actividad-ubicacion {
            font-size: 12px;
            color: #9ca3af;
            margin-top: 4px;
        }
        
        .seleccion-counter {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 16px;
            background: #f8fafc;
            border-radius: 8px;
            margin-top: 16px;
        }
        
        .seleccion-text {
            font-size: 14px;
            color: var(--text-muted);
        }
        
        .seleccion-text strong {
            color: var(--text-color);
        }
        
        .btn-limpiar {
            font-size: 13px;
            color: var(--admin-primary);
            background: none;
            border: none;
            cursor: pointer;
            padding: 4px 8px;
        }
        
        .btn-limpiar:hover {
            text-decoration: underline;
        }
        
        /* Fechas */
        .fechas-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        
        @media (max-width: 600px) {
            .fechas-row {
                grid-template-columns: 1fr;
            }
        }
        
        /* Empty state */
        .empty-actividades {
            text-align: center;
            padding: 48px 24px;
            color: var(--text-muted);
        }
        
        .empty-actividades svg {
            width: 48px;
            height: 48px;
            margin-bottom: 16px;
            opacity: 0.5;
        }
        /* Instalaciones (se pueden elegir varias) */
        .instalaciones-acciones {
            display: flex;
            gap: 12px;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 12px;
            font-size: 13px;
            color: var(--text-muted);
        }
        .instalaciones-lista {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .instalacion-chip {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            border: 2px solid var(--admin-border);
            border-radius: 10px;
            background: white;
            font-size: 14px;
            cursor: pointer;
            user-select: none;
            transition: all 0.2s;
        }
        .instalacion-chip:hover { border-color: var(--admin-primary); }
        .instalacion-chip input { width: 16px; height: 16px; margin: 0; accent-color: var(--admin-primary); }
        .instalacion-chip.checked { border-color: var(--admin-primary); background: #eff6ff; font-weight: 500; }
        .actividad-instalacion {
            font-size: 11px;
            font-weight: 600;
            color: var(--admin-primary);
            text-transform: uppercase;
            letter-spacing: 0.02em;
            margin-bottom: 2px;
        }
        .resumen-inst { display: block; font-size: 11px; color: var(--text-muted); }

        /* Resumen de asistencia (vista previa) */
        .resumen-kpis {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }
        .resumen-kpi {
            background: #f8fafc;
            border: 1px solid var(--admin-border);
            border-radius: 10px;
            padding: 14px 16px;
        }
        .resumen-kpi-label { font-size: 13px; color: var(--text-muted); }
        .resumen-kpi-value { font-size: 26px; font-weight: 700; color: var(--text-color); margin-top: 4px; font-variant-numeric: tabular-nums; }
        .resumen-kpi-help { font-size: 12px; color: var(--text-muted); margin-top: 2px; }
        .resumen-tabla-wrap { overflow-x: auto; border: 1px solid var(--admin-border); border-radius: 10px; }
        .resumen-tabla { width: 100%; border-collapse: collapse; font-size: 13px; }
        .resumen-tabla th, .resumen-tabla td { padding: 8px 10px; border-bottom: 1px solid var(--admin-border); text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .resumen-tabla th { background: #f1f5f9; font-weight: 600; color: var(--text-color); }
        .resumen-tabla th:first-child, .resumen-tabla td:first-child { text-align: left; white-space: normal; }
        .resumen-tabla tr:last-child td { border-bottom: none; }
        .resumen-tabla .resumen-sub th { background: #f8fafc; color: var(--text-muted); font-weight: 600; text-align: left; }
        .resumen-vacio { color: var(--text-muted); font-size: 14px; text-align: center; padding: 12px; }
        .resumen-nota { font-size: 12px; color: var(--text-muted); margin: 10px 0 0; }
        .generar-botones { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }
        @media (max-width: 600px) {
            .resumen-kpis { grid-template-columns: 1fr; }
            .generar-botones .btn { width: 100%; justify-content: center; }
        }
    </style>
    <link rel="stylesheet" href="../public/assets/css/ediciones.css?v=<?= filemtime(__DIR__ . '/../public/assets/css/ediciones.css') ?>">
</head>
<body>
    <!-- Header -->
    <header class="admin-header">
        <div class="logo-section">
            <a href="dashboard.php" class="back-link">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="20" height="20">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
            </a>
            <div class="logo">P</div>
            <div class="title">Generador de Informes</div>
        </div>
        <div class="actions">
            <div class="dropdown">
                <button class="btn btn-secondary" id="profile-dropdown-btn">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="16" height="16">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                    </svg>
                    <?php echo htmlspecialchars($admin_info['username']); ?>
                </button>
                <div class="dropdown-content" id="profile-dropdown">
                    <a href="account.php" class="dropdown-item">Mi Cuenta</a>
                    <a href="../guia.php" class="dropdown-item">Guía de uso</a>
                    <a href="logout.php" class="dropdown-item">Cerrar Sesión</a>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="admin-content">
        <div class="informes-container">
            <!-- Paso 1: Seleccionar Centro -->
            <div class="step-section" id="step-centro">
                <div class="step-header">
                    <div class="step-number">1</div>
                    <h2 class="step-title">Selecciona un centro</h2>
                </div>
                <div class="form-group">
                    <select id="centro-select" class="form-input">
                        <option value="">-- Selecciona un centro --</option>
                        <?php foreach ($centros as $centro): ?>
                            <option value="<?php echo $centro['id']; ?>"><?php echo htmlspecialchars($centro['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div id="reportEditionControl" class="edition-control" hidden>
                <label for="reportEditionSelect">Edición</label>
                <select id="reportEditionSelect" class="form-input"></select>
            </div>
            <!-- Paso 2: Seleccionar Instalación -->
            <div class="step-section step-disabled" id="step-instalacion">
                <div class="step-header">
                    <div class="step-number">2</div>
                    <h2 class="step-title">Selecciona una o varias instalaciones</h2>
                </div>
                <div class="instalaciones-acciones">
                    <button type="button" class="btn btn-outline btn-sm" id="btn-todas-instalaciones" onclick="seleccionarTodasInstalaciones()" style="font-size: 12px;" disabled>✓ Todas</button>
                    <span id="instalaciones-info"></span>
                </div>
                <div class="instalaciones-lista" id="instalaciones-lista">
                    <p class="resumen-vacio">Selecciona un centro para ver sus instalaciones</p>
                </div>
            </div>

            <!-- Paso 3: Seleccionar Actividades -->
            <div class="step-section step-disabled" id="step-actividades">
                <div class="step-header">
                    <div class="step-number">3</div>
                    <h2 class="step-title">Selecciona actividades <span style="font-weight: 400; font-size: 14px; color: var(--text-muted);">(máximo 50)</span></h2>
                </div>
                
                <div class="actividades-search">
                    <input type="text" id="buscar-actividades" class="form-input" placeholder="Buscar por nombre o grupo...">
                </div>
                
                <!-- Filtro de fechas para actividades -->
                <div class="actividades-fecha-filter" style="display: flex; gap: 12px; margin-bottom: 16px; flex-wrap: wrap; align-items: flex-end;">
                    <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 140px;">
                        <label class="form-label" style="font-size: 12px;">Actividades desde</label>
                        <input type="date" id="filtro-fecha-desde" class="form-input" style="font-size: 13px;">
                    </div>
                    <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 140px;">
                        <label class="form-label" style="font-size: 12px;">Actividades hasta</label>
                        <input type="date" id="filtro-fecha-hasta" class="form-input" style="font-size: 13px;">
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="limpiarFiltroFechas()" style="height: 38px;">
                        Limpiar fechas
                    </button>
                </div>
                
                <div class="actividades-filters">
                    <button class="filter-btn active" data-filter="todas">Todas</button>
                    <button class="filter-btn" data-filter="activas">Activas</button>
                    <button class="filter-btn" data-filter="finalizadas">Finalizadas</button>
                    <span style="flex: 1;"></span>
                    <button type="button" class="btn btn-outline btn-sm" id="btn-seleccionar-todas" onclick="seleccionarTodasVisibles()" style="font-size: 12px;">
                        ✓ Seleccionar visibles
                    </button>
                </div>
                
                <div class="actividades-grid" id="actividades-grid">
                    <div class="empty-actividades">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                        </svg>
                        <p>Selecciona al menos una instalación para ver sus actividades</p>
                    </div>
                </div>
                
                <div class="seleccion-counter" id="seleccion-counter" style="display: none;">
                    <span class="seleccion-text"><strong id="count-selected">0</strong> de 50 actividades seleccionadas</span>
                    <button class="btn-limpiar" onclick="limpiarSeleccion()">Limpiar selección</button>
                </div>
            </div>

            <!-- Paso 4: Rango de fechas -->
            <div class="step-section step-disabled" id="step-fechas">
                <div class="step-header">
                    <div class="step-number">4</div>
                    <h2 class="step-title">Selecciona el rango de fechas</h2>
                </div>
                
                <!-- Botón período completo -->
                <div style="margin-bottom: 24px; padding: 16px; background: #f8fafc; border-radius: 12px; border: 1px dashed var(--admin-primary);">
                    <div style="display: flex; flex-direction: column; align-items: center; gap: 12px;">
                        <button type="button" class="btn btn-secondary" id="btn-periodo-completo" onclick="usarPeriodoCompleto()" style="width: 100%; justify-content: center; height: 44px; font-weight: 600;">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="18" height="18" style="margin-right: 8px;">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            Usar todo el período disponible
                        </button>
                        <p id="periodo-info" style="margin: 0; font-size: 13px; color: var(--admin-primary); font-weight: 500; text-align: center; min-height: 1.2em;"></p>
                    </div>
                </div>
                
                <div style="text-align: center; margin-bottom: 12px; color: var(--text-muted); font-size: 13px;">— o especifica un rango —</div>
                
                <div class="fechas-row">
                    <div class="form-group">
                        <label class="form-label">Fecha inicio</label>
                        <input type="date" id="fecha-inicio" class="form-input">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Fecha fin</label>
                        <input type="date" id="fecha-fin" class="form-input">
                    </div>
                </div>
            </div>

            <!-- Paso 5: Resumen de asistencia (vista previa) -->
            <div class="step-section step-disabled" id="step-resumen">
                <div class="step-header">
                    <div class="step-number">5</div>
                    <h2 class="step-title">Resumen de asistencia</h2>
                </div>
                <div id="resumen-contenido">
                    <p class="resumen-vacio">Selecciona actividades y fechas para ver el resumen.</p>
                </div>
            </div>

            <!-- Botones de descarga -->
            <div class="step-section" id="step-generar" style="text-align: center;">
                <div class="generar-botones">
                    <button class="btn btn-primary btn-lg" id="btn-resumen" disabled onclick="descargarResumen()">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="20" height="20">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        Descargar resumen
                    </button>
                    <button class="btn btn-secondary btn-lg" id="btn-generar" disabled onclick="generarInformes()">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="20" height="20">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        Generar Informes
                    </button>
                </div>
                <p style="margin-top: 12px; font-size: 13px; color: var(--text-muted);">
                    <strong>Descargar resumen:</strong> un Excel con una pestaña por mes; en cada una, una tabla con una fila por actividad: asistentes de cada día, media, % de asistencia y % de ocupación (lista para hacer tablas dinámicas).<br>
                    <strong>Generar Informes:</strong> un Excel con la lista de asistencia de cada persona, todas las actividades en una sola pestaña, una debajo de otra.
                </p>
            </div>
        </div>
    </main>

    <!-- Notificaciones -->
    <div id="notification" class="notification"></div>

    <script>
    // Estado global
    const MAX_ACTIVIDADES = 50;
    const State = {
        centroId: null,
        edicionId: null,
        instalacionIds: new Set(),
        instalaciones: [],
        actividades: [],
        selectedActividades: new Set(),
        filtroActual: 'todas',
        busqueda: '',
        filtroFechaDesde: null,
        filtroFechaHasta: null
    };

    // ====== Inicialización ======
    document.addEventListener('DOMContentLoaded', () => {
        setupEventListeners();
        setupDropdowns();
        
        // Establecer fechas por defecto (último mes)
        const hoy = new Date();
        const hace1Mes = new Date();
        hace1Mes.setMonth(hace1Mes.getMonth() - 1);
        
        document.getElementById('fecha-fin').value = formatDateInput(hoy);
        document.getElementById('fecha-inicio').value = formatDateInput(hace1Mes);
    });

    function formatDateInput(date) {
        return date.toISOString().split('T')[0];
    }

    // ====== Event Listeners ======
    function setupEventListeners() {
        // Cambio de centro
        document.getElementById('centro-select').addEventListener('change', async function() {
            State.centroId = this.value;
            State.edicionId = null;
            document.getElementById('reportEditionControl').hidden = true;
            State.instalacionIds.clear();
            State.selectedActividades.clear();
            State.actividades = [];

            // Resetear selectores dependientes
            document.getElementById('instalaciones-lista').innerHTML = '<p class="resumen-vacio">Selecciona un centro para ver sus instalaciones</p>';
            actualizarBotonInstalaciones();
            document.getElementById('actividades-grid').innerHTML = `
                <div class="empty-actividades">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                    </svg>
                    <p>Selecciona al menos una instalación para ver sus actividades</p>
                </div>
            `;
            
            if (State.centroId) {
                await cargarInstalaciones();
                document.getElementById('step-instalacion').classList.remove('step-disabled');
            } else {
                document.getElementById('step-instalacion').classList.add('step-disabled');
            }
            
            document.getElementById('step-actividades').classList.add('step-disabled');
            document.getElementById('step-fechas').classList.add('step-disabled');
            actualizarUI();
        });
        
        document.getElementById('reportEditionSelect').addEventListener('change', async function() {
            State.edicionId = Number(this.value);
            State.instalacionIds.clear();
            State.actividades = [];
            State.selectedActividades.clear();
            document.getElementById('step-actividades').classList.add('step-disabled');
            document.getElementById('step-fechas').classList.add('step-disabled');
            document.getElementById('actividades-grid').replaceChildren();
            await cargarInstalaciones();
            actualizarUI();
        });
        // Marcar o desmarcar instalaciones
        document.getElementById('instalaciones-lista').addEventListener('change', cambiarInstalaciones);
        
        // Búsqueda de actividades
        document.getElementById('buscar-actividades').addEventListener('input', function() {
            State.busqueda = this.value.toLowerCase();
            renderActividades();
        });
        
        // Filtros
        document.querySelectorAll('.filter-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                State.filtroActual = this.dataset.filter;
                renderActividades();
            });
        });
        
        // Fechas del informe
        document.getElementById('fecha-inicio').addEventListener('change', validarFormulario);
        document.getElementById('fecha-fin').addEventListener('change', validarFormulario);
        
        // Filtros de fecha para actividades
        document.getElementById('filtro-fecha-desde').addEventListener('change', function() {
            State.filtroFechaDesde = this.value || null;
            renderActividades();
        });
        document.getElementById('filtro-fecha-hasta').addEventListener('change', function() {
            State.filtroFechaHasta = this.value || null;
            renderActividades();
        });
    }

    // ====== Cargar instalaciones ======
    async function cargarInstalaciones() {
        const lista = document.getElementById('instalaciones-lista');
        lista.innerHTML = '<p class="resumen-vacio">Cargando...</p>';

        try {
            const resp = await fetch(`api/informes/instalaciones.php?centro_id=${State.centroId}&edicion_id=${State.edicionId ?? ''}`);
            const data = await resp.json();
            
            if (data.success) {
                State.instalaciones = data.data || [];
                State.edicionId = data.edicion_id;
                const editionSelect = document.getElementById('reportEditionSelect');
                const editions = data.ediciones || [];
                editionSelect.replaceChildren(...editions.map(edition => {
                    const dates = `${edition.fecha_inicio || 'sin inicio definido'} → ${edition.fecha_fin || 'sin fin definido'}`;
                    const duplicateName = editions.filter(item => item.nombre === edition.nombre).length > 1;
                    const option = new Option(edition.nombre + (duplicateName ? ` · ${dates}` : ''), String(edition.id));
                    option.title = dates;
                    return option;
                }));
                editionSelect.value = String(State.edicionId ?? '');
                document.getElementById('reportEditionControl').hidden = (data.ediciones || []).length < 2;
                if (State.instalaciones.length) {
                    lista.innerHTML = State.instalaciones.map(inst => `
                        <label class="instalacion-chip"><input type="checkbox" value="${inst.id}">${escapeHtml(inst.nombre)}</label>
                    `).join('');
                } else {
                    lista.innerHTML = '<p class="resumen-vacio">Este centro no tiene instalaciones con actividades</p>';
                }
            } else {
                lista.innerHTML = '<p class="resumen-vacio">Error al cargar las instalaciones</p>';
            }
        } catch (err) {
            console.error(err);
            lista.innerHTML = '<p class="resumen-vacio">Error de conexión</p>';
        }
        actualizarBotonInstalaciones();
    }

    // ====== Instalaciones marcadas ======
    async function cambiarInstalaciones() {
        const inputs = [...document.querySelectorAll('#instalaciones-lista input')];
        inputs.forEach(i => i.closest('.instalacion-chip').classList.toggle('checked', i.checked));
        State.instalacionIds = new Set(inputs.filter(i => i.checked).map(i => Number(i.value)));
        actualizarBotonInstalaciones();

        if (State.instalacionIds.size) {
            await cargarActividades();
            document.getElementById('step-actividades').classList.remove('step-disabled');
        } else {
            actividadesPeticion++;
            State.actividades = [];
            State.selectedActividades.clear();
            document.getElementById('actividades-grid').innerHTML = '<div class="empty-actividades"><p>Selecciona al menos una instalación para ver sus actividades</p></div>';
            document.getElementById('step-actividades').classList.add('step-disabled');
            document.getElementById('step-fechas').classList.add('step-disabled');
        }
        actualizarUI();
    }

    function seleccionarTodasInstalaciones() {
        const inputs = [...document.querySelectorAll('#instalaciones-lista input')];
        const todas = inputs.length > 0 && inputs.every(i => i.checked);
        inputs.forEach(i => { i.checked = !todas; });
        cambiarInstalaciones();
    }

    function actualizarBotonInstalaciones() {
        const inputs = [...document.querySelectorAll('#instalaciones-lista input')];
        const marcadas = inputs.filter(i => i.checked).length;
        const btn = document.getElementById('btn-todas-instalaciones');
        btn.disabled = inputs.length === 0;
        btn.textContent = inputs.length > 0 && marcadas === inputs.length ? 'Quitar todas' : '✓ Todas';
        document.getElementById('instalaciones-info').textContent = marcadas ? `${marcadas} de ${inputs.length} seleccionadas` : '';
    }

    // ====== Cargar actividades ======
    let actividadesPeticion = 0;
    async function cargarActividades() {
        const grid = document.getElementById('actividades-grid');
        const peticion = ++actividadesPeticion;
        grid.innerHTML = '<div class="empty-actividades"><p>Cargando actividades...</p></div>';

        try {
            // Una petición por instalación, en el orden de la lista
            const ids = State.instalaciones.map(i => i.id).filter(id => State.instalacionIds.has(id));
            const respuestas = await Promise.all(ids.map(id =>
                fetch(`api/informes/actividades.php?instalacion_id=${id}&edicion_id=${State.edicionId ?? ''}`).then(r => r.json())
            ));
            if (peticion !== actividadesPeticion) return;

            if (respuestas.every(d => d.success)) {
                State.actividades = respuestas.flatMap(d => d.data || []);
                // Se mantiene lo ya marcado de las instalaciones que siguen elegidas
                const disponibles = new Set(State.actividades.map(a => a.id));
                for (const id of [...State.selectedActividades]) {
                    if (!disponibles.has(id)) State.selectedActividades.delete(id);
                }
                renderActividades();
            } else {
                grid.innerHTML = '<div class="empty-actividades"><p>Error al cargar actividades</p></div>';
            }
        } catch (err) {
            if (peticion !== actividadesPeticion) return;
            console.error(err);
            grid.innerHTML = '<div class="empty-actividades"><p>Error de conexión</p></div>';
        }
    }

    // Actividades que pasan la búsqueda y los filtros
    function actividadesVisibles() {
        return State.actividades.filter(a => {
            // Filtro de búsqueda (también por instalación)
            if (State.busqueda) {
                const texto = `${a.nombre} ${a.grupo || ''} ${a.horario || ''} ${a.instalacion_nombre || ''}`.toLowerCase();
                if (!texto.includes(State.busqueda)) return false;
            }

            // Filtro de estado
            if (State.filtroActual === 'activas' && a.finalizada) return false;
            if (State.filtroActual === 'finalizadas' && !a.finalizada) return false;

            // Filtro de fechas de la actividad: debe terminar después de «desde» y empezar antes de «hasta»
            if (State.filtroFechaDesde && a.fecha_fin && a.fecha_fin < State.filtroFechaDesde) return false;
            if (State.filtroFechaHasta && a.fecha_inicio && a.fecha_inicio > State.filtroFechaHasta) return false;

            return true;
        });
    }

    // ====== Renderizar actividades ======
    function renderActividades() {
        const grid = document.getElementById('actividades-grid');
        const actividades = actividadesVisibles();
        const variasInstalaciones = State.instalacionIds.size > 1;

        if (actividades.length === 0) {
            grid.innerHTML = `
                <div class="empty-actividades">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <p>No se encontraron actividades</p>
                </div>
            `;
            return;
        }
        
        grid.innerHTML = actividades.map(a => {
            const isSelected = State.selectedActividades.has(a.id);
            const fechaInfo = formatFechaActividad(a);
            
            return `
                <div class="actividad-card ${isSelected ? 'selected' : ''} ${a.finalizada ? 'finalizada' : ''}" 
                     data-id="${a.id}" onclick="toggleActividad(${a.id})">
                    <div class="actividad-checkbox">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/>
                        </svg>
                    </div>
                    <div class="actividad-info">
                        ${variasInstalaciones ? `<div class="actividad-instalacion">${escapeHtml(a.instalacion_nombre)}</div>` : ''}
                        <div class="actividad-nombre">${escapeHtml(a.nombre)}${a.grupo ? ' <span style="color: var(--admin-primary); font-weight: 500;">(' + escapeHtml(a.grupo) + ')</span>' : ''}</div>
                        <div class="actividad-meta">
                            <span>📅 ${fechaInfo}</span>
                            <span>🕐 ${escapeHtml(a.horario || 'Sin horario')}</span>
                            <span class="actividad-badge ${a.finalizada ? 'badge-finalizada' : 'badge-activa'}">
                                ${a.finalizada ? 'Finalizada' : 'Activa'}
                            </span>
                        </div>
                    </div>
                </div>
            `;
        }).join('');
    }

    function formatFechaActividad(a) {
        const meses = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
        
        let inicio = '';
        let fin = '';
        
        if (a.fecha_inicio) {
            const d = new Date(a.fecha_inicio);
            inicio = `${meses[d.getMonth()]} ${d.getFullYear()}`;
        }
        
        if (a.fecha_fin) {
            const d = new Date(a.fecha_fin);
            fin = `${meses[d.getMonth()]} ${d.getFullYear()}`;
        }
        
        if (inicio && fin) {
            return `${inicio} - ${fin}`;
        } else if (inicio) {
            return `Desde ${inicio}`;
        }
        return 'Sin fechas';
    }

    // ====== Toggle actividad ======
    function toggleActividad(id) {
        if (State.selectedActividades.has(id)) {
            State.selectedActividades.delete(id);
        } else {
            if (State.selectedActividades.size >= MAX_ACTIVIDADES) {
                showNotification(`Máximo ${MAX_ACTIVIDADES} actividades`, 'warning');
                return;
            }
            State.selectedActividades.add(id);
        }
        
        // Actualizar UI de la card
        const card = document.querySelector(`.actividad-card[data-id="${id}"]`);
        if (card) {
            card.classList.toggle('selected', State.selectedActividades.has(id));
        }
        
        actualizarUI();
    }

    function limpiarSeleccion() {
        State.selectedActividades.clear();
        document.querySelectorAll('.actividad-card.selected').forEach(card => {
            card.classList.remove('selected');
        });
        actualizarUI();
    }

    // ====== Nuevas funciones de filtrado y selección ======
    
    // Limpiar filtros de fecha de actividades
    function limpiarFiltroFechas() {
        State.filtroFechaDesde = null;
        State.filtroFechaHasta = null;
        document.getElementById('filtro-fecha-desde').value = '';
        document.getElementById('filtro-fecha-hasta').value = '';
        renderActividades();
    }
    
    // Seleccionar todas las actividades visibles (respetando filtros y el límite)
    function seleccionarTodasVisibles() {
        const visibles = actividadesVisibles();

        let added = 0;
        for (const a of visibles) {
            if (State.selectedActividades.has(a.id)) continue;
            if (State.selectedActividades.size >= MAX_ACTIVIDADES) {
                showNotification(`Se han seleccionado ${MAX_ACTIVIDADES} actividades (máximo)`, 'warning');
                break;
            }
            if (!State.selectedActividades.has(a.id)) {
                State.selectedActividades.add(a.id);
                added++;
            }
        }
        
        renderActividades();
        actualizarUI();
        
        if (added > 0) {
            showNotification(`${added} actividad(es) añadidas a la selección`, 'success');
        }
    }
    
    // Usar todo el período de las actividades seleccionadas
    function usarPeriodoCompleto() {
        if (State.selectedActividades.size === 0) {
            showNotification('Primero selecciona al menos una actividad', 'warning');
            return;
        }
        
        // Encontrar la fecha más antigua de inicio y la más reciente de fin
        let fechaMinima = null;
        let fechaMaxima = null;
        
        for (const actId of State.selectedActividades) {
            const actividad = State.actividades.find(a => a.id === actId);
            if (!actividad) continue;
            
            if (actividad.fecha_inicio) {
                if (!fechaMinima || actividad.fecha_inicio < fechaMinima) {
                    fechaMinima = actividad.fecha_inicio;
                }
            }
            if (actividad.fecha_fin) {
                if (!fechaMaxima || actividad.fecha_fin > fechaMaxima) {
                    fechaMaxima = actividad.fecha_fin;
                }
            }
        }
        
        // Si no hay fechas definidas, usar un rango por defecto (último año)
        if (!fechaMinima) {
            const hace1Anio = new Date();
            hace1Anio.setFullYear(hace1Anio.getFullYear() - 1);
            fechaMinima = formatDateInput(hace1Anio);
        }
        if (!fechaMaxima) {
            fechaMaxima = formatDateInput(new Date());
        }
        
        // Establecer las fechas en los inputs
        document.getElementById('fecha-inicio').value = fechaMinima;
        document.getElementById('fecha-fin').value = fechaMaxima;
        
        validarFormulario();
        showNotification(`Período establecido: ${formatFechaDisplay(fechaMinima)} - ${formatFechaDisplay(fechaMaxima)}`, 'success');
    }
    
    // Formatear fecha para mostrar
    function formatFechaDisplay(fecha) {
        if (!fecha) return '';
        const d = new Date(fecha + 'T00:00:00');
        return d.toLocaleDateString('es-ES', { day: '2-digit', month: 'short', year: 'numeric' });
    }

    // ====== Actualizar UI ======
    function actualizarUI() {
        const count = State.selectedActividades.size;
        const counter = document.getElementById('seleccion-counter');
        const countEl = document.getElementById('count-selected');
        const stepFechas = document.getElementById('step-fechas');
        const periodoInfo = document.getElementById('periodo-info');
        
        // Mostrar/ocultar contador
        counter.style.display = count > 0 ? 'flex' : 'none';
        countEl.textContent = count;
        
        // Mostrar info del período disponible
        if (count > 0 && periodoInfo) {
            let fechaMin = null, fechaMax = null;
            for (const actId of State.selectedActividades) {
                const act = State.actividades.find(a => a.id === actId);
                if (act) {
                    if (act.fecha_inicio && (!fechaMin || act.fecha_inicio < fechaMin)) fechaMin = act.fecha_inicio;
                    if (act.fecha_fin && (!fechaMax || act.fecha_fin > fechaMax)) fechaMax = act.fecha_fin;
                }
            }
            if (fechaMin && fechaMax) {
                periodoInfo.textContent = `Período disponible: ${formatFechaDisplay(fechaMin)} → ${formatFechaDisplay(fechaMax)}`;
            } else {
                periodoInfo.textContent = 'Algunas actividades no tienen fechas definidas';
            }
        } else if (periodoInfo) {
            periodoInfo.textContent = '';
        }
        
        // Habilitar/deshabilitar paso de fechas
        if (count > 0) {
            stepFechas.classList.remove('step-disabled');
        } else {
            stepFechas.classList.add('step-disabled');
        }
        
        validarFormulario();
    }

    function validarFormulario() {
        const btn = document.getElementById('btn-generar');
        const fechaInicio = document.getElementById('fecha-inicio').value;
        const fechaFin = document.getElementById('fecha-fin').value;
        const tieneActividades = State.selectedActividades.size > 0;
        
        const valido = tieneActividades && fechaInicio && fechaFin && fechaInicio <= fechaFin;
        btn.disabled = !valido;
        document.getElementById('btn-resumen').disabled = !valido;
        programarResumen(valido);
    }

    // ====== Resumen de asistencia ======
    let resumenTimer = null;
    let resumenPeticion = 0;

    function resumenParams(formato) {
        const params = new URLSearchParams();
        for (const id of State.selectedActividades) params.append('actividad_ids[]', id);
        params.append('fecha_inicio', document.getElementById('fecha-inicio').value);
        params.append('fecha_fin', document.getElementById('fecha-fin').value);
        params.append('formato', formato);
        return params;
    }

    function programarResumen(valido) {
        const step = document.getElementById('step-resumen');
        const cont = document.getElementById('resumen-contenido');
        clearTimeout(resumenTimer);
        if (!valido) {
            resumenPeticion++;
            step.classList.add('step-disabled');
            cont.innerHTML = '<p class="resumen-vacio">Selecciona actividades y fechas para ver el resumen.</p>';
            return;
        }
        step.classList.remove('step-disabled');
        resumenTimer = setTimeout(cargarResumen, 350);
    }

    async function cargarResumen() {
        const cont = document.getElementById('resumen-contenido');
        const peticion = ++resumenPeticion;
        cont.innerHTML = '<p class="resumen-vacio">Calculando…</p>';
        try {
            const resp = await fetch('api/informes/resumen.php', { method: 'POST', body: resumenParams('json') });
            const data = await resp.json();
            if (peticion !== resumenPeticion) return;
            if (!data.success) {
                cont.innerHTML = `<p class="resumen-vacio">${escapeHtml(data.message || 'No se pudo calcular el resumen')}</p>`;
                return;
            }
            cont.innerHTML = pintarResumen(data);
        } catch (err) {
            if (peticion !== resumenPeticion) return;
            console.error(err);
            cont.innerHTML = '<p class="resumen-vacio">Error de conexión al calcular el resumen</p>';
        }
    }

    function fmtNum(n, dec = 1) {
        return n === null || n === undefined ? '—' : Number(n).toLocaleString('es-ES', { minimumFractionDigits: 0, maximumFractionDigits: dec });
    }
    function fmtPct(n) {
        return n === null || n === undefined ? '—' : (Number(n) * 100).toLocaleString('es-ES', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + ' %';
    }

    function pintarResumen(data) {
        const g = data.global;
        const asistencia = data.actividades.filter(a => a.tipo_control !== 'aforo');
        const aforo = data.actividades.filter(a => a.tipo_control === 'aforo');
        // Con varias instalaciones, cada actividad lleva debajo el nombre de la suya
        const variasInst = new Set(data.actividades.map(a => a.instalacion)).size > 1;
        const nombre = a => escapeHtml(a.nombre) + (variasInst ? `<span class="resumen-inst">${escapeHtml(a.instalacion)}</span>` : '');
        let html = '';
        if (asistencia.length) {
            html += `
                <div class="resumen-kpis">
                    <div class="resumen-kpi">
                        <div class="resumen-kpi-label">Media de asistentes</div>
                        <div class="resumen-kpi-value">${fmtNum(g.media)}</div>
                        <div class="resumen-kpi-help">por día con lista</div>
                    </div>
                    <div class="resumen-kpi">
                        <div class="resumen-kpi-label">% asistencia</div>
                        <div class="resumen-kpi-value">${fmtPct(g.pct_asistencia)}</div>
                        <div class="resumen-kpi-help">sobre los inscritos</div>
                    </div>
                    <div class="resumen-kpi">
                        <div class="resumen-kpi-label">% ocupación</div>
                        <div class="resumen-kpi-value">${fmtPct(g.pct_ocupacion)}</div>
                        <div class="resumen-kpi-help">inscritos sobre plazas</div>
                    </div>
                </div>`;
        }
        html += '<div class="resumen-tabla-wrap"><table class="resumen-tabla">';
        if (asistencia.length) {
            html += `<thead><tr><th>Actividad</th><th>Plazas máx.</th><th>Inscritos</th><th>Días con datos</th><th>Total asistentes</th><th>Media</th><th>% asistencia</th><th>% ocupación</th></tr></thead><tbody>`;
            for (const a of asistencia) {
                html += `<tr><td>${nombre(a)}</td><td>${a.plazas_max ?? '—'}</td><td>${fmtNum(a.inscritos_media)}</td><td>${a.dias}</td><td>${a.total}</td><td>${fmtNum(a.media)}</td><td>${fmtPct(a.pct_asistencia)}</td><td>${fmtPct(a.pct_ocupacion)}</td></tr>`;
            }
            html += '</tbody>';
        }
        if (aforo.length) {
            html += `<tbody><tr class="resumen-sub"><th colspan="8">Actividades de aforo</th></tr>
                <tr><th>Actividad</th><th>Plazas máx.</th><th></th><th>Días con datos</th><th>Total personas</th><th>Media por recuento</th><th></th><th>% ocupación</th></tr>`;
            for (const a of aforo) {
                html += `<tr><td>${nombre(a)}</td><td>${a.plazas_max ?? '—'}</td><td></td><td>${a.dias}</td><td>${a.total}</td><td>${fmtNum(a.media)}</td><td></td><td>${fmtPct(a.pct_ocupacion)}</td></tr>`;
            }
            html += '</tbody>';
        }
        html += '</table></div>';
        const notas = [];
        const sinPlazas = data.actividades.filter(a => !a.plazas_max).length;
        if (sinPlazas) notas.push(`${sinPlazas === 1 ? '1 actividad no tiene' : sinPlazas + ' actividades no tienen'} plazas máximas: su % ocupación sale vacío (se indican al editar la actividad).`);
        notas.push('Inscritos = media de inscritos en los días con lista. % asistencia = asistentes / inscritos de cada día. % ocupación = inscritos / plazas máximas (en aforo, media por recuento / aforo máximo).');
        html += notas.map(n => `<p class="resumen-nota">${escapeHtml(n)}</p>`).join('');
        return html;
    }

    // Pide un Excel al servidor y lo descarga. Devuelve true si ha ido bien.
    async function descargarExcel(url, params, nombrePorDefecto) {
        const resp = await fetch(url, { method: 'POST', body: params });
        if (!resp.ok) {
            showNotification((await resp.text()) || 'No se pudo generar el Excel', 'error');
            return false;
        }
        const blob = await resp.blob();
        const disp = resp.headers.get('Content-Disposition') || '';
        const nombre = (disp.match(/filename="([^"]+)"/) || [])[1] || nombrePorDefecto;
        const enlace = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = enlace;
        a.download = nombre;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(enlace), 1000);
        return true;
    }

    async function descargarResumen() {
        const btn = document.getElementById('btn-resumen');
        btn.disabled = true;
        try {
            if (await descargarExcel('api/informes/resumen.php', resumenParams('xlsx'), 'Resumen_asistencia.xlsx')) {
                showNotification('Resumen descargado', 'success');
            }
        } catch (err) {
            console.error(err);
            showNotification('Error al generar el resumen', 'error');
        } finally {
            validarFormulario();
        }
    }

    // ====== Generar informes: un solo Excel con las listas de todas las actividades ======
    async function generarInformes() {
        if (State.selectedActividades.size === 0) {
            showNotification('Selecciona al menos una actividad', 'error');
            return;
        }
        
        const btn = document.getElementById('btn-generar');
        const textoBoton = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = `
            <svg class="loading-spinner" width="20" height="20" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2" fill="none" stroke-dasharray="60" stroke-dashoffset="60"/>
            </svg>
            Generando...
        `;
        
        try {
            const params = resumenParams('xlsx');
            if (await descargarExcel('api/informes/generar.php', params, 'Asistencias.xlsx')) {
                const n = State.selectedActividades.size;
                showNotification(n === 1 ? 'Informe descargado' : `Informe de ${n} actividades descargado`, 'success');
            }
        } catch (err) {
            console.error(err);
            showNotification('Error al generar el informe', 'error');
        } finally {
            btn.innerHTML = textoBoton;
            validarFormulario();
        }
    }

    // ====== Utilidades ======
    function escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function showNotification(message, type = 'info') {
        const notification = document.getElementById('notification');
        if (!notification) return;
        
        notification.textContent = message;
        notification.className = `notification ${type} show`;
        
        setTimeout(() => {
            notification.classList.remove('show');
        }, 4000);
    }

    function setupDropdowns() {
        const profileBtn = document.getElementById('profile-dropdown-btn');
        const profileDropdown = document.getElementById('profile-dropdown');
        
        if (profileBtn && profileDropdown) {
            profileBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                profileDropdown.classList.toggle('show');
            });
            
            document.addEventListener('click', () => {
                profileDropdown.classList.remove('show');
            });
        }
    }
    </script>
</body>
</html>
