/**
 * JavaScript para la página de detalle de instalación
 * Espejo de center.js pero para actividades
 */

const Installation = {
  id: null,
  activities: [],
  stats: null
};

// Init
document.addEventListener('DOMContentLoaded', () => {
  Installation.id = (window.__INSTALLATION_CTX__ && window.__INSTALLATION_CTX__.id) ? Number(window.__INSTALLATION_CTX__.id) : null;
  if (!Installation.id) {
    window.location.href = 'dashboard.php';
    return;
  }

  loadInstallationStats();
  loadActivities();

  setupSearch();
  setupCreateActivityForm();
  setupEditActivityForm();

  // Header edit (instalación)
  const headerForm = document.getElementById('editInstallationHeaderForm');
  if (headerForm) headerForm.addEventListener('submit', handleEditInstallationHeaderSubmit);

  // Header profile dropdown toggle
  const profileBtn = document.getElementById('profile-dropdown-btn');
  const profileDropdown = document.getElementById('profile-dropdown');
  if (profileBtn && profileDropdown) {
    profileBtn.addEventListener('click', function(e){
      e.stopPropagation();
      profileDropdown.classList.toggle('active');
    });
    document.addEventListener('click', function(){
      profileDropdown.classList.remove('active');
    });
  }
});

// Stats
async function loadInstallationStats() {
  try {
    const resp = await fetch(`api/stats/installation.php?id=${Installation.id}${ProgramEdition.query()}`);
    const data = await resp.json();
    if (data.success) {
      Installation.stats = data.data;
      renderStats();
    } else {
      throw new Error(data.error || 'Error cargando estadísticas');
    }
  } catch (e) {
    console.error(e);
    showStatsError();
  }
}

function renderStats() {
  const statsGrid = document.getElementById('stats-grid');
  if (!statsGrid || !Installation.stats) return;
  const s = Installation.stats;
  statsGrid.innerHTML = `
    <div class="stat-card">
      <div class="stat-header">
        <div class="stat-title">Actividades</div>
        <svg class="stat-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
      </div>
      <div class="stat-value">${s.actividades_activas || 0}</div>
      <div class="stat-change">Activas • ${s.actividades_programadas || 0} programadas</div>
    </div>
    <div class="stat-card">
      <div class="stat-header">
        <div class="stat-title">Participantes</div>
        <svg class="stat-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
        </svg>
      </div>
      <div class="stat-value">${s.total_participantes || 0}</div>
      <div class="stat-change">Acumulado</div>
    </div>
    <div class="stat-card">
      <div class="stat-header">
        <div class="stat-title">Próximas</div>
        <svg class="stat-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
        </svg>
      </div>
      <div class="stat-value">${s.actividades_programadas || 0}</div>
      <div class="stat-change">Próximas a iniciar</div>
    </div>
  `;
}

function showStatsError() {
  const statsGrid = document.getElementById('stats-grid');
  if (statsGrid) {
    statsGrid.innerHTML = `
      <div class="error-card">
        <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        Error cargando estadísticas
      </div>`;
  }
}

// Activities
async function loadActivities() {
  try {
    const resp = await fetch(`api/actividades/list_by_installation.php?instalacion_id=${Installation.id}${ProgramEdition.query()}`);
    const data = await resp.json();
    if (data.success) {
      Installation.activities = data.actividades || [];
      renderActivities();
    } else {
      throw new Error(data.message || 'Error cargando actividades');
    }
  } catch (e) {
    console.error(e);
    showActivitiesError();
  }
}

