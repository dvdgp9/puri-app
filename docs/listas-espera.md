# Listas de espera

Listas compartidas por los coordinadores (admins asignados al centro) y los superadmins. Se abren desde el botón **Listas de espera** de la página del centro (`admin/center.php`).

## Despliegue

Aplicar `migrations/20261103_listas_espera.up.sql` (crea cinco tablas nuevas; no modifica las existentes). Requiere que ya estén aplicadas las migraciones de ediciones (`retirada_at` en `actividades`). Para revertir: `20261103_listas_espera.down.sql`.

## Funcionamiento

- **Crear lista**: nombre + actividades a las que aplica. Si una actividad ya tiene otra lista, se avisa pero se permite.
- **Editar / mover**: cambiar las actividades de la lista (p. ej. al empezar el curso nuevo). Las personas y su historial se conservan. Las actividades finalizadas siguen apareciendo mientras alguna lista las use.
- **Datos de cada persona**: Fecha y hora de inscripción, Nombre, Apellidos, Fecha de nacimiento, Padre/madre/tutor, Instalación (texto libre; en la base de datos es la columna `piscina`), Teléfono y Email. Ninguno es obligatorio, pero hace falta al menos nombre, apellidos, teléfono o email.
- **Añadir persona**: formulario con todos los datos; la fecha y hora de inscripción se rellena con el momento actual y se puede cambiar.
- **Cargar personas**: como «Cargar datos» del escritorio. «Seleccionar Excel o CSV» lee el archivo en el servidor y rellena una tabla editable; en «Pegar o corregir datos manualmente» se puede escribir en la tabla o pegar filas de Excel/Google Sheets (con cabecera se colocan por su nombre; sin cabecera, desde la celda elegida). Las columnas se reconocen por su nombre (también las antiguas Marca temporal y Piscina). Antes de añadir se muestra una vista previa con avisos (fechas que no se entienden, filas sin ningún dato de la persona). Volver a cargar la hoja entera no duplica: una solicitud es la misma si coinciden nombre, apellidos y fecha y hora de inscripción (sin nombre, también el contacto).
- **Editar / Eliminar**: botones en cada fila. Editar abre la ficha con todos los datos, el estado, un comentario nuevo y el historial; los datos editados se anotan en el historial.
- **Orden**: por fecha y hora de inscripción (orden de llegada); las que no la tienen van al final.
- **Estados**: A la espera / Sin contactar, Plaza asignada, No le interesa. Se cambian desde la tabla o desde la ficha de la persona.
- **Comentarios**: historial compartido con autor y fecha. Los cambios de estado y las plazas asignadas se anotan solos.
- **Asignar plaza**: inscribe a la persona en una o varias actividades de su lista con el mismo alta que el resto de la app (`rosterEnsureActive`: si ya estaba inscrita no se duplica; si estaba de baja se reactiva) y la marca como Plaza asignada. Para inscribir hacen falta nombre y apellidos.

## Código

- `includes/listas_espera.php`: lectura del pegado, de la tabla y del Excel/CSV (`waitlistSpreadsheet`), validación del formulario (`waitlistPersonFromForm`), permisos y utilidades.
- `admin/api/listas_espera/`: `list`, `save`, `delete`, `detail`, `import`, `file` (lee el Excel/CSV), `person` (añadir, editar, eliminar), `assign`.
- `admin/assets/js/waitlist.js` y estilos `.waitlist-*` en `admin/assets/css/admin.css`.
- Test: `php tests/listas_espera_test.php`.
