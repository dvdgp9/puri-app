<?php
/**
 * Página de detalle de centro
 */
require_once 'auth_middleware.php';
require_once '../config/config.php';
require_once '../includes/ediciones.php';

// Obtener ID del centro
$centro_id = intval($_GET['id'] ?? 0);

if ($centro_id <= 0) {
    header("Location: dashboard.php");
    exit;
}

// Verificar que el centro existe y el admin tiene acceso
try {
    $admin_info = getAdminInfo();
    
    // Query base para obtener datos del centro
    $query = "SELECT id, nombre, direccion, listas_espera_activas FROM centros WHERE id = ?";
    $params = [$centro_id];
    
    // Si no es superadmin, verificar asignación
    if ($admin_info['role'] !== 'superadmin') {
        $query .= " AND id IN (SELECT centro_id FROM admin_asignaciones WHERE admin_id = ?)";
        $params[] = $admin_info['id'];
    }
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $centro = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$centro) {
        header("Location: dashboard.php?error=centro_no_encontrado");
        exit;
    }
    $editions = editionList($pdo, $centro_id);
    $editionId = editionResolve($pdo, $centro_id, $_GET['edicion_id'] ?? null);
    
} catch (Exception $e) {
    error_log("Error en center.php: " . $e->getMessage());
    header("Location: dashboard.php?error=error_sistema");
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($centro['nombre']) ?> - Sistema Puri</title>
    <link rel="stylesheet" href="assets/css/admin.css">
    <link href="https://fonts.googleapis.com/css2?family=GeistSans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
    <!-- Header igual que dashboard -->
    <header class="admin-header">
        <div class="logo-section">
            <div class="logo">P</div>
            <div class="title">Puri: Gestión de centros deportivos</div>
        </div>
        <div class="actions">
            <a href="informes.php" class="btn btn-secondary">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="16" height="16">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17h6l3 3v-3h2V9h-2M4 4h11v8H9l-3 3v-3H4V4z"/>
                </svg>
                Informes
            </a>
            <button class="btn btn-secondary" onclick="openModal('createInstallationModal')">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="16" height="16">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                </svg>
                Nueva Instalación
            </button>
            <div class="dropdown">
                <button class="btn btn-secondary" id="profile-dropdown-btn">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="16" height="16">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                    </svg>
                    <?= htmlspecialchars($_SESSION['admin_username']) ?>
                </button>
                <div class="dropdown-content" id="profile-dropdown">
                    <a href="account.php" class="dropdown-item">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="16" height="16">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756.426-1.756 2.924 0 3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        Mi Cuenta
                    </a>
                    <a href="../guia.php" class="dropdown-item">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="16" height="16">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                        </svg>
                        Guía de uso
                    </a>
                    <a href="logout.php" class="dropdown-item">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="16" height="16">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                        </svg>
                        Cerrar sesión
                    </a>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="admin-content">
        <!-- Breadcrumbs -->
        <nav class="breadcrumbs">
            <a href="dashboard.php">Escritorio</a>
            <span class="breadcrumb-separator">/</span>
            <span class="breadcrumb-current"><?= htmlspecialchars($centro['nombre']) ?></span>
        </nav>
        
        <!-- Center Header -->
        <div class="center-header-section">
            <div class="center-header-left">
                <button onclick="goBack()" class="btn btn-secondary">
                    <svg width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                        <path fill-rule="evenodd" d="M15 8a.5.5 0 0 0-.5-.5H2.707l3.147-3.146a.5.5 0 1 0-.708-.708l-4 4a.5.5 0 0 0 0 .708l4 4a.5.5 0 0 0 .708-.708L2.707 8.5H14.5A.5.5 0 0 0 15 8z"/>
                    </svg>
                    Volver
                </button>
            </div>
            <div class="center-header-center">
                <h1 class="center-title"><?= htmlspecialchars($centro['nombre']) ?></h1>
                <p class="center-address">
                    <svg width="14" height="14" fill="currentColor" viewBox="0 0 16 16">
                        <path d="M8 16s6-5.686 6-10A6 6 0 0 0 2 6c0 4.314 6 10 6 10zm0-7a3 3 0 1 1 0-6 3 3 0 0 1 0 6z"/>
                    </svg>
                    <?= htmlspecialchars($centro['direccion'] ?: 'Sin dirección') ?>
                </p>
            </div>
            <div class="center-header-right">
                <?php if ((int) $centro['listas_espera_activas'] === 1): ?>
                <button type="button" class="btn btn-secondary" onclick="openWaitlists()">Listas de espera</button>
                <?php endif; ?>
                <a class="btn btn-secondary" href="dashboard.php?importar_programa=1&amp;centro_id=<?= (int) $centro_id ?>">Cargar datos</a>
                <button onclick="editCenter(<?= $centro['id'] ?>)" class="btn btn-primary">
                    <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 16 16">
                        <path d="M12.146.146a.5.5 0 0 1 .708 0l3 3a.5.5 0 0 1 0 .708L10.5 8.207l-3-3L12.146.146zM11.207 9l-3-3L2.5 11.707V14.5h2.793L11.207 9z"/>
                    </svg>
                    Editar
                </button>
            </div>
        </div>

        <?= editionSelector($editions, $editionId) ?>
        <!-- Stats Grid - copiado exacto del dashboard -->
        <div class="stats-grid" id="stats-grid">
            <div class="loading-card">Cargando estadísticas...</div>
        </div>

        <!-- Panel de Instalaciones - copiado del dashboard -->
        <div class="centers-panel">
            <div class="centers-header">
                <h2 class="centers-title">Instalaciones</h2>
                <div class="centers-actions">
                    <input type="text" id="search-installations" class="search-input" placeholder="Buscar instalaciones...">
                    <select id="sort-installations" class="sort-select">
                        <option value="nombre">Ordenar A-Z</option>
                        <option value="-nombre">Ordenar Z-A</option>
                    </select>
                    <button class="btn btn-primary" onclick="showCreateInstallationModal()">
                        + Nueva Instalación
                    </button>
                </div>
            </div>
            <div class="centers-content">
                <div id="installations-list" class="centers-list">
                    <!-- Las instalaciones se cargarán aquí dinámicamente -->
                </div>
            </div>
        </div>
    </main>

    

    <!-- Modal para crear instalación -->
    <div id="createInstallationModal" class="modal-overlay" aria-hidden="true">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="createInstallationTitle">
            <div class="modal-header">
                <h3 class="modal-title" id="createInstallationTitle">Nueva Instalación</h3>
                <button class="modal-close" onclick="closeModal('createInstallationModal')" aria-label="Cerrar modal">&times;</button>
            </div>
            <div class="modal-body">
                <form id="createInstallationForm">
                    <div class="form-group">
                        <label for="installationName">Nombre de la Instalación *</label>
                        <input type="text" id="installationName" name="nombre" required 
                               placeholder="Ejemplo: Piscina Olímpica, Cancha de Baloncesto">
                        <span class="field-error" id="installationName-error"></span>
                    </div>
                    <input type="hidden" name="centro_id" value="<?= $centro['id'] ?>">
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('createInstallationModal')">Cancelar</button>
                <button type="submit" form="createInstallationForm" class="btn btn-primary">Crear Instalación</button>
            </div>
        </div>
    </div>

    <!-- Modal para editar instalación -->
    <div id="editInstallationModal" class="modal-overlay" aria-hidden="true">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="editInstallationTitle">
            <div class="modal-header">
                <h3 class="modal-title" id="editInstallationTitle">Editar Instalación</h3>
                <button class="modal-close" onclick="closeModal('editInstallationModal')" aria-label="Cerrar modal">&times;</button>
            </div>
            <div class="modal-body">
                <form id="editInstallationForm">
                    <input type="hidden" id="editInstallationId" name="id" />
                    <div class="form-group">
                        <label for="editInstallationName">Nombre de la Instalación *</label>
                        <input type="text" id="editInstallationName" name="nombre" required placeholder="Nombre de la instalación">
                        <span class="field-error" id="editInstallationName-error"></span>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editInstallationModal')">Cancelar</button>
                <button type="submit" form="editInstallationForm" class="btn btn-primary">Guardar cambios</button>
            </div>
        </div>
    </div>


    <!-- Modal Editar Centro -->
    <div class="modal-overlay" id="editCenterModal">
        <div class="modal">
            <div class="modal-header">
                <h2 class="modal-title">Editar Centro</h2>
                <button class="modal-close" onclick="closeEditCenterModal()">&times;</button>
            </div>
            <form id="editCenterForm">
                <input type="hidden" id="editCenterId" name="id" value="<?= (int)$centro['id'] ?>">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label" for="editCenterName">Nombre del Centro</label>
                        <input type="text" id="editCenterName" name="nombre" class="form-input" required>
                        <div class="form-error" id="editCenterName-error"></div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="editCenterAddress">Dirección</label>
                        <input type="text" id="editCenterAddress" name="direccion" class="form-input">
                        <div class="form-error" id="editCenterAddress-error"></div>
                    </div>
                    <?php if ($admin_info['role'] === 'superadmin'): ?>
                    <div class="form-group">
                        <label class="checkbox-inline"><input type="checkbox" id="editCenterWaitlists" <?= (int) $centro['listas_espera_activas'] === 1 ? 'checked' : '' ?>> Listas de espera activadas</label>
                        <p class="form-hint">Solo los centros activados ven el botón «Listas de espera». Lo cambian los superadmins.</p>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeEditCenterModal()">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="saveEditCenterBtn">
                        <span class="btn-text">Guardar cambios</span>
                        <span class="btn-loading">
                            <svg class="loading-spinner" width="16" height="16" viewBox="0 0 24 24">
                                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2" fill="none" stroke-dasharray="60" stroke-dashoffset="60"/>
                            </svg>
                        </span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Listas de espera: compartidas por los coordinadores del centro -->
    <div id="waitlistModal" class="modal-overlay" aria-hidden="true">
        <div class="modal modal-xlarge waitlist-modal" role="dialog" aria-modal="true" aria-labelledby="waitlistTitle">
            <div class="modal-header">
                <h3 class="modal-title" id="waitlistTitle">Listas de espera</h3>
                <button class="modal-close" onclick="closeWaitlistModal('waitlistModal')" aria-label="Cerrar modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="waitlist-toolbar">
                    <select id="waitlistSelect" class="form-input" aria-label="Lista de espera"></select>
                    <button type="button" class="btn btn-primary btn-sm" onclick="openWaitlistForm()">+ Nueva lista</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-needs-list onclick="openWaitlistForm(Waitlist.listId)">Editar / mover</button>
                    <button type="button" class="btn btn-secondary btn-sm waitlist-danger" data-needs-list onclick="deleteWaitlist()">Eliminar lista</button>
                </div>
                <p class="waitlist-activities" id="waitlistActivities"></p>
                <div class="waitlist-people-actions">
                    <button type="button" class="btn btn-primary btn-sm" data-needs-list onclick="openWaitlistPerson()">+ Añadir persona</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-needs-list onclick="openWaitlistImport()">Cargar personas</button>
                </div>
                <div class="waitlist-filters" id="waitlistFilters" role="group" aria-label="Filtrar por estado"></div>
                <input type="search" id="waitlistSearch" class="form-input waitlist-search" placeholder="Buscar por nombre, tutor, instalación o teléfono...">
                <div class="table-container">
                    <table class="data-table waitlist-table">
                        <colgroup>
                            <col class="waitlist-col-order">
                            <col class="waitlist-col-stamp">
                            <col class="waitlist-col-name">
                            <col class="waitlist-col-installation">
                            <col class="waitlist-col-contact">
                            <col class="waitlist-col-state">
                            <col class="waitlist-col-comment">
                            <col class="waitlist-col-actions">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Nº</th>
                                <th>Fecha y hora de inscripción</th>
                                <th>Nombre</th>
                                <th>Instalación</th>
                                <th>Contacto</th>
                                <th>Estado</th>
                                <th>Último comentario</th>
                                <th><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody id="waitlistRows"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div id="waitlistFormModal" class="modal-overlay" aria-hidden="true">
        <div class="modal modal-large" role="dialog" aria-modal="true" aria-labelledby="waitlistFormTitle">
            <div class="modal-header">
                <h3 class="modal-title" id="waitlistFormTitle">Nueva lista de espera</h3>
                <button class="modal-close" onclick="closeWaitlistModal('waitlistFormModal')" aria-label="Cerrar modal">&times;</button>
            </div>
            <div class="modal-body">
                <form id="waitlistForm">
                    <input type="hidden" id="waitlistFormId">
                    <div class="form-group">
                        <label for="waitlistFormName">Nombre de la lista *</label>
                        <input type="text" id="waitlistFormName" maxlength="150" required placeholder="Ejemplo: Natación infantil">
                    </div>
                    <div class="form-group">
                        <label>Actividades a las que aplica *</label>
                        <p class="form-hint" id="waitlistFormHint">Marca las actividades. Para mover la lista a otro curso, desmarca las antiguas y marca las nuevas: las personas se conservan.</p>
                        <div class="waitlist-activity-picker" id="waitlistActivityPicker"></div>
                    </div>
                    <div class="roster-preview-warning" id="waitlistFormWarning" hidden></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeWaitlistModal('waitlistFormModal')">Cancelar</button>
                <button type="submit" form="waitlistForm" class="btn btn-primary" id="waitlistFormSubmit">Crear lista</button>
            </div>
        </div>
    </div>

    <div id="waitlistImportModal" class="modal-overlay" aria-hidden="true">
        <div class="modal modal-xlarge waitlist-import-modal" role="dialog" aria-modal="true" aria-labelledby="waitlistImportTitle">
            <div class="modal-header">
                <h3 class="modal-title" id="waitlistImportTitle">Cargar personas</h3>
                <button class="modal-close" onclick="closeWaitlistModal('waitlistImportModal')" aria-label="Cerrar modal">&times;</button>
            </div>
            <div class="modal-body">
                <p class="form-hint">Carga la hoja de respuestas del formulario o escribe las personas en la tabla. Se reconocen las columnas Fecha y hora de inscripción (o Marca temporal), Nombre, Apellidos, Fecha de nacimiento, Padre/madre/tutor, Instalación (o Piscina), Teléfono y Email. Ninguna es obligatoria, pero cada fila necesita al menos nombre, apellidos, teléfono o email. Si vuelves a cargar la hoja entera, las solicitudes que ya están no se repiten.</p>
                <div class="waitlist-import-actions">
                    <label class="btn btn-secondary file-upload-btn">Seleccionar Excel o CSV
                        <input type="file" id="waitlistImportFile" accept=".xlsx,.csv" hidden>
                    </label>
                    <span id="waitlistImportFileStatus" role="status"></span>
                    <select id="waitlistImportSheet" class="form-input" aria-label="Hoja del listado" hidden></select>
                </div>
                <details class="waitlist-import-manual" id="waitlistImportManual">
                    <summary>Pegar o corregir datos manualmente</summary>
                    <p class="form-hint">Puedes escribir en cualquier celda o pegar filas copiadas de Excel o de Google Sheets (con o sin la fila de cabecera). Fechas como 03/11/2026 9:05.</p>
                    <div class="table-wrapper bulk-table-wrapper waitlist-import-table-wrapper">
                        <table class="editable-table" id="waitlistImportTable">
                            <thead>
                                <tr>
                                    <th>Fecha y hora de inscripción</th>
                                    <th>Nombre</th>
                                    <th>Apellidos</th>
                                    <th>F. nacimiento</th>
                                    <th>Padre/madre/tutor</th>
                                    <th>Instalación</th>
                                    <th>Teléfono</th>
                                    <th>Email</th>
                                    <th><span class="sr-only">Quitar fila</span></th>
                                </tr>
                            </thead>
                            <tbody id="waitlistImportBody"></tbody>
                        </table>
                    </div>
                    <div class="waitlist-import-table-actions">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="addWaitlistImportRow()">+ Añadir fila</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="clearWaitlistImportTable()">Limpiar tabla</button>
                        <span id="waitlistImportRowCount">0 filas con datos</span>
                    </div>
                </details>
                <div class="form-error" id="waitlistImportError" role="alert"></div>
                <div id="waitlistImportPreview" class="waitlist-import-preview" hidden></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeWaitlistModal('waitlistImportModal')">Cancelar</button>
                <button type="button" class="btn btn-primary" id="waitlistImportCheck" onclick="previewWaitlistImport()">Revisar</button>
                <button type="button" class="btn btn-primary" id="waitlistImportConfirm" onclick="confirmWaitlistImport()" hidden>Añadir a la lista</button>
            </div>
        </div>
    </div>

    <div id="waitlistPersonModal" class="modal-overlay" aria-hidden="true">
        <div class="modal modal-medium" role="dialog" aria-modal="true" aria-labelledby="waitlistPersonTitle">
            <div class="modal-header">
                <h3 class="modal-title" id="waitlistPersonTitle">Añadir persona</h3>
                <button class="modal-close" onclick="closeWaitlistModal('waitlistPersonModal')" aria-label="Cerrar modal">&times;</button>
            </div>
            <div class="modal-body">
                <p class="waitlist-person-places" id="waitlistPersonPlaces" hidden></p>
                <form id="waitlistPersonForm">
                    <p class="form-hint">Ningún dato es obligatorio, pero rellena al menos el nombre, los apellidos, el teléfono o el email.</p>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="waitlistPersonStamp">Fecha y hora de inscripción</label>
                            <input type="datetime-local" id="waitlistPersonStamp" step="1">
                        </div>
                        <div class="form-group">
                            <label for="waitlistPersonBirth">Fecha de nacimiento</label>
                            <input type="date" id="waitlistPersonBirth">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="waitlistPersonName">Nombre</label>
                            <input type="text" id="waitlistPersonName" maxlength="100">
                        </div>
                        <div class="form-group">
                            <label for="waitlistPersonSurname">Apellidos</label>
                            <input type="text" id="waitlistPersonSurname" maxlength="150">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="waitlistPersonTutor">Padre/madre/tutor</label>
                            <input type="text" id="waitlistPersonTutor" maxlength="200">
                        </div>
                        <div class="form-group">
                            <label for="waitlistPersonInstallation">Instalación</label>
                            <input type="text" id="waitlistPersonInstallation" maxlength="150">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="waitlistPersonPhone">Teléfono</label>
                            <input type="text" id="waitlistPersonPhone" maxlength="50">
                        </div>
                        <div class="form-group">
                            <label for="waitlistPersonEmail">Email</label>
                            <input type="email" id="waitlistPersonEmail" maxlength="150">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="waitlistPersonState">Estado</label>
                        <select id="waitlistPersonState"></select>
                    </div>
                    <div class="form-group">
                        <label for="waitlistPersonComment">Añadir comentario</label>
                        <textarea id="waitlistPersonComment" rows="3" placeholder="Ejemplo: Se ha llamado y no contesta"></textarea>
                    </div>
                </form>
                <div id="waitlistPersonHistoryBlock">
                    <h4 class="waitlist-history-title">Historial</h4>
                    <ul class="waitlist-history" id="waitlistPersonHistory"></ul>
                </div>
            </div>
            <div class="modal-footer waitlist-person-footer">
                <button type="button" class="btn btn-secondary waitlist-danger" data-existing-person onclick="removeWaitlistPerson()">Quitar de la lista</button>
                <span class="waitlist-footer-spacer"></span>
                <button type="button" class="btn btn-secondary" data-existing-person onclick="openWaitlistAssign(Waitlist.personId)">Asignar plaza</button>
                <button type="submit" form="waitlistPersonForm" class="btn btn-primary" id="waitlistPersonSubmit">Guardar</button>
            </div>
        </div>
    </div>

    <div id="waitlistAssignModal" class="modal-overlay" aria-hidden="true">
        <div class="modal modal-medium" role="dialog" aria-modal="true" aria-labelledby="waitlistAssignTitle">
            <div class="modal-header">
                <h3 class="modal-title" id="waitlistAssignTitle">Asignar plaza</h3>
                <button class="modal-close" onclick="closeWaitlistModal('waitlistAssignModal')" aria-label="Cerrar modal">&times;</button>
            </div>
            <div class="modal-body">
                <p class="form-hint" id="waitlistAssignIntro"></p>
                <div class="waitlist-activity-picker" id="waitlistAssignActivities"></div>
                <div class="form-group">
                    <label for="waitlistAssignComment">Comentario (opcional)</label>
                    <textarea id="waitlistAssignComment" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeWaitlistModal('waitlistAssignModal')">Cancelar</button>
                <button type="button" class="btn btn-primary" id="waitlistAssignSubmit" onclick="submitWaitlistAssign()">Inscribir</button>
            </div>
        </div>
    </div>

    <script>
        // Pasar info de rol al JS
        window.AdminRole = '<?= $admin_info['role'] ?>';
        window.isSuperAdmin = <?= $admin_info['role'] === 'superadmin' ? 'true' : 'false' ?>;
    </script>
    <?= editionContextHtml($centro_id, $editionId, '../') ?>
    <script src="assets/js/center.js?v=<?= filemtime(__DIR__ . '/assets/js/center.js') ?>"></script>
    <script src="assets/js/waitlist.js?v=<?= filemtime(__DIR__ . '/assets/js/waitlist.js') ?>"></script>
</body>
</html>