function renderActivities() {
  const container = document.getElementById('activities-list');
  if (!container) return;
  if (!Installation.activities || Installation.activities.length === 0) {
    container.innerHTML = `
      <div class="empty-state">
        <svg width="48" height="48" fill="currentColor" viewBox="0 0 16 16">
          <path d="M14 4.5V14a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V4.5l5.5-3a2 2 0 0 1 2 0l5.5 3z"/>
        </svg>
        <h3>No hay actividades</h3>
        <p>Crea la primera actividad para esta instalación</p>
        <button class="btn btn-primary" onclick="showCreateActivityModal()">+ Nueva Actividad</button>
      </div>`;
    return;
  }

  const renderItem = a => `
    <div class="center-item" onclick="goToActivity(${a.id})" style="cursor: pointer;">
      <div class="center-main">
        <div class="center-header">
          <h3 class="center-name">${escapeHtml(decodeHtml(a.nombre || ''))}${a.grupo ? ' (' + escapeHtml(a.grupo) + ')' : ''}${a.tipo_control === 'aforo' ? ' <span class="tipo-badge aforo">Aforo</span>' : ''}</h3>
        </div>
        <div class="center-details">
          <span class="center-stat">
            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            ${escapeHtml(a.dias_semana || '-')}
          </span>
          <span class="center-stat">
            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            ${a.hora_inicio ? a.hora_inicio.substring(0,5) : '--:--'} - ${a.hora_fin ? a.hora_fin.substring(0,5) : '--:--'}
          </span>
          <span class="center-stat">
            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            ${(() => { const s = a.fecha_inicio ? formatDate(a.fecha_inicio) : ''; const e = a.fecha_fin ? formatDate(a.fecha_fin) : ''; return s && e ? `${s} → ${e}` : (s || '-'); })()}
          </span>
          <span class="center-stat">
            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
            </svg>
            ${a.tipo_control === 'aforo'
              ? (a.plazas_max ? 'Aforo máx. ' + Number(a.plazas_max) : '0')
              : (Number(a.participantes_count) || 0) + (a.plazas_max ? ' / ' + Number(a.plazas_max) + ' plazas' : '')}
          </span>
          <span class="center-stat" title="Días con paso de lista en los últimos 28 días">
            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
            </svg>
            ${(Number(a.dias_con_lista_28d) || 0)} listas (28d)
          </span>
        </div>
      </div>
      <div class="center-actions">
        <div class="dropdown" onclick="event.stopPropagation();">
          <button class="more-btn" onclick="toggleActivityDropdown(event, ${a.id}); return false;">
            <svg width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path d="M3 9.5a1.5 1.5 0 1 1 0-3 1.5 1.5 0 1 1 0 3zm5 0a1.5 1.5 0 1 1 0-3 1.5 1.5 0 1 1 0 3zm5 0a1.5 1.5 0 1 1 0-3 1.5 1.5 0 1 1 0 3z"/>
            </svg>
          </button>
          <div class="dropdown-menu" id="activity-dropdown-${a.id}" onclick="event.stopPropagation();">
            <a href="#" onclick="event.preventDefault(); editActivity(${a.id});">Editar</a>
            ${window.isSuperAdmin ? `<a href="#" class="dropdown-item-danger" onclick="event.preventDefault(); deleteActivity(${a.id}, '${escapeHtml(a.nombre || '')}');">Eliminar</a>` : ''}
          </div>
        </div>
      </div>
    </div>
  `;

  const descending = document.getElementById('sort-activities')?.value === '-nombre';
  const sorted = Installation.activities.slice().sort((a, b) => {
    const order = String(a.nombre || '').localeCompare(String(b.nombre || ''), 'es');
    return descending ? -order : order;
  });
  const now = new Date();
  const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
  const current = sorted.filter(a => !a.fecha_fin || String(a.fecha_fin).substring(0, 10) >= today);
  const finished = sorted.filter(a => a.fecha_fin && String(a.fecha_fin).substring(0, 10) < today);
  container.innerHTML = `
    <section class="activities-status-section"><h3>En curso y programadas (${current.length})</h3>${current.map(renderItem).join('') || '<p>No hay actividades en este apartado.</p>'}</section>
    <section class="activities-status-section"><h3>Finalizadas (${finished.length})</h3>${finished.map(renderItem).join('') || '<p>No hay actividades finalizadas.</p>'}</section>`;
  filterActivities();
}

function showActivitiesError() {
  const container = document.getElementById('activities-list');
  if (container) {
    container.innerHTML = `
      <div class="error-state">
        <p>Error cargando actividades</p>
        <button class="btn btn-secondary" onclick="loadActivities()">Reintentar</button>
      </div>`;
  }
}

// Search/sort
function setupSearch() {
  const search = document.getElementById('search-activities');
  if (search) search.addEventListener('input', filterActivities);
  const sort = document.getElementById('sort-activities');
  if (sort) sort.addEventListener('change', sortActivities);
}

function filterActivities() {
  const searchTerm = (document.getElementById('search-activities').value || '').toLowerCase();
  document.querySelectorAll('#activities-list .center-item').forEach(item => {
    const name = item.querySelector('.center-name').textContent.toLowerCase();
    item.style.display = name.includes(searchTerm) ? 'flex' : 'none';
  });
}

function sortActivities() {
  renderActivities();
}

// Forms
function setupCreateActivityForm() {
  const form = document.getElementById('createActivityForm');
  if (!form) return;
  form.addEventListener('submit', handleCreateActivity);
}

