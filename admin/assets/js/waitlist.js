/**
 * Listas de espera del centro.
 * Los coordinadores llaman por orden de llegada, dejan comentarios y,
 * cuando alguien acepta, lo inscriben en la actividad desde aquí.
 */

const Waitlist = {
    lists: [],
    activities: [],
    listId: null,
    people: [],
    states: {},
    filter: 'todos',
    personId: null,
    importText: ''
};

const WAITLIST_API = 'api/listas_espera/';

// escapeHtml no escapa comillas: para valores dentro de atributos.
function waitlistAttr(value) {
    return escapeHtml(String(value ?? '')).replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

async function waitlistRequest(endpoint, body) {
    const options = body === undefined ? {} : {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
    };
    const response = await fetch(WAITLIST_API + endpoint, options);
    let result;
    try {
        result = await response.json();
    } catch (e) {
        throw new Error('Respuesta inesperada del servidor');
    }
    if (!response.ok || !result.success) throw new Error(result.message || 'No se pudo completar la operación');
    return result;
}

function openWaitlistModalById(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.add('show');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
}

function closeWaitlistModal(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.remove('show');
    modal.setAttribute('aria-hidden', 'true');
    if (!document.querySelector('.modal-overlay.show')) document.body.style.overflow = '';
}

async function openWaitlists() {
    openWaitlistModalById('waitlistModal');
    await loadWaitlists();
}

async function loadWaitlists(selectId) {
    try {
        const data = await waitlistRequest(`list.php?centro_id=${Center.id}`);
        Waitlist.lists = data.listas || [];
        Waitlist.activities = data.actividades || [];
        const keep = selectId ?? Waitlist.listId;
        Waitlist.listId = Waitlist.lists.some(l => l.id === keep) ? keep : (Waitlist.lists[0]?.id ?? null);
        renderWaitlistSelect();
        await loadWaitlistPeople();
    } catch (error) {
        showNotification(escapeHtml(error.message), 'error');
    }
}

function renderWaitlistSelect() {
    const select = document.getElementById('waitlistSelect');
    select.innerHTML = Waitlist.lists.length
        ? Waitlist.lists.map(l => `<option value="${l.id}" ${l.id === Waitlist.listId ? 'selected' : ''}>${escapeHtml(l.nombre)} (${l.espera} a la espera)</option>`).join('')
        : '<option value="">Todavía no hay listas de espera</option>';
    select.disabled = !Waitlist.lists.length;
    document.querySelectorAll('#waitlistModal [data-needs-list]').forEach(btn => { btn.disabled = !Waitlist.listId; });

    const list = currentWaitlist();
    const activities = document.getElementById('waitlistActivities');
    activities.innerHTML = list
        ? 'Aplica a: ' + list.actividad_ids.map(id => {
            const activity = waitlistActivity(id);
            return `<span class="waitlist-chip ${activity?.finalizada ? 'is-ended' : ''}">${escapeHtml(activity ? activity.etiqueta : 'Actividad eliminada')}${activity?.finalizada ? ' · finalizada' : ''}</span>`;
        }).join(' ')
        : '';
}

function currentWaitlist() {
    return Waitlist.lists.find(l => l.id === Waitlist.listId) || null;
}

function waitlistActivity(id) {
    return Waitlist.activities.find(a => a.id === id) || null;
}

async function loadWaitlistPeople() {
    const tbody = document.getElementById('waitlistRows');
    if (!Waitlist.listId) {
        Waitlist.people = [];
        renderWaitlistFilters();
        tbody.innerHTML = `<tr><td colspan="9" class="empty-cell">Crea una lista y elige las actividades a las que aplica.</td></tr>`;
        return;
    }
    tbody.innerHTML = `<tr><td colspan="9" class="loading-cell">Cargando...</td></tr>`;
    try {
        const data = await waitlistRequest(`detail.php?lista_id=${Waitlist.listId}`);
        Waitlist.people = data.personas || [];
        Waitlist.states = data.estados || {};
        renderWaitlistFilters();
        renderWaitlistRows();
    } catch (error) {
        tbody.innerHTML = `<tr><td colspan="9" class="error-cell">${escapeHtml(error.message)}</td></tr>`;
    }
}

function renderWaitlistFilters() {
    const counts = { todos: Waitlist.people.length };
    Waitlist.people.forEach(p => { counts[p.estado] = (counts[p.estado] || 0) + 1; });
    const options = [['todos', 'Todos'], ...Object.entries(Waitlist.states)];
    document.getElementById('waitlistFilters').innerHTML = options.map(([value, label]) => `
        <button type="button" class="waitlist-filter ${Waitlist.filter === value ? 'active' : ''}" aria-pressed="${Waitlist.filter === value}" onclick="setWaitlistFilter('${value}')">
            ${escapeHtml(label)} <span>${counts[value] || 0}</span>
        </button>`).join('');
}

function setWaitlistFilter(value) {
    Waitlist.filter = value;
    renderWaitlistFilters();
    renderWaitlistRows();
}

function renderWaitlistRows() {
    const tbody = document.getElementById('waitlistRows');
    const term = (document.getElementById('waitlistSearch').value || '').trim().toLowerCase();
    const rows = Waitlist.people.filter(p => {
        if (Waitlist.filter !== 'todos' && p.estado !== Waitlist.filter) return false;
        if (!term) return true;
        return [p.nombre, p.apellidos, p.tutor, p.piscina, p.telefono, p.email].some(v => (v || '').toLowerCase().includes(term));
    });
    if (!Waitlist.people.length) {
        tbody.innerHTML = `<tr><td colspan="9" class="empty-cell">La lista está vacía. Usa «Pegar listado» para cargar las solicitudes del formulario.</td></tr>`;
        return;
    }
    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="9" class="empty-cell">Nadie coincide con el filtro.</td></tr>`;
        return;
    }
    tbody.innerHTML = rows.map(p => {
        const last = p.comentarios[0];
        const stateOptions = Object.entries(Waitlist.states).map(([value, label]) => `<option value="${value}" ${p.estado === value ? 'selected' : ''}>${escapeHtml(label)}</option>`).join('');
        const places = p.plazas.length ? `<div class="waitlist-places">${p.plazas.map(pl => escapeHtml(pl.etiqueta)).join(', ')}</div>` : '';
        return `
            <tr class="waitlist-row state-${p.estado}" onclick="openWaitlistPerson(${p.id})">
                <td>${p.orden}</td>
                <td class="waitlist-nowrap">${formatWaitlistDate(p.marca_temporal, true)}</td>
                <td class="waitlist-name"><strong>${escapeHtml(p.nombre)} ${escapeHtml(p.apellidos)}</strong></td>
                <td class="waitlist-nowrap">${formatWaitlistBirth(p.fecha_nacimiento)}</td>
                <td>${escapeHtml(p.tutor || '—')}</td>
                <td>${escapeHtml(p.piscina || '—')}</td>
                <td class="waitlist-contact">${p.telefono ? `<a href="tel:${waitlistAttr(p.telefono.replace(/[^\d+]/g, ''))}" onclick="event.stopPropagation()">${escapeHtml(p.telefono)}</a>` : ''}${p.email ? `<a href="mailto:${waitlistAttr(p.email)}" onclick="event.stopPropagation()">${escapeHtml(p.email)}</a>` : ''}${!p.telefono && !p.email ? '—' : ''}</td>
                <td onclick="event.stopPropagation()">
                    <select class="waitlist-state-select" aria-label="Estado de ${waitlistAttr(p.nombre)}" onchange="changeWaitlistState(${p.id}, this)">${stateOptions}</select>
                    ${places}
                </td>
                <td class="waitlist-last-comment">${last ? `${escapeHtml(last.texto)}<small>${escapeHtml(last.autor || '')} · ${formatWaitlistDate(last.created_at, true)}</small>` : '<span class="waitlist-muted">Sin comentarios</span>'}</td>
            </tr>`;
    }).join('');
}

function formatWaitlistDate(value, withTime) {
    if (!value) return '—';
    const [date, time] = String(value).split(' ');
    const [y, m, d] = date.split('-');
    return `${d}/${m}/${y}` + (withTime && time ? ` ${time.slice(0, 5)}` : '');
}

function formatWaitlistBirth(value) {
    if (!value) return '—';
    const [y, m, d] = value.split('-').map(Number);
    const today = new Date();
    let age = today.getFullYear() - y;
    if (today.getMonth() + 1 < m || (today.getMonth() + 1 === m && today.getDate() < d)) age--;
    return `${formatWaitlistDate(value)} <span class="waitlist-muted">(${age} ${age === 1 ? 'año' : 'años'})</span>`;
}

async function changeWaitlistState(personId, select) {
    const person = Waitlist.people.find(p => p.id === personId);
    if (!person) return;
    // Asignar plaza implica inscribir: se hace desde su propio diálogo.
    if (select.value === 'asignada' && !person.plazas.length) {
        select.value = person.estado;
        openWaitlistAssign(personId);
        return;
    }
    try {
        await waitlistRequest('person.php', { persona_id: personId, estado: select.value });
        showNotification('Estado actualizado', 'success');
        await refreshWaitlist();
    } catch (error) {
        select.value = person.estado;
        showNotification(escapeHtml(error.message), 'error');
    }
}

async function refreshWaitlist() {
    await loadWaitlists(Waitlist.listId);
}

/* Crear / editar / mover lista */

function openWaitlistForm(listId) {
    const list = listId ? Waitlist.lists.find(l => l.id === listId) : null;
    document.getElementById('waitlistFormId').value = list ? list.id : '';
    document.getElementById('waitlistFormName').value = list ? list.nombre : '';
    document.getElementById('waitlistFormTitle').textContent = list ? 'Editar o mover lista' : 'Nueva lista de espera';
    document.getElementById('waitlistFormSubmit').textContent = list ? 'Guardar cambios' : 'Crear lista';
    const selected = new Set(list ? list.actividad_ids : []);
    const owners = waitlistActivityOwners(list ? list.id : null);

    const groups = {};
    Waitlist.activities.forEach(a => { (groups[a.instalacion] = groups[a.instalacion] || []).push(a); });
    const picker = document.getElementById('waitlistActivityPicker');
    picker.innerHTML = Object.keys(groups).length ? Object.entries(groups).map(([installation, activities]) => `
        <fieldset class="waitlist-activity-group">
            <legend>${escapeHtml(installation)}</legend>
            ${activities.map(a => `
                <label class="waitlist-activity-option">
                    <input type="checkbox" value="${a.id}" ${selected.has(a.id) ? 'checked' : ''} onchange="updateWaitlistFormWarning()">
                    <span>
                        ${escapeHtml(a.nombre)}${a.grupo ? ` · ${escapeHtml(a.grupo)}` : ''}${a.finalizada ? ' <em>finalizada</em>' : ''}
                        <small>${escapeHtml(waitlistSchedule(a))} · ${a.inscritos} inscritos</small>
                        ${owners[a.id] ? `<small class="waitlist-warning-text">Ya tiene lista de espera: ${owners[a.id].map(escapeHtml).join(', ')}</small>` : ''}
                    </span>
                </label>`).join('')}
        </fieldset>`).join('') : '<p class="waitlist-muted">Este centro no tiene actividades en curso ni programadas.</p>';
    updateWaitlistFormWarning();
    openWaitlistModalById('waitlistFormModal');
    setTimeout(() => document.getElementById('waitlistFormName').focus(), 100);
}

/** Qué otras listas usan ya cada actividad. */
function waitlistActivityOwners(exceptListId) {
    const owners = {};
    Waitlist.lists.filter(l => l.id !== exceptListId).forEach(l => {
        l.actividad_ids.forEach(id => { (owners[id] = owners[id] || []).push(l.nombre); });
    });
    return owners;
}

function waitlistSchedule(activity) {
    const days = activity.dias_semana ? activity.dias_semana.split(',').map(d => d.trim().slice(0, 3)).join(', ') : '';
    const hours = activity.hora_inicio ? `${activity.hora_inicio.slice(0, 5)}–${(activity.hora_fin || '').slice(0, 5)}` : '';
    return [days, hours].filter(Boolean).join(' ') || 'Sin horario';
}

function updateWaitlistFormWarning() {
    const listId = Number(document.getElementById('waitlistFormId').value) || null;
    const owners = waitlistActivityOwners(listId);
    const conflicts = waitlistCheckedIds('waitlistActivityPicker').filter(id => owners[id]);
    const box = document.getElementById('waitlistFormWarning');
    box.hidden = !conflicts.length;
    box.innerHTML = conflicts.length
        ? `<strong>Atención:</strong> ${conflicts.length === 1 ? 'una actividad elegida ya tiene' : `${conflicts.length} actividades elegidas ya tienen`} lista de espera (${conflicts.map(id => escapeHtml(waitlistActivity(id)?.etiqueta || '')).join('; ')}). Puedes continuar, pero las personas estarán repartidas en dos listas.`
        : '';
}

function waitlistCheckedIds(containerId) {
    return Array.from(document.querySelectorAll(`#${containerId} input[type="checkbox"]:checked`)).map(input => Number(input.value));
}

async function submitWaitlistForm(e) {
    e.preventDefault();
    const id = Number(document.getElementById('waitlistFormId').value) || null;
    const nombre = document.getElementById('waitlistFormName').value.trim();
    const actividad_ids = waitlistCheckedIds('waitlistActivityPicker');
    if (!nombre) return showNotification('Pon un nombre a la lista', 'error');
    if (!actividad_ids.length) return showNotification('Elige al menos una actividad', 'error');
    const button = document.getElementById('waitlistFormSubmit');
    button.disabled = true;
    try {
        const result = await waitlistRequest('save.php', { id, centro_id: Center.id, nombre, actividad_ids });
        closeWaitlistModal('waitlistFormModal');
        showNotification(escapeHtml(result.message), 'success');
        await loadWaitlists(result.id);
    } catch (error) {
        showNotification(escapeHtml(error.message), 'error');
    } finally {
        button.disabled = false;
    }
}

async function deleteWaitlist() {
    const list = currentWaitlist();
    if (!list) return;
    if (!confirm(`¿Eliminar la lista "${list.nombre}"?\n\nSe borrarán sus ${list.total} personas y todos los comentarios. Las inscripciones ya hechas en actividades no se tocan.\n\nEsta acción no se puede deshacer.`)) return;
    try {
        const result = await waitlistRequest('delete.php', { id: list.id });
        showNotification(escapeHtml(result.message), 'success');
        Waitlist.listId = null;
        await loadWaitlists();
    } catch (error) {
        showNotification(escapeHtml(error.message), 'error');
    }
}

/* Pegar listado */

function openWaitlistImport() {
    document.getElementById('waitlistImportText').value = '';
    resetWaitlistImportPreview();
    openWaitlistModalById('waitlistImportModal');
    setTimeout(() => document.getElementById('waitlistImportText').focus(), 100);
}

function resetWaitlistImportPreview() {
    document.getElementById('waitlistImportPreview').hidden = true;
    document.getElementById('waitlistImportConfirm').hidden = true;
    document.getElementById('waitlistImportCheck').hidden = false;
}

async function previewWaitlistImport() {
    const texto = document.getElementById('waitlistImportText').value;
    if (!texto.trim()) return showNotification('Pega primero el listado', 'error');
    const box = document.getElementById('waitlistImportPreview');
    try {
        const { vista_previa: preview } = await waitlistRequest('import.php', { lista_id: Waitlist.listId, texto });
        Waitlist.importText = texto;
        box.hidden = false;
        box.innerHTML = `
            <dl class="roster-preview-counts">
                <div><dt>Personas nuevas</dt><dd>${preview.nuevas}</dd></div>
                <div><dt>Ya estaban en la lista</dt><dd>${preview.duplicadas}</dd></div>
            </dl>
            <p class="roster-preview-consequence">Columnas reconocidas: ${preview.columnas.map(escapeHtml).join(', ')}.</p>
            ${preview.muestra.length ? `<div class="roster-preview-names"><strong>Primeras en entrar</strong><ul>${preview.muestra.map(n => `<li>${escapeHtml(n)}</li>`).join('')}</ul>${preview.nuevas > preview.muestra.length ? `<p>y ${preview.nuevas - preview.muestra.length} más</p>` : ''}</div>` : ''}
            ${preview.avisos.length ? `<div class="roster-preview-warning waitlist-import-warnings"><strong>Revisa:</strong><ul>${preview.avisos.map(a => `<li>Fila ${a.linea}: ${escapeHtml(a.mensaje)}</li>`).join('')}</ul></div>` : ''}`;
        const confirmButton = document.getElementById('waitlistImportConfirm');
        confirmButton.hidden = preview.nuevas === 0;
        confirmButton.textContent = `Añadir ${preview.nuevas} ${preview.nuevas === 1 ? 'persona' : 'personas'}`;
        document.getElementById('waitlistImportCheck').hidden = preview.nuevas > 0;
    } catch (error) {
        box.hidden = false;
        box.innerHTML = `<div class="roster-preview-warning">${escapeHtml(error.message)}</div>`;
        document.getElementById('waitlistImportConfirm').hidden = true;
    }
}

async function confirmWaitlistImport() {
    const button = document.getElementById('waitlistImportConfirm');
    button.disabled = true;
    try {
        const result = await waitlistRequest('import.php', { lista_id: Waitlist.listId, texto: Waitlist.importText, confirmar: true });
        closeWaitlistModal('waitlistImportModal');
        showNotification(escapeHtml(result.message), 'success');
        await refreshWaitlist();
    } catch (error) {
        showNotification(escapeHtml(error.message), 'error');
    } finally {
        button.disabled = false;
    }
}

/* Seguimiento de una persona */

function openWaitlistPerson(personId) {
    const p = Waitlist.people.find(person => person.id === personId);
    if (!p) return;
    Waitlist.personId = personId;
    document.getElementById('waitlistPersonTitle').textContent = `${p.orden}. ${p.nombre} ${p.apellidos}`;
    const field = (label, value) => `<div><dt>${label}</dt><dd>${value}</dd></div>`;
    document.getElementById('waitlistPersonData').innerHTML = [
        field('Solicitud', formatWaitlistDate(p.marca_temporal, true)),
        field('Nacimiento', formatWaitlistBirth(p.fecha_nacimiento)),
        field('Padre/madre/tutor', escapeHtml(p.tutor || '—')),
        field('Piscina', escapeHtml(p.piscina || '—')),
        p.plazas.length ? field('Plaza en', p.plazas.map(pl => escapeHtml(pl.etiqueta)).join(', ')) : ''
    ].join('');
    document.getElementById('waitlistPersonPhone').value = p.telefono || '';
    document.getElementById('waitlistPersonEmail').value = p.email || '';
    document.getElementById('waitlistPersonState').innerHTML = Object.entries(Waitlist.states)
        .map(([value, label]) => `<option value="${value}" ${p.estado === value ? 'selected' : ''}>${escapeHtml(label)}</option>`).join('');
    document.getElementById('waitlistPersonComment').value = '';
    document.getElementById('waitlistPersonHistory').innerHTML = p.comentarios.length
        ? p.comentarios.map(c => `<li><p>${escapeHtml(c.texto)}</p><small>${escapeHtml(c.autor || 'Usuario eliminado')} · ${formatWaitlistDate(c.created_at, true)}</small></li>`).join('')
        : '<li class="waitlist-muted">Todavía no hay comentarios.</li>';
    openWaitlistModalById('waitlistPersonModal');
}

async function submitWaitlistPerson(e) {
    e.preventDefault();
    const p = Waitlist.people.find(person => person.id === Waitlist.personId);
    if (!p) return;
    const estado = document.getElementById('waitlistPersonState').value;
    if (estado === 'asignada' && p.estado !== 'asignada' && !p.plazas.length) {
        return openWaitlistAssign(p.id, document.getElementById('waitlistPersonComment').value);
    }
    const payload = { persona_id: p.id, comentario: document.getElementById('waitlistPersonComment').value };
    if (estado !== p.estado) payload.estado = estado;
    const phone = document.getElementById('waitlistPersonPhone').value.trim();
    const email = document.getElementById('waitlistPersonEmail').value.trim();
    if (phone !== (p.telefono || '')) payload.telefono = phone;
    if (email !== (p.email || '')) payload.email = email;
    if (Object.keys(payload).length === 2 && !payload.comentario.trim()) return closeWaitlistModal('waitlistPersonModal');
    try {
        await waitlistRequest('person.php', payload);
        closeWaitlistModal('waitlistPersonModal');
        showNotification('Cambios guardados', 'success');
        await refreshWaitlist();
    } catch (error) {
        showNotification(escapeHtml(error.message), 'error');
    }
}

async function removeWaitlistPerson() {
    const p = Waitlist.people.find(person => person.id === Waitlist.personId);
    if (!p || !confirm(`¿Quitar a ${p.nombre} ${p.apellidos} de la lista de espera?\n\nSe borra también su historial de comentarios.`)) return;
    try {
        await waitlistRequest('person.php', { persona_id: p.id, accion: 'eliminar' });
        closeWaitlistModal('waitlistPersonModal');
        showNotification('Persona quitada de la lista', 'success');
        await refreshWaitlist();
    } catch (error) {
        showNotification(escapeHtml(error.message), 'error');
    }
}

/* Asignar plaza: inscribe en las actividades elegidas */

function openWaitlistAssign(personId, comment = '') {
    const p = Waitlist.people.find(person => person.id === personId);
    const list = currentWaitlist();
    if (!p || !list) return;
    Waitlist.personId = personId;
    const assigned = new Set(p.plazas.map(pl => pl.id));
    document.getElementById('waitlistAssignIntro').innerHTML = `Elige en qué actividades se inscribe a <strong>${escapeHtml(p.nombre)} ${escapeHtml(p.apellidos)}</strong>. Aparecerá en la lista de participantes desde hoy.`;
    document.getElementById('waitlistAssignActivities').innerHTML = list.actividad_ids.map(id => {
        const a = waitlistActivity(id);
        if (!a) return '';
        return `
            <label class="waitlist-activity-option">
                <input type="checkbox" value="${a.id}" ${assigned.has(a.id) ? 'checked disabled' : ''} ${list.actividad_ids.length === 1 && !assigned.has(a.id) ? 'checked' : ''}>
                <span>${escapeHtml(a.etiqueta)}${a.finalizada ? ' <em>finalizada</em>' : ''}<small>${escapeHtml(waitlistSchedule(a))} · ${a.inscritos} inscritos${assigned.has(a.id) ? ' · ya tiene plaza' : ''}</small></span>
            </label>`;
    }).join('');
    document.getElementById('waitlistAssignComment').value = comment;
    openWaitlistModalById('waitlistAssignModal');
}

async function submitWaitlistAssign() {
    const actividad_ids = Array.from(document.querySelectorAll('#waitlistAssignActivities input:checked:not(:disabled)')).map(i => Number(i.value));
    if (!actividad_ids.length) return showNotification('Elige al menos una actividad', 'error');
    const button = document.getElementById('waitlistAssignSubmit');
    button.disabled = true;
    try {
        const result = await waitlistRequest('assign.php', {
            persona_id: Waitlist.personId,
            actividad_ids,
            comentario: document.getElementById('waitlistAssignComment').value
        });
        closeWaitlistModal('waitlistAssignModal');
        closeWaitlistModal('waitlistPersonModal');
        showNotification(escapeHtml(result.message), 'success');
        await refreshWaitlist();
        loadInstallations();
        loadCenterStats();
    } catch (error) {
        showNotification(escapeHtml(error.message), 'error');
    } finally {
        button.disabled = false;
    }
}

document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('waitlistSelect')?.addEventListener('change', async function() {
        Waitlist.listId = Number(this.value) || null;
        Waitlist.filter = 'todos';
        renderWaitlistSelect();
        await loadWaitlistPeople();
    });
    document.getElementById('waitlistSearch')?.addEventListener('input', renderWaitlistRows);
    document.getElementById('waitlistImportText')?.addEventListener('input', resetWaitlistImportPreview);
    document.getElementById('waitlistForm')?.addEventListener('submit', submitWaitlistForm);
    document.getElementById('waitlistPersonForm')?.addEventListener('submit', submitWaitlistPerson);
});

window.openWaitlists = openWaitlists;
window.closeWaitlistModal = closeWaitlistModal;
window.openWaitlistForm = openWaitlistForm;
window.openWaitlistImport = openWaitlistImport;
window.previewWaitlistImport = previewWaitlistImport;
window.confirmWaitlistImport = confirmWaitlistImport;
window.deleteWaitlist = deleteWaitlist;
window.openWaitlistPerson = openWaitlistPerson;
window.removeWaitlistPerson = removeWaitlistPerson;
window.openWaitlistAssign = openWaitlistAssign;
window.submitWaitlistAssign = submitWaitlistAssign;
window.changeWaitlistState = changeWaitlistState;
window.setWaitlistFilter = setWaitlistFilter;
window.updateWaitlistFormWarning = updateWaitlistFormWarning;
