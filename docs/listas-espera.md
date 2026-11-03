# Listas de espera

Listas compartidas por los coordinadores (admins asignados al centro) y los superadmins. Se abren desde el botón **Listas de espera** de la página del centro (`admin/center.php`).

## Despliegue

Aplicar `migrations/20261103_listas_espera.up.sql` (crea cinco tablas nuevas; no modifica las existentes). Requiere que ya estén aplicadas las migraciones de ediciones (`retirada_at` en `actividades`). Para revertir: `20261103_listas_espera.down.sql`.

## Funcionamiento

- **Crear lista**: nombre + actividades a las que aplica. Si una actividad ya tiene otra lista, se avisa pero se permite.
- **Editar / mover**: cambiar las actividades de la lista (p. ej. al empezar el curso nuevo). Las personas y su historial se conservan. Las actividades finalizadas siguen apareciendo mientras alguna lista las use.
- **Pegar listado**: se copian las filas de la hoja de respuestas del formulario de Google con la fila de cabecera. Las columnas se reconocen por su nombre (Marca temporal, Nombre, Apellidos, Fecha de nacimiento, Nombre padre/madre/tutor, Piscina, Teléfono, Email). Antes de añadir se muestra una vista previa con avisos (fechas que no se entienden, filas sin nombre). Volver a pegar la hoja entera no duplica: una solicitud es la misma si coinciden nombre, apellidos y marca temporal.
- **Orden**: por marca temporal (orden de llegada); las filas sin marca van al final.
- **Estados**: A la espera / Sin contactar, Plaza asignada, No le interesa. Se cambian desde la tabla o desde la ficha de la persona.
- **Comentarios**: historial compartido con autor y fecha. Los cambios de estado y las plazas asignadas se anotan solos.
- **Asignar plaza**: inscribe a la persona en una o varias actividades de su lista con el mismo alta que el resto de la app (`rosterEnsureActive`: si ya estaba inscrita no se duplica; si estaba de baja se reactiva) y la marca como Plaza asignada.

## Código

- `includes/listas_espera.php`: lectura del pegado, permisos y utilidades.
- `admin/api/listas_espera/`: `list`, `save`, `delete`, `detail`, `import`, `person`, `assign`.
- `admin/assets/js/waitlist.js` y estilos `.waitlist-*` en `admin/assets/css/admin.css`.
- Test: `php tests/listas_espera_test.php`.