function setupEditActivityForm() {
  const form = document.getElementById('editActivityForm');
  if (!form) return;
  form.addEventListener('submit', handleEditActivity);
}

async function handleCreateActivity(e) {
  e.preventDefault();
  const form = e.target;
  const nombre = (form.querySelector('#activityName').value || '').trim();
  const grupo = (form.querySelector('#activityGroup').value || '').trim() || null;
  const tipo_control = form.querySelector('#activityTipoControl')?.value || 'asistencia';
  // recoger días de checkboxes
  const dias_semana = Array.from(form.querySelectorAll('input[name="dias_semana[]"]:checked')).map(el => el.value);
  const hora_inicio = form.querySelector('#activityStart').value || '';
  const hora_fin = form.querySelector('#activityEnd').value || '';
  const fecha_inicio = form.querySelector('#activityDateStart').value || new Date().toISOString().slice(0,10);
  const fecha_fin = form.querySelector('#activityDateEnd').value || null;
  const plazas_max = (form.querySelector('#activityPlazas')?.value || '').trim() || null;
  const err = document.getElementById('activityName-error');
  const errDays = document.getElementById('dias_semana-error');
  if (err) err.textContent = '';
  if (errDays) errDays.textContent = '';
  if (!nombre) {
    if (err) err.textContent = 'El nombre es obligatorio';
    return;
  }
  if (!dias_semana.length) {
    if (errDays) errDays.textContent = 'Selecciona al menos un día';
    return;
  }
  if (!fecha_inicio) {
    showNotification('La fecha de inicio es obligatoria', 'error');
    return;
  }
  try {
    const resp = await fetch('api/actividades/create.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ nombre, grupo, tipo_control, plazas_max, dias_semana, hora_inicio, hora_fin, fecha_inicio, fecha_fin, edicion_id: ProgramEdition.id, instalacion_id: Installation.id })
    });
    const result = await resp.json();
    if (result.success) {
      closeModal('createActivityModal');
      await loadActivities();
      await loadInstallationStats();
      showNotification('Actividad creada', 'success');
    } else {
      showNotification(result.message || 'No se pudo crear la actividad', 'error');
    }
  } catch (e) {
    console.error(e);
    showNotification('Error creando la actividad', 'error');
  }
}

function editActivity(id) {
  const a = (Installation.activities || []).find(x => x.id === id);
  if (!a) return;
  document.getElementById('editActivityId').value = id;
  document.getElementById('editActivityName').value = decodeHtml(a.nombre || '');
  document.getElementById('editActivityGroup').value = a.grupo || '';
  // set tipo_control
  const tipoSelect = document.getElementById('editActivityTipoControl');
  if (tipoSelect) tipoSelect.value = a.tipo_control || 'asistencia';
  const plazasInput = document.getElementById('editActivityPlazas');
  if (plazasInput) plazasInput.value = a.plazas_max ?? '';
  // set checkboxes for days
  const diasArr = (a.dias_semana || '').split(',').map(s => s.trim()).filter(Boolean);
  document.querySelectorAll('input[name="edit_dias_semana[]"]').forEach(cb => {
    cb.checked = diasArr.includes(cb.value);
  });
  document.getElementById('editActivityStart').value = a.hora_inicio || '';
  document.getElementById('editActivityEnd').value = a.hora_fin || '';
  // fechas
  if (document.getElementById('editActivityDateStart')) {
    document.getElementById('editActivityDateStart').value = (a.fecha_inicio || '').substring(0,10);
  }
  if (document.getElementById('editActivityDateEnd')) {
    document.getElementById('editActivityDateEnd').value = a.fecha_fin ? String(a.fecha_fin).substring(0,10) : '';
  }
  // cerrar el dropdown de esta actividad si está abierto
  const menu = document.getElementById(`activity-dropdown-${id}`);
  if (menu) {
    menu.classList.remove('show', 'open', 'dropup');
    menu.style.top = '';
    menu.style.left = '';
    menu.style.right = '';
    menu.style.bottom = '';
  }
  openModal('editActivityModal');
}

