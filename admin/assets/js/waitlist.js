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
    importRows: []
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
        tbody.innerHTML = `<tr><td colspan="${WAITLIST_COLUMNS}" class="empty-cell">Crea una lista y elige las actividades a las que aplica.</td></tr>`;
        return;
    }
    tbody.innerHTML = `<tr><td colspan="${WAITLIST_COLUMNS}" class="loading-cell">Cargando...</td></tr>`;
    try {
        const data = await waitlistRequest(`detail.php?lista_id=${Waitlist.listId}`);
        Waitlist.people = data.personas || [];
        Waitlist.states = data.estados || {};
        renderWaitlistFilters();
        renderWaitlistRows();
    } catch (error) {
        tbody.innerHTML = `<tr><td colspan="${WAITLIST_COLUMNS}" class="error-cell">${escapeHtml(error.message)}</td></tr>`;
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
        tbody.innerHTML = `<tr><td colspan="${WAITLIST_COLUMNS}" class="empty-cell">La lista está vacía. Usa «+ Añadir persona» o «Cargar personas» para meter las solicitudes.</td></tr>`;
        return;
    }
    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="${WAITLIST_COLUMNS}" class="empty-cell">Nadie coincide con el filtro.</td></tr>`;
        return;
    }
    tbody.innerHTML = rows.map(p => {
        const last = p.comentarios[0];
        const stateOptions = Object.entries(Waitlist.states).map(([value, label]) => `<option value="${value}" ${p.estado === value ? 'selected' : ''}>${escapeHtml(label)}</option>`).join('');
        const places = p.plazas.length ? `<div class="waitlist-places">${p.plazas.map(pl => escapeHtml(pl.etiqueta)).join(', ')}</div>` : '';
        // Nacimiento y tutor van bajo el nombre para que la tabla quepa sin desplazar.
        const details = [
            p.fecha_nacimiento ? formatWaitlistBirth(p.fecha_nacimiento) : '',
            p.tutor ? `Tutor: ${escapeHtml(p.tutor)}` : ''
        ].filter(Boolean).map(text => `<small>${text}</small>`).join('');
        const [stampDate, stampTime] = formatWaitlistDate(p.marca_temporal, true).split(' ');
        return `
            <tr class="waitlist-row state-${p.estado}" onclick="openWaitlistPerson(${p.id})">
                <td class="waitlist-order" data-label="Nº">${p.orden}</td>
                <td class="waitlist-stamp" data-label="Inscripción">${stampDate}${stampTime ? `<small>${stampTime}</small>` : ''}</td>
                <td class="waitlist-name" data-label="Persona"><strong>${waitlistNameHtml(p)}</strong>${details}</td>
                <td class="waitlist-installation" data-label="Instalación">${escapeHtml(p.piscina || '—')}</td>
                <td class="waitlist-contact" data-label="Contacto">${p.telefono ? `<a href="tel:${waitlistAttr(p.telefono.replace(/[^\d+]/g, ''))}" onclick="event.stopPropagation()">${escapeHtml(p.telefono)}</a>` : ''}${p.email ? `<a href="mailto:${waitlistAttr(p.email)}" onclick="event.stopPropagation()">${escapeHtml(p.email)}</a>` : ''}${!p.telefono && !p.email ? '—' : ''}</td>
                <td class="waitlist-state" data-label="Estado" onclick="event.stopPropagation()">
                    <select class="waitlist-state-select" aria-label="Estado de ${waitlistAttr(waitlistDisplayName(p) || 'esta persona')}" onchange="changeWaitlistState(${p.id}, this)">${stateOptions}</select>
                    ${places}
                </td>
                <td class="waitlist-last-comment" data-label="Último comentario">${last ? `<span class="waitlist-comment-text" title="${waitlistAttr(last.texto)}">${escapeHtml(last.texto)}</span><small>${escapeHtml(last.autor || '')} · ${formatWaitlistDate(last.created_at, true)}</small>` : '<span class="waitlist-muted">Sin comentarios</span>'}</td>
                <td class="waitlist-actions" onclick="event.stopPropagation()">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="openWaitlistPerson(${p.id})">Editar</button>
                    <button type="button" class="btn btn-secondary btn-sm waitlist-danger" onclick="removeWaitlistPerson(${p.id})">Eliminar</button>
                </td>
            </tr>`;
    }).join('');
}

const WAITLIST_COLUMNS = 8;

/** Nombre para mostrar: ningún dato es obligatorio, así que puede no haber nombre. */
function waitlistDisplayName(p) {
    return `${p.nombre || ''} ${p.apellidos || ''}`.trim();
}

function waitlistNameHtml(p) {
    const name = waitlistDisplayName(p);
    return name ? escapeHtml(name) : '<span class="waitlist-muted">Sin nombre</span>';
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

/* Cargar personas: Excel/CSV o tabla editable, como «Cargar datos» del escritorio */

/** Columnas de la tabla, en orden: campo y texto de ayuda. */
const WAITLIST_IMPORT_COLUMNS = [
    ['marca_temporal', 'dd/mm/aaaa hh:mm'],
    ['nombre', 'Nombre'],
    ['apellidos', 'Apellidos'],
    ['fecha_nacimiento', 'dd/mm/aaaa'],
    ['tutor', 'Opcional'],
    ['piscina', 'Pabellón, piscina...'],
    ['telefono', 'Opcional'],
    ['email', 'Opcional']
];

/** Mismas cabeceras que reconoce el servidor (includes/listas_espera.php), en el mismo orden. */
const WAITLIST_HEADER_PATTERNS = [
    ['marca_temporal', /marca temporal|timestamp|fecha (y hora )?de (envio|solicitud|inscripcion)/],
    ['fecha_nacimiento', /nacimiento/],
    ['telefono', /telefono|movil|tlf|telf/],
    ['email', /e-?mail|correo/],
    ['tutor', /padre|madre|tutor/],
    ['piscina', /piscina|instalacion/],
    ['apellidos', /apellido/],
    ['nombre', /nombre/]
];

function waitlistHeaderField(header) {
    const h = String(header || '').toLowerCase().trim().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/\s+/g, ' ');
    if (!h) return null;
    const match = WAITLIST_HEADER_PATTERNS.find(([, pattern]) => pattern.test(h));
    return match ? match[0] : null;
}

function openWaitlistImport() {
    document.getElementById('waitlistImportFile').value = '';
    document.getElementById('waitlistImportFileStatus').textContent = '';
    document.getElementById('waitlistImportSheet').hidden = true;
    document.getElementById('waitlistImportError').textContent = '';
    document.getElementById('waitlistImportManual').open = false;
    fillWaitlistImportRows([]);
    openWaitlistModalById('waitlistImportModal');
}

function fillWaitlistImportRows(rows) {
    const tbody = document.getElementById('waitlistImportBody');
    tbody.innerHTML = '';
    rows.forEach(row => addWaitlistImportRow(row, false));
    // Siempre unas filas vacías para poder escribir a mano.
    for (let i = rows.length; i < 5; i++) addWaitlistImportRow({}, false);
    updateWaitlistImportRowCount();
}

function addWaitlistImportRow(values = {}, focus = true) {
    const tbody = document.getElementById('waitlistImportBody');
    const row = document.createElement('tr');
    row.innerHTML = WAITLIST_IMPORT_COLUMNS.map(([field, placeholder]) =>
        `<td><input type="text" data-field="${field}" value="${waitlistAttr(values[field] || '')}" placeholder="${waitlistAttr(placeholder)}"></td>`).join('')
        + '<td><button type="button" class="btn-remove-row" onclick="removeWaitlistImportRow(this)" aria-label="Quitar fila">&times;</button></td>';
    tbody.appendChild(row);
    if (focus) {
        updateWaitlistImportRowCount();
        row.querySelector('input').focus();
    }
}

function removeWaitlistImportRow(button) {
    button.closest('tr')?.remove();
    updateWaitlistImportRowCount();
}

function clearWaitlistImportTable() {
    document.getElementById('waitlistImportFile').value = '';
    document.getElementById('waitlistImportFileStatus').textContent = '';
    fillWaitlistImportRows([]);
}

/** Con keepEmpty se mandan también las filas vacías, para que «Fila N» de los avisos sea la fila de la tabla. */
function collectWaitlistImportRows(keepEmpty = false) {
    return Array.from(document.querySelectorAll('#waitlistImportBody tr'))
        .map(tr => Object.fromEntries(Array.from(tr.querySelectorAll('input[data-field]')).map(input => [input.dataset.field, input.value.trim()])))
        .filter(row => keepEmpty || Object.values(row).some(value => value !== ''));
}

function updateWaitlistImportRowCount() {
    resetWaitlistImportPreview();
    const count = collectWaitlistImportRows().length;
    document.getElementById('waitlistImportRowCount').textContent = `${count} ${count === 1 ? 'fila' : 'filas'} con datos`;
}

function resetWaitlistImportPreview() {
    document.getElementById('waitlistImportPreview').hidden = true;
    document.getElementById('waitlistImportConfirm').hidden = true;
    document.getElementById('waitlistImportCheck').hidden = false;
}

/** Celdas copiadas de Excel o Sheets: tabuladores y comillas en las celdas con saltos de línea. */
function waitlistSplitClipboard(text) {
    const rows = [];
    let row = [], cell = '', quoted = false;
    text = text.replace(/\r\n?/g, '\n');
    for (let i = 0; i < text.length; i++) {
        const char = text[i];
        if (quoted) {
            if (char === '"' && text[i + 1] === '"') { cell += '"'; i++; }
            else if (char === '"') quoted = false;
            else cell += char;
        } else if (char === '"' && cell === '') quoted = true;
        else if (char === '\t') { row.push(cell); cell = ''; }
        else if (char === '\n') { row.push(cell); rows.push(row); row = []; cell = ''; }
        else cell += char;
    }
    if (cell !== '' || row.length) { row.push(cell); rows.push(row); }
    return rows.filter(r => r.join('').trim() !== '');
}

/**
 * Pegar varias celdas en la tabla: con cabecera se colocan por su nombre; sin
 * cabecera, en el orden de las columnas a partir de la celda donde se pega.
 */
function handleWaitlistImportPaste(event) {
    const input = event.target.closest('input[data-field]');
    const text = (event.clipboardData || window.clipboardData)?.getData('text') || '';
    if (!input || (!text.includes('\t') && !text.includes('\n'))) return;
    event.preventDefault();
    const rows = waitlistSplitClipboard(text);
    if (!rows.length) return;

    const headerMap = rows[0].map(waitlistHeaderField);
    const hasHeader = headerMap.filter(Boolean).length >= 2;
    const fields = WAITLIST_IMPORT_COLUMNS.map(([field]) => field);
    const startColumn = fields.indexOf(input.dataset.field);
    const records = (hasHeader ? rows.slice(1) : rows).map(cells => {
        const record = {};
        cells.forEach((value, index) => {
            const field = hasHeader ? headerMap[index] : fields[startColumn + index];
            if (field && record[field] === undefined) record[field] = value.replace(/\s+/g, ' ').trim();
        });
        return record;
    });

    // Se rellenan las filas desde la actual; las que falten se añaden.
    const tbody = document.getElementById('waitlistImportBody');
    let tr = input.closest('tr');
    records.forEach(record => {
        if (!tr) { addWaitlistImportRow({}, false); tr = tbody.lastElementChild; }
        Object.entries(record).forEach(([field, value]) => {
            const cell = tr.querySelector(`input[data-field="${field}"]`);
            if (cell) cell.value = value;
        });
        tr = tr.nextElementSibling;
    });
    updateWaitlistImportRowCount();
}

async function loadWaitlistImportFile(sheet = null) {
    const file = document.getElementById('waitlistImportFile').files[0];
    const status = document.getElementById('waitlistImportFileStatus');
    const error = document.getElementById('waitlistImportError');
    const choice = document.getElementById('waitlistImportSheet');
    if (!file) return;
    if (sheet === null) choice.hidden = true;
    error.textContent = '';
    status.textContent = 'Leyendo archivo…';
    try {
        const form = new FormData();
        form.append('lista_id', Waitlist.listId);
        form.append('archivo', file);
        if (sheet) form.append('hoja', sheet);
        const response = await fetch(WAITLIST_API + 'file.php', { method: 'POST', body: form });
        let result;
        try { result = await response.json(); } catch (e) { throw new Error('Respuesta inesperada del servidor'); }
        if (!response.ok || !result.success) throw new Error(result.message || 'No se pudo leer el archivo.');
        if (result.necesita_hoja) {
            choice.replaceChildren(new Option('Selecciona la hoja con el listado', ''), ...result.hojas.map(name => new Option(name, name)));
            choice.hidden = false;
            status.textContent = file.name;
            return;
        }
        fillWaitlistImportRows(result.rows);
        document.getElementById('waitlistImportManual').open = true;
        status.textContent = `${file.name} · ${result.rows.length} ${result.rows.length === 1 ? 'fila' : 'filas'}`;
    } catch (e) {
        status.textContent = '';
        error.textContent = e.message || 'No se pudo leer el archivo.';
    }
}

async function previewWaitlistImport() {
    if (!collectWaitlistImportRows().length) return showNotification('Carga un Excel o escribe al menos una persona en la tabla', 'error');
    const filas = collectWaitlistImportRows(true);
    const box = document.getElementById('waitlistImportPreview');
    try {
        const { vista_previa: preview } = await waitlistRequest('import.php', { lista_id: Waitlist.listId, filas });
        Waitlist.importRows = filas;
        box.hidden = false;
        box.innerHTML = `
            <dl class="roster-preview-counts">
                <div><dt>Personas nuevas</dt><dd>${preview.nuevas}</dd></div>
                <div><dt>Ya estaban en la lista</dt><dd>${preview.duplicadas}</dd></div>
            </dl>
            ${preview.muestra.length ? `<div class="roster-preview-names"><strong>Primeras en entrar</strong><ul>${preview.muestra.map(n => `<li>${escapeHtml(n)}</li>`).join('')}</ul>${preview.nuevas > preview.muestra.length ? `<p>y ${preview.nuevas - preview.muestra.length} más</p>` : ''}</div>` : ''}
            ${preview.avisos.length ? `<div class="roster-preview-warning waitlist-import-warnings"><strong>Revisa:</strong><ul>${preview.avisos.map(a => `<li>Fila ${a.linea}: ${escapeHtml(a.mensaje)}</li>`).join('')}</ul></div>` : ''}`;
        const confirmButton = document.getElementById('waitlistImportConfirm');
        confirmButton.hidden = preview.nuevas === 0;
        confirmButton.textContent = `Añadir ${preview.nuevas} ${preview.nuevas === 1 ? 'persona' : 'personas'}`;
        document.getElementById('waitlistImportCheck').hidden = preview.nuevas > 0;
        box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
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
        const result = await waitlistRequest('import.php', { lista_id: Waitlist.listId, filas: Waitlist.importRows, confirmar: true });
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

/* Campos del formulario de persona: id del input → campo de la base de datos. */
const WAITLIST_PERSON_INPUTS = {
    waitlistPersonStamp: 'marca_temporal',
    waitlistPersonBirth: 'fecha_nacimiento',
    waitlistPersonName: 'nombre',
    waitlistPersonSurname: 'apellidos',
    waitlistPersonTutor: 'tutor',
    waitlistPersonInstallation: 'piscina',
    waitlistPersonPhone: 'telefono',
    waitlistPersonEmail: 'email'
};

/** Fecha y hora actuales en el formato de un <input type="datetime-local">. */
function waitlistNowLocal() {
    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;
}

/** Sin personId abre el formulario vacío para añadir a alguien a mano. */
function openWaitlistPerson(personId) {
    const p = personId ? Waitlist.people.find(person => person.id === personId) : null;
    if (personId && !p) return;
    if (!p && !Waitlist.listId) return;
    Waitlist.personId = p ? p.id : null;

    document.getElementById('waitlistPersonTitle').textContent = p
        ? `${p.orden}. ${waitlistDisplayName(p) || 'Sin nombre'}`
        : 'Añadir persona';
    Object.entries(WAITLIST_PERSON_INPUTS).forEach(([inputId, field]) => {
        let value = p ? (p[field] || '') : '';
        if (field === 'marca_temporal') value = p ? value.replace(' ', 'T') : waitlistNowLocal();
        document.getElementById(inputId).value = value;
    });

    const places = document.getElementById('waitlistPersonPlaces');
    places.hidden = !(p && p.plazas.length);
    places.innerHTML = p && p.plazas.length ? `<strong>Plaza en:</strong> ${p.plazas.map(pl => escapeHtml(pl.etiqueta)).join(', ')}` : '';

    const state = p ? p.estado : 'espera';
    document.getElementById('waitlistPersonState').innerHTML = Object.entries(Waitlist.states)
        .map(([value, label]) => `<option value="${value}" ${state === value ? 'selected' : ''}>${escapeHtml(label)}</option>`).join('');
    document.getElementById('waitlistPersonComment').value = '';
    document.getElementById('waitlistPersonHistoryBlock').hidden = !p;
    document.getElementById('waitlistPersonHistory').innerHTML = p && p.comentarios.length
        ? p.comentarios.map(c => `<li><p>${escapeHtml(c.texto)}</p><small>${escapeHtml(c.autor || 'Usuario eliminado')} · ${formatWaitlistDate(c.created_at, true)}</small></li>`).join('')
        : '<li class="waitlist-muted">Todavía no hay comentarios.</li>';
    document.querySelectorAll('#waitlistPersonModal [data-existing-person]').forEach(btn => { btn.hidden = !p; });
    document.getElementById('waitlistPersonSubmit').textContent = p ? 'Guardar cambios' : 'Añadir a la lista';
    openWaitlistModalById('waitlistPersonModal');
    setTimeout(() => document.getElementById('waitlistPersonName').focus(), 100);
}

function waitlistPersonFormData() {
    const data = {};
    Object.entries(WAITLIST_PERSON_INPUTS).forEach(([inputId, field]) => {
        data[field] = document.getElementById(inputId).value.trim();
    });
    return data;
}

async function submitWaitlistPerson(e) {
    e.preventDefault();
    const datos = waitlistPersonFormData();
    if (!['nombre', 'apellidos', 'telefono', 'email'].some(field => datos[field])) {
        return showNotification('Rellena al menos el nombre, los apellidos, el teléfono o el email', 'error');
    }
    const estado = document.getElementById('waitlistPersonState').value;
    const comentario = document.getElementById('waitlistPersonComment').value;
    const button = document.getElementById('waitlistPersonSubmit');
    const p = Waitlist.people.find(person => person.id === Waitlist.personId) || null;
    button.disabled = true;
    try {
        if (!p) {
            const result = await waitlistRequest('person.php', { accion: 'crear', lista_id: Waitlist.listId, datos, estado, comentario });
            closeWaitlistModal('waitlistPersonModal');
            showNotification(escapeHtml(result.message), 'success');
            await refreshWaitlist();
            // Asignar plaza implica inscribir: se hace desde su propio diálogo, ya con la persona creada.
            if (estado === 'asignada') openWaitlistAssign(result.id);
            return;
        }
        const payload = { persona_id: p.id, comentario };
        const changed = Object.entries(datos).some(([field, value]) => {
            const current = String(p[field] || '');
            // El navegador quita los segundos cuando son :00.
            if (field === 'marca_temporal') return (value.length === 16 ? value + ':00' : value).replace('T', ' ') !== current;
            return value !== current;
        });
        if (changed) payload.datos = datos;
        const wantsPlace = estado === 'asignada' && p.estado !== 'asignada' && !p.plazas.length;
        if (estado !== p.estado && !wantsPlace) payload.estado = estado;
        if (payload.datos || payload.estado || comentario.trim()) {
            await waitlistRequest('person.php', payload);
            showNotification('Cambios guardados', 'success');
        }
        if (wantsPlace) {
            await refreshWaitlist();
            return openWaitlistAssign(p.id);
        }
        closeWaitlistModal('waitlistPersonModal');
        await refreshWaitlist();
    } catch (error) {
        showNotification(escapeHtml(error.message), 'error');
    } finally {
        button.disabled = false;
    }
}

/** Desde la ficha (sin parámetro) o desde el botón Eliminar de la fila. */
async function removeWaitlistPerson(personId) {
    const p = Waitlist.people.find(person => person.id === (personId ?? Waitlist.personId));
    if (!p || !confirm(`¿Quitar a ${waitlistDisplayName(p) || 'esta persona'} de la lista de espera?\n\nSe borra también su historial de comentarios. Las inscripciones ya hechas en actividades no se tocan.`)) return;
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
    const importBody = document.getElementById('waitlistImportBody');
    importBody?.addEventListener('input', updateWaitlistImportRowCount);
    importBody?.addEventListener('paste', handleWaitlistImportPaste);
    document.getElementById('waitlistImportFile')?.addEventListener('change', () => loadWaitlistImportFile());
    document.getElementById('waitlistImportSheet')?.addEventListener('change', function() {
        if (this.value) loadWaitlistImportFile(this.value);
    });
    document.getElementById('waitlistForm')?.addEventListener('submit', submitWaitlistForm);
    document.getElementById('waitlistPersonForm')?.addEventListener('submit', submitWaitlistPerson);
});

window.openWaitlists = openWaitlists;
window.closeWaitlistModal = closeWaitlistModal;
window.openWaitlistForm = openWaitlistForm;
window.openWaitlistImport = openWaitlistImport;
window.addWaitlistImportRow = addWaitlistImportRow;
window.removeWaitlistImportRow = removeWaitlistImportRow;
window.clearWaitlistImportTable = clearWaitlistImportTable;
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