async function handleEditActivity(e) {
  e.preventDefault();
  const id = Number(document.getElementById('editActivityId').value);
  const nombre = String(document.getElementById('editActivityName').value || '').trim();
  const grupo = String(document.getElementById('editActivityGroup').value || '').trim() || null;
  const tipo_control = document.getElementById('editActivityTipoControl')?.value || 'asistencia';
  const dias_semana = Array.from(document.querySelectorAll('input[name="edit_dias_semana[]"]:checked')).map(el => el.value);
  const hora_inicio = String(document.getElementById('editActivityStart').value || '');
  const hora_fin = String(document.getElementById('editActivityEnd').value || '');
  const fecha_inicio = document.getElementById('editActivityDateStart') ? String(document.getElementById('editActivityDateStart').value || '') : '';
  const fecha_fin = document.getElementById('editActivityDateEnd') ? (document.getElementById('editActivityDateEnd').value || null) : null;
  const plazas_max = (document.getElementById('editActivityPlazas')?.value || '').trim() || null;
  const err = document.getElementById('editActivityName-error');
  const errDays = document.getElementById('edit_dias_semana-error');
  if (err) err.textContent = '';
  if (errDays) errDays.textContent = '';
  if (!nombre) {
    if (err) err.textContent = 'El nombre es obligatorio';
    return;
  }
  if (!dias_semana.length) {
    if (errDays) errDays.textContent = 'Selecciona al menos un día';
    return;
  }
  if (!fecha_inicio) {
    showNotification('La fecha de inicio es obligatoria', 'error');
    return;
  }
  try {
    const resp = await fetch('api/actividades/update.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id, nombre, grupo, tipo_control, plazas_max, dias_semana, hora_inicio, hora_fin, fecha_inicio, fecha_fin })
    });
    const result = await resp.json();
    if (result.success) {
      closeModal('editActivityModal');
      await loadActivities();
      await loadInstallationStats();
      showNotification('Actividad actualizada', 'success');
    } else {
      showNotification(result.message || 'No se pudo actualizar la actividad', 'error');
    }
  } catch (e) {
    console.error(e);
    showNotification('Error actualizando la actividad', 'error');
  }
}

// Navigation & UI helpers
function goBackToCenter(centerId) {
  window.location.href = `center.php?id=${centerId}${ProgramEdition.query()}`;
}
function goToActivity(activityId) {
  window.location.href = `activity.php?id=${activityId}${ProgramEdition.query()}`;
}
function showCreateActivityModal() { openModal('createActivityModal'); }
function toggleActivityDropdown(event, id) {
  event.stopPropagation();
  toggleDropdown(id, 'activity-dropdown-');
}

// Utilidades: usamos las de center.js si están globales (escapeHtml, decodeHtml, openModal, closeModal, toggleDropdown, showNotification)
// Si no existen, definimos implementaciones locales
if (typeof escapeHtml === 'undefined') {
  function escapeHtml(text) { const div = document.createElement('div'); div.textContent = text; return div.innerHTML; }
}
if (typeof decodeHtml === 'undefined') {
  function decodeHtml(html) { const div = document.createElement('div'); div.innerHTML = html; return div.textContent || div.innerText || ''; }
}
if (typeof openModal === 'undefined') {
  function openModal(modalId) { const m = document.getElementById(modalId); if (m) { m.classList.add('show'); document.body.style.overflow = 'hidden'; } }
}
if (typeof closeModal === 'undefined') {
  function closeModal(modalId) { const m = document.getElementById(modalId); if (m) { m.classList.remove('show'); document.body.style.overflow = ''; const f = m.querySelector('form'); if (f) { f.reset(); const errs = f.querySelectorAll('.field-error,.form-error'); errs.forEach(e=>e.textContent=''); } } }
}
if (typeof toggleDropdown === 'undefined') {
  function toggleDropdown(id, prefix = 'dropdown-') {
    const dropdown = document.getElementById(`${prefix}${id}`);
    if (!dropdown) return;
    const wasVisible = dropdown.classList.contains('show') || dropdown.classList.contains('open');
    document.querySelectorAll('.dropdown-menu').forEach(menu => {
      menu.classList.remove('show');
      menu.classList.remove('open');
      menu.classList.remove('dropup');
      menu.style.top = '';
      menu.style.left = '';
      menu.style.right = '';
      menu.style.bottom = '';
    });
    if (wasVisible) return;
    const btn = dropdown.parentElement?.querySelector('.more-btn');
    const container = btn ? btn.closest('.dropdown') : dropdown.closest('.dropdown');
    if (container) {
      const rect = container.getBoundingClientRect();
      const vh = window.innerHeight || document.documentElement.clientHeight;
      const vw = window.innerWidth || document.documentElement.clientWidth;
      const bottomHalf = rect.bottom > (vh / 2);
      const nearRight = rect.right > (vw - 180);
      if (bottomHalf) {
        dropdown.classList.add('dropup');
        dropdown.style.bottom = (vh - rect.top) + 'px';
        dropdown.style.top = 'auto';
      } else {
        dropdown.style.top = rect.bottom + 'px';
        dropdown.style.bottom = 'auto';
      }
      if (nearRight) {
        dropdown.style.right = (vw - rect.right) + 'px';
        dropdown.style.left = 'auto';
      } else {
        dropdown.style.left = rect.left + 'px';
        dropdown.style.right = 'auto';
      }
    }
    dropdown.classList.add('show');
  }
  // Cerrar dropdowns al hacer clic fuera
  document.addEventListener('click', function(e) {
    if (!e.target.closest('.dropdown')) {
      document.querySelectorAll('.dropdown-menu.show, .dropdown-menu.open').forEach(menu => {
        menu.classList.remove('show');
        menu.classList.remove('open');
        menu.classList.remove('dropup');
        menu.style.top = '';
        menu.style.left = '';
        menu.style.right = '';
        menu.style.bottom = '';
      });
    }
  });
}
function showNotification(message, type = 'info') {
  // Crear elemento de notificación (estructura unificada con dashboard y center)
  const notification = document.createElement('div');
  notification.className = `notification notification-${type}`;
  notification.innerHTML = `
    <div class="notification-content">
      <span class="notification-message">${message}</span>
      <button class="notification-close" onclick="this.parentElement.parentElement.remove()">&times;</button>
    </div>
  `;
  
  // Añadir al DOM
  document.body.appendChild(notification);
  
  // Mostrar con animación
  setTimeout(() => notification.classList.add('show'), 100);
  
  // Auto-remover después de 5 segundos
  setTimeout(() => {
    notification.classList.remove('show');
    setTimeout(() => notification.remove(), 300);
  }, 5000);
}

if (typeof formatDate === 'undefined') {
  function formatDate(s) {
    if (!s) return '';
    const v = String(s).substring(0, 10);
    const parts = v.split('-');
    if (parts.length === 3) return `${parts[2]}/${parts[1]}/${parts[0]}`;
    return v;
  }
}

// Edit header (installation name)
function editInstallationHeader(id) {
  const title = document.querySelector('.installation-title');
  const input = document.getElementById('editInstallationHeaderName');
  const idInput = document.getElementById('editInstallationHeaderId');
  if (idInput) idInput.value = String(id || Installation.id || '');
  if (input && title) input.value = (title.textContent || '').trim();
  openModal('editInstallationHeaderModal');
}

async function handleEditInstallationHeaderSubmit(e) {
  e.preventDefault();
  const id = Number(document.getElementById('editInstallationHeaderId').value);
  const nombre = String(document.getElementById('editInstallationHeaderName').value || '').trim();
  const err = document.getElementById('editInstallationHeaderName-error');
  if (err) err.textContent = '';
  if (!nombre) { if (err) err.textContent = 'El nombre es obligatorio'; return; }
  try {
    const resp = await fetch('api/instalaciones/update.php', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id, nombre })
    });
    const result = await resp.json();
    if (result.success) {
      const title = document.querySelector('.installation-title');
      if (title) title.textContent = nombre;
      closeModal('editInstallationHeaderModal');
      showNotification('Instalación actualizada', 'success');
    } else {
      showNotification(result.message || 'No se pudo actualizar la instalación', 'error');
    }
  } catch (e) {
    console.error(e);
    showNotification('Error actualizando la instalación', 'error');
  }
}

/**
 * Eliminar actividad en cascada (solo superadmin)
 */
async function deleteActivity(id, nombre) {
  if (!window.isSuperAdmin) {
    showNotification('Solo superadmin puede eliminar actividades', 'error');
    return;
  }
  
  const confirmMsg = `¿Estás seguro de eliminar la actividad "${nombre}"?\n\nEsto eliminará PERMANENTEMENTE:\n- Todos los participantes inscritos\n- Todo el historial de asistencias\n- Todas las observaciones\n\nEsta acción NO se puede deshacer.`;
  
  if (!confirm(confirmMsg)) return;
  
  try {
    const response = await fetch('api/actividades/delete.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id })
    });
    
    const result = await response.json();
    
    if (result.success) {
      showNotification(result.message, 'success');
      await loadActivities();
      await loadInstallationStats();
    } else {
      showNotification(result.message || 'Error al eliminar', 'error');
    }
  } catch (error) {
    console.error('Error:', error);
  }
}

window.deleteActivity = deleteActivity;
