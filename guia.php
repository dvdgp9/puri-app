<?php
// Guía de uso de Puri, con capturas de cada paso. La ven monitores y administradores.
// Los apartados van marcados por rol; por defecto se muestran los del rol de quien entra.
// Los del superadministrador solo existen en la página si quien la abre lo es.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$esAdmin = !empty($_SESSION['admin_logged_in']) && isset($_SESSION['admin_role']);
// Lo del superadministrador (apartados, filtro y etiquetas) solo se envía a los superadministradores.
$esSuper = $esAdmin && $_SESSION['admin_role'] === 'superadmin';
$perfilInicial = 'monitor';
$volver = ['index.php', 'Volver a Puri'];
if ($esAdmin) {
    $perfilInicial = $esSuper ? 'super' : 'admin';
    $volver = ['admin/dashboard.php', 'Volver al panel'];
} elseif (!empty($_SESSION['centro_id'])) {
    $volver = ['instalaciones.php', 'Volver a Puri'];
}

$h = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

$perfiles = [
    'todos' => 'Todos los apartados',
    'monitor' => 'Monitor',
    'admin' => 'Administrador',
    'super' => 'Superadministrador',
];
$etiquetas = [
    'monitor' => ['Monitor', 'rol-monitor'],
    'admin' => ['Administrador', 'rol-admin'],
    'super' => ['Superadministrador', 'rol-super'],
];

$apartados = [
    ['organizacion', '00', 'Cómo está organizado Puri', ['monitor', 'admin', 'super']],
    ['acceso-monitor', '01', 'Entrar como monitor', ['monitor']],
    ['actividades', '02', 'Instalaciones y actividades', ['monitor']],
    ['pasar-lista', '03', 'Pasar lista', ['monitor']],
    ['observaciones', '04', 'Observaciones de la sesión', ['monitor']],
    ['aforo', '05', 'Actividades de aforo', ['monitor']],
    ['evaluar', '06', 'Hacer una evaluación', ['monitor']],
    ['acceso-admin', '07', 'Entrar al panel de administración', ['admin', 'super']],
    ['escritorio', '08', 'El escritorio', ['admin', 'super']],
    ['centros', '09', 'Centros e instalaciones', ['admin', 'super']],
    ['crear-actividad', '10', 'Crear y editar actividades', ['admin', 'super']],
    ['participantes', '11', 'Participantes de una actividad', ['admin', 'super']],
    ['cargar-datos', '12', 'Cargar datos y nuevos cursos', ['admin', 'super']],
    ['evaluaciones', '13', 'Evaluaciones y series', ['admin', 'super']],
    ['listas-espera', '14', 'Listas de espera', ['admin', 'super']],
    ['informes', '15', 'Informes y resumen de asistencia', ['admin', 'super']],
    ['buscar', '16', 'Buscar participantes', ['admin', 'super']],
    ['mi-cuenta', '17', 'Mi cuenta', ['admin', 'super']],
    ['administradores', '18', 'Administradores', ['super']],
    ['activar-listas', '19', 'Activar las listas de espera de un centro', ['super']],
];
if (!$esSuper) {
    unset($perfiles['super'], $etiquetas['super']);
    $apartados = array_values(array_filter(array_map(
        fn ($a) => [$a[0], $a[1], $a[2], array_values(array_diff($a[3], ['super']))],
        $apartados
    ), fn ($a) => $a[3] !== []));
}

/** Etiquetas de rol de un apartado. */
$roles = function (array $lista) use ($etiquetas, $h): string {
    $html = '';
    foreach ($lista as $r) {
        [$texto, $clase] = $etiquetas[$r];
        $html .= '<span class="guia-rol ' . $clase . '">' . $h($texto) . '</span>';
    }
    return $html;
};

/** Captura con pie; se amplía con un clic. Si existe la versión «-m», se usa en pantallas estrechas. */
$fig = function (string $archivo, string $alt, string $pie = '', bool $estrecha = false) use ($h): string {
    $dir = __DIR__ . '/public/assets/images/guia/';
    $url = 'public/assets/images/guia/';
    // Escritorio a 1,5x y móvil («-m») a 2x: se muestran como mucho a su tamaño real.
    $dim = function (string $f, float $escala) use ($dir): string {
        $t = @getimagesize($dir . $f);
        return $t ? ' width="' . (int) round($t[0] / $escala) . '" height="' . (int) round($t[1] / $escala) . '"' : '';
    };
    $movil = preg_replace('/\.jpg$/', '-m.jpg', $archivo);
    $fuente = is_file($dir . $movil)
        ? '<source media="(max-width: 767px)" srcset="' . $h($url . $movil) . '"' . $dim($movil, 2) . '>'
        : '';
    return '<figure class="guia-fig' . ($estrecha ? ' guia-fig-estrecha' : '') . '">'
        . '<button type="button" class="guia-zoom-btn" aria-label="Ampliar captura">'
        . '<picture>' . $fuente
        . '<img src="' . $h($url . $archivo) . '" alt="' . $h($alt) . '"' . $dim($archivo, 1.5) . ' loading="lazy">'
        . '</picture></button>'
        . ($pie !== '' ? '<figcaption>' . $pie . '</figcaption>' : '')
        . '</figure>';
};

$visible = fn (array $r): string => implode(' ', $r);
$cab = function (string $id) use ($apartados, $roles, $visible, $h): string {
    foreach ($apartados as [$aid, $num, $titulo, $r]) {
        if ($aid !== $id) continue;
        return '<section id="' . $aid . '" class="guia-apartado" data-roles="' . $visible($r) . '">'
            . '<header class="guia-apartado-cab"><span class="guia-num">' . $num . '</span>'
            . '<div><h2>' . $h($titulo) . '</h2><div class="guia-roles">' . $roles($r) . '</div></div></header>';
    }
    return '';
};
$pasos = function (array $lista): string {
    $html = '<ol class="guia-pasos">';
    foreach ($lista as $i => $p) {
        $html .= '<li><span class="guia-paso-n">' . ($i + 1) . '</span><div>' . $p . '</div></li>';
    }
    return $html . '</ol>';
};
$nota = fn (string $html, string $tipo = 'info'): string => '<div class="guia-nota guia-nota-' . $tipo . '">' . $html . '</div>';
$ui = fn (string $t): string => '<span class="guia-ui">' . $t . '</span>';
$donde = fn (string $camino): string => '<p class="guia-donde"><strong>Dónde está:</strong> ' . $camino . '</p>';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Guía de uso - Puri</title>
    <link rel="icon" type="image/png" href="public/assets/images/favicon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="public/assets/css/guia.css?v=<?= (int) @filemtime(__DIR__ . '/public/assets/css/guia.css') ?>">
</head>
<body data-perfil="<?= $h($perfilInicial) ?>">

<header class="guia-barra">
    <a class="guia-marca" href="<?= $h($volver[0]) ?>"><span class="guia-logo">P</span><span>Puri</span></a>
    <a class="guia-volver" href="<?= $h($volver[0]) ?>">&larr; <?= $h($volver[1]) ?></a>
</header>

<main class="guia">
    <div class="guia-intro">
        <p class="guia-antetitulo">Guía de uso</p>
        <h1>Cómo usar Puri, apartado por apartado</h1>
        <p>Qué hay en cada pantalla y cómo se hace cada cosa, con capturas de cada paso. Por defecto ves los apartados de tu rol; puedes cambiarlo aquí debajo. Toca o haz clic en cualquier captura para verla más grande.</p>
    </div>

    <div class="guia-filtro" role="group" aria-label="Mostrar apartados de">
        <span>Mostrar:</span>
        <?php foreach ($perfiles as $clave => $nombre): ?>
        <button type="button" data-perfil="<?= $clave ?>"><?= $h($nombre) ?></button>
        <?php endforeach; ?>
    </div>

    <nav id="indice" class="guia-indice" aria-label="Índice de la guía">
        <p>En esta guía</p>
        <ol>
            <?php foreach ($apartados as [$aid, $num, $titulo, $r]): ?>
            <li data-roles="<?= $visible($r) ?>"><a href="#<?= $aid ?>"><span><?= $num ?></span><?= $h($titulo) ?></a></li>
            <?php endforeach; ?>
        </ol>
    </nav>

<!-- 00 ─────────────────────────────────────────── -->
<?= $cab('organizacion') ?>
    <p>Puri sirve para <strong>pasar lista</strong> en las actividades de los centros deportivos y sacar después los <strong>informes de asistencia</strong>. Toda la información se ordena en cuatro niveles:</p>
    <div class="guia-niveles">
        <div><span>1</span><strong>Centro</strong><small>Por ejemplo, Centro Deportivo Municipal</small></div>
        <div><span>2</span><strong>Instalación</strong><small>Un espacio del centro: Piscina cubierta</small></div>
        <div><span>3</span><strong>Actividad</strong><small>Una clase con días y horario: Natación infantil G1</small></div>
        <div><span>4</span><strong>Participante</strong><small>Cada persona inscrita en la actividad</small></div>
    </div>

    <h3>Dos tipos de actividad</h3>
    <div class="guia-tabla">
        <div><strong>Control de asistencia</strong><span>Tiene una lista de inscritos y el monitor marca quién viene. Para clases con grupo cerrado: natación, pilates, aquagym…</span></div>
        <div><strong>Aforo</strong><span>No hay lista: solo se anota cuántas personas hay. Para accesos libres: nado libre, sala de musculación…</span></div>
    </div>

    <h3>Qué puede hacer cada rol</h3>
    <div class="guia-tabla">
        <div><strong>Monitor</strong><span>Entra con la <strong>contraseña del centro</strong> (no tiene usuario propio). Pasa lista, escribe observaciones, anota el aforo y hace las evaluaciones.</span></div>
        <div><strong>Administrador</strong><span>Tiene usuario propio y gestiona <strong>sus centros asignados</strong>: instalaciones, actividades, participantes, evaluaciones, listas de espera e informes.</span></div>
        <?php if ($esSuper): ?>
        <div><strong>Superadministrador</strong><span>Lo mismo en <strong>todos los centros</strong>, y además crea administradores, elimina centros, instalaciones y actividades, y activa las listas de espera.</span></div>
        <?php endif; ?>
    </div>
    <?= $nota('Puri funciona igual en el móvil que en el ordenador. Los monitores suelen usarlo en el móvil, junto a la piscina o la pista; en esta guía, si la abres desde el móvil, verás las capturas de móvil.') ?>
</section>

<!-- 01 ─────────────────────────────────────────── -->
<?= $cab('acceso-monitor') ?>
    <p>Los monitores entran con la contraseña del centro, que es la misma para todo el equipo. Si no la tienes, pídesela a tu coordinador.</p>
    <?= $pasos([
        'Abre Puri en el navegador, en la dirección que te haya dado tu coordinador. Puedes guardarla en la pantalla de inicio del móvil para tenerla a mano.',
        'En ' . $ui('Lugar de Trabajo') . ' elige tu centro.',
        'Escribe la contraseña del centro y pulsa ' . $ui('Acceder') . '.',
    ]) ?>
    <?= $fig('m01-acceso.jpg', 'Pantalla de acceso de monitores con el centro elegido y la contraseña', 'Pantalla de inicio: elige el centro y escribe su contraseña.') ?>
    <?= $nota('Si la contraseña no funciona, puede que la hayan cambiado: pregunta a tu coordinador. Los monitores no pueden cambiarla desde Puri.', 'aviso') ?>
</section>

<!-- 02 ─────────────────────────────────────────── -->
<?= $cab('actividades') ?>
    <p>Después de entrar verás las <strong>instalaciones</strong> del centro. Toca la tuya para ver sus <strong>actividades</strong>.</p>
    <?= $fig('m02-instalaciones.jpg', 'Lista de instalaciones del centro', 'Instalaciones del centro. Puedes buscar por nombre u ordenarlas.') ?>
    <p>Las actividades se agrupan en <strong>Activas</strong> (en curso), <strong>Programadas</strong> (empiezan más adelante) y <strong>Finalizadas</strong>. Cada tarjeta muestra los días, el horario y las fechas. Con el filtro de arriba puedes buscar por nombre, por fecha de inicio o por días de la semana.</p>
    <?= $fig('m03-actividades.jpg', 'Actividades de la Piscina cubierta agrupadas en activas y programadas', 'Actividades de una instalación. Toca una para pasar lista.') ?>
    <h3>Volver atrás y enlaces directos</h3>
    <p>El botón <?= $ui('Volver a…') ?> de arriba te lleva al inicio, a las instalaciones o a las actividades. También puedes usar la ruta de enlaces que hay encima del nombre de la actividad.</p>
    <?= $fig('m09-volver-a.jpg', 'Ventana Navegación del botón Volver a', 'Desde aquí también se abre esta guía.', true) ?>
    <?= $nota('Dentro de cada actividad está el botón ' . $ui('Copiar enlace a actividad') . '. Guárdalo en favoritos o pásalo al equipo: abre directamente la lista de esa clase (si no has entrado, primero te pedirá la contraseña del centro).') ?>
    <?= $nota('Si el centro tiene varios cursos (ediciones), arriba aparece el selector ' . $ui('Edición') . '. Normalmente ya está elegido el curso actual.') ?>
</section>

<!-- 03 ─────────────────────────────────────────── -->
<?= $cab('pasar-lista') ?>
    <?= $pasos([
        'Entra en la actividad. Arriba verás su nombre, horario y fechas.',
        'Comprueba la ' . $ui('Fecha de asistencia') . '. Al entrar es la de hoy; si pasas lista de otro día, cámbiala (no se pueden elegir fechas futuras).',
        'Para cada persona marca ' . $ui('Presente') . ' (✓) o ' . $ui('Ausente') . ' (✕). Todos empiezan como ausentes.',
        'Abajo se actualiza el resumen: total, cuántos asisten y cuántos no.',
    ]) ?>
    <?= $fig('m04-pasar-lista.jpg', 'Lista de una actividad con casi todos marcados como presentes', 'Lista de Natación infantil G1 con diez presentes y dos ausentes.') ?>
    <?= $nota('<strong>La asistencia se guarda sola</strong> en cuanto tocas Presente o Ausente; no hace falta pulsar ningún botón. Si te equivocas, vuelve a tocar el botón correcto.') ?>
    <?= $nota('En la lista solo salen las personas inscritas en la fecha elegida. Si falta alguien o sobra alguien, avisa a tu coordinador para que actualice el listado.', 'aviso') ?>
</section>

<!-- 04 ─────────────────────────────────────────── -->
<?= $cab('observaciones') ?>
    <p>Al final de la lista hay un recuadro para anotar cualquier incidencia de la sesión: el agua estaba fría, alguien se fue antes, se cambió de calle…</p>
    <?= $pasos([
        'Escribe el comentario en ' . $ui('Observaciones de la sesión') . '.',
        'Pulsa ' . $ui('Registrar con comentarios') . '.',
    ]) ?>
    <?= $fig('m05-observaciones.jpg', 'Recuadro de observaciones con un comentario escrito', 'Observaciones de la sesión y el botón para guardarlas.') ?>
    <?= $nota('A diferencia de la asistencia, <strong>las observaciones solo se guardan al pulsar el botón</strong>. Si sales sin pulsarlo, el comentario se pierde.', 'aviso') ?>
    <?= $nota('Cuando guardas una observación nueva, Puri envía un correo con el texto a los administradores del centro que tienen correo de avisos.') ?>
</section>

<!-- 05 ─────────────────────────────────────────── -->
<?= $cab('aforo') ?>
    <p>En las actividades de aforo (llevan la etiqueta <?= $ui('Aforo') ?>) no hay lista de nombres: solo se cuenta cuánta gente hay.</p>
    <?= $pasos([
        'Comprueba la ' . $ui('Fecha') . ' y la ' . $ui('Hora') . ' (la hora se propone redondeada al cuarto de hora).',
        'Escribe el número de personas en ' . $ui('Nº Personas') . '.',
        'Pulsa ' . $ui('Registrar') . '. El recuento aparece debajo, en ' . $ui('Registros de hoy') . '.',
    ]) ?>
    <?= $fig('m06-aforo.jpg', 'Pantalla de aforo con 18 personas escritas y dos registros de hoy', 'Puedes hacer varios recuentos al día, por ejemplo uno por franja horaria.') ?>
</section>

<!-- 06 ─────────────────────────────────────────── -->
<?= $cab('evaluar') ?>
    <p>Cuando el coordinador programa una evaluación (por ejemplo, cronometrar 25 m), aparece en la actividad un recuadro <?= $ui('Evaluaciones') ?> con el período en que se puede hacer.</p>
    <?= $pasos([
        'En la lista de la actividad, pulsa ' . $ui('Realizar') . ' en la evaluación.',
        'Comprueba la ' . $ui('Fecha de realización') . ' (dentro del período, nunca futura) y pulsa ' . $ui('Empezar') . '.',
        'Para cada persona escribe el resultado y pulsa ' . $ui('Guardar') . '. Si no se ha podido evaluar (no ha venido, lesión…), pulsa ' . $ui('Sin evaluar') . '.',
        'Cuando hayas terminado con todos, pulsa ' . $ui('Finalizar evaluación') . '.',
    ]) ?>
    <?= $fig('m07-evaluacion-empezar.jpg', 'Recuadro de evaluaciones con la fecha de realización y el botón Empezar', 'Al pulsar Realizar se pide la fecha en que se hace la prueba.') ?>
    <?= $fig('m08-evaluacion.jpg', 'Pantalla de la evaluación con resultados guardados por participante', 'Resultados de la Prueba de 25 m: cada fila se guarda por separado.') ?>
    <?= $nota('El desplegable ' . $ui('=') . ' delante del número permite anotar «más de» (' . $ui('&gt;') . ') o «menos de» (' . $ui('&lt;') . '), por ejemplo si alguien no llega a la marca mínima. Con ' . $ui('Pendientes') . ' ves solo a quien te falta.') ?>
    <?= $nota('Puedes salir y seguir más tarde con ' . $ui('Continuar') . ' mientras no la finalices. <strong>Una vez finalizada ya no se puede cambiar</strong>: solo un administrador puede corregirla o reabrirla.', 'aviso') ?>
</section>

<!-- 07 ─────────────────────────────────────────── -->
<?= $cab('acceso-admin') ?>
    <p>El panel de administración tiene su propia entrada, con usuario y contraseña personales.</p>
    <?= $pasos([
        'Abre la dirección del panel (la de Puri terminada en <code>/admin</code>).',
        'Escribe tu ' . $ui('Usuario') . ' y tu ' . $ui('Contraseña') . '.',
        'Si es tu ordenador, marca ' . $ui('Recordarme por 60 días') . ' para no tener que entrar cada vez.',
        'Pulsa ' . $ui('Iniciar Sesión') . '.',
    ]) ?>
    <?= $fig('a01-login.jpg', 'Pantalla de acceso al panel de administración', '', true) ?>
    <?= $nota('No marques «Recordarme» en ordenadores compartidos. Para salir, abre el menú con tu nombre (arriba a la derecha) y pulsa ' . $ui('Cerrar Sesión') . '.', 'aviso') ?>
</section>

<!-- 08 ─────────────────────────────────────────── -->
<?= $cab('escritorio') ?>
    <p>El escritorio es la pantalla principal del panel. Arriba tienes los totales (centros, instalaciones, actividades y % de asistencia), debajo la lista de tus <strong>centros</strong> y al final los accesos rápidos.</p>
    <?= $fig('a02-escritorio.jpg', 'Escritorio del panel de administración', 'Escritorio de un administrador con un centro asignado.') ?>
    <p>En la barra de arriba están <?= $ui('Informes') ?>, <?= $ui('Buscar') ?>, <?= $ui('Añadir') ?> y el menú con tu usuario (<?= $ui('Mi Cuenta') ?>, <?= $ui('Guía de uso') ?> y <?= $ui('Cerrar Sesión') ?>). El botón <?= $ui('Añadir') ?> abre esta ventana para crear cualquier cosa sin tener que entrar antes en el centro:</p>
    <?= $fig('a03-anadir.jpg', 'Ventana Qué quieres crear con centro, instalación, actividad, participante y subida en lote', '', true) ?>
    <?= $donde('toca un centro para entrar en él; desde ahí, una instalación; y desde ahí, una actividad. La ruta de enlaces de arriba (Escritorio / Centro / Instalación) sirve para volver.') ?>
</section>

<!-- 09 ─────────────────────────────────────────── -->
<?= $cab('centros') ?>
    <p>La ficha de un centro muestra sus totales y la lista de <strong>instalaciones</strong>, con cuántas actividades, inscritos y asistencias tiene cada una.</p>
    <?= $fig('a04-centro.jpg', 'Ficha del centro con sus instalaciones', 'Ficha del centro: arriba los botones Listas de espera, Cargar datos y Editar.') ?>
    <?= $pasos([
        'Para crear una instalación pulsa ' . $ui('+ Nueva Instalación') . ', escribe el nombre y guarda.',
        'Para cambiar el nombre, o desactivar una instalación que ya no se usa, abre el menú ' . $ui('…') . ' de su fila.',
        'Para cambiar el nombre o la dirección del centro, pulsa ' . $ui('Editar') . ' arriba a la derecha.',
    ]) ?>
    <?= $fig('a05-menu-instalacion.jpg', 'Menú de una instalación con Editar y Desactivar', 'Menú … de una instalación.') ?>
    <?= $nota('Una instalación desactivada deja de salir a los monitores, pero se conserva todo su historial. <strong>Eliminar</strong> (centros, instalaciones o actividades) solo lo puede hacer un superadministrador, y borra también sus datos.', 'aviso') ?>
    <?= $nota('Crear un centro nuevo (botón ' . $ui('+ Añadir Centro') . ' del escritorio) incluye ponerle la contraseña que usarán sus monitores.') ?>
</section>

<!-- 10 ─────────────────────────────────────────── -->
<?= $cab('crear-actividad') ?>
    <p>Dentro de una instalación verás sus actividades, con el horario, las plazas y cuántas listas se han pasado en los últimos 28 días.</p>
    <?= $fig('a06-instalacion.jpg', 'Ficha de la instalación con su lista de actividades', 'Actividades de la Piscina cubierta.') ?>
    <?= $pasos([
        'Pulsa ' . $ui('+ Nueva Actividad') . '.',
        'Escribe el nombre y, si hay varios grupos de la misma actividad, el ' . $ui('Grupo') . ' (G1, G2, Avanzado…).',
        'Elige el ' . $ui('Tipo de control') . ': ' . $ui('Control de asistencia') . ' (con lista de inscritos) o aforo (solo número de personas).',
        'Si quieres, indica las ' . $ui('Plazas máximas') . '. Se usan en el resumen de asistencia para calcular el % de ocupación: inscritos sobre plazas (en aforo, es el aforo máximo).',
        'Marca los días de la semana, las horas y las fechas de inicio y fin, y pulsa ' . $ui('Crear Actividad') . '.',
    ]) ?>
    <?= $fig('a07-nueva-actividad.jpg', 'Formulario Nueva Actividad', '', true) ?>
    <?= $nota('Para corregir una actividad, usa el menú ' . $ui('…') . ' de su fila o el botón ' . $ui('Editar') . ' dentro de la actividad. Si la fecha de inicio es futura, sale como «programada»; cuando pasa la fecha de fin, como «finalizada».') ?>
</section>

<!-- 11 ─────────────────────────────────────────── -->
<?= $cab('participantes') ?>
    <p>Dentro de una actividad, la pestaña <?= $ui('Participantes') ?> muestra a cada persona con su % de asistencia y los días que ha venido. En la cabecera se ven las plazas ocupadas (por ejemplo, «12 / 15 plazas»).</p>
    <?= $fig('a08-actividad.jpg', 'Ficha de la actividad con la lista de participantes y su porcentaje de asistencia', 'Participantes de Natación infantil G1.') ?>

    <h3>Añadir participantes</h3>
    <?= $pasos([
        'Pulsa ' . $ui('+ Añadir Participantes') . '.',
        'En ' . $ui('Añadir Manual') . ' escribe nombre y apellidos (usa ' . $ui('+ Añadir fila') . ' para varias personas; también puedes pegar dos columnas copiadas de Excel).',
        'Pulsa ' . $ui('Inscribir Participante') . '.',
    ]) ?>
    <?= $fig('a10-anadir-participantes.jpg', 'Ventana Añadir Participantes, pestaña Añadir Manual', '', true) ?>

    <h3>Actualizar el listado con un archivo (cada mes)</h3>
    <p>En la pestaña <?= $ui('Subir CSV') ?> subes el listado de la actividad (columnas <strong>Nombre</strong> y <strong>Apellidos</strong>; hay una plantilla para descargar). Elige qué contiene el archivo:</p>
    <ul class="guia-lista">
        <li><strong>Listado completo de este mes</strong>: se mantiene quien aparece, se inscribe a los nuevos y se desactiva a quien falta, sin perder su historial.</li>
        <li><strong>Solo altas o reincorporaciones</strong>: añade o reactiva personas y no desactiva a nadie.</li>
    </ul>
    <p>Antes de guardar, <?= $ui('Revisar cambios') ?> muestra quién sigue, quién entra, quién vuelve y quién se desactivará.</p>
    <?= $fig('a11-subir-csv.jpg', 'Pestaña Subir CSV con las dos opciones de archivo', '', true) ?>

    <h3>Dar de baja y otras opciones</h3>
    <p>En el menú <?= $ui('…') ?> de cada persona puedes cambiar su nombre con <?= $ui('Editar') ?> o darla de baja con <?= $ui('Desactivar') ?>. <?= $ui('Desactivar listado') ?> da de baja a todo el grupo a la vez. Con <?= $ui('Mostrar desactivados') ?> vuelves a ver a las personas dadas de baja.</p>
    <?= $fig('a09-menu-participante.jpg', 'Menú de un participante con Editar y Desactivar') ?>
    <?= $nota('Desactivar no borra nada: las asistencias y evaluaciones siguen en los informes. Si la persona vuelve con el mismo nombre y apellidos, se reactiva su registro.') ?>
    <p>El botón <?= $ui('Periodo') ?> cambia las fechas con las que se calcula el % de asistencia de la lista (por defecto, desde el inicio de la actividad hasta hoy).</p>
    <?= $fig('a12-periodo.jpg', 'Ventana Periodo de asistencias', '', true) ?>
</section>

<!-- 12 ─────────────────────────────────────────── -->
<?= $cab('cargar-datos') ?>
    <p><?= $ui('Cargar datos') ?> (en la ficha del centro o en <?= $ui('Añadir') ?> → <?= $ui('Subida en Lote') ?>) crea de una vez instalaciones, actividades y participantes desde un Excel o CSV. Es la forma cómoda de empezar un centro o de preparar un curso nuevo.</p>
    <?= $pasos([
        'Elige el centro y ' . $ui('¿Qué quieres hacer?') . ':<br><strong>Añadir datos al curso actual</strong> (lo normal: nadie se da de baja), <strong>Actualizar el listado completo del curso</strong> (quien no está en el archivo se da de baja) o <strong>Crear nueva edición / renovación</strong> (un curso nuevo, separado del anterior).',
        'Selecciona el Excel o CSV, o pega los datos en ' . $ui('Pegar o corregir datos manualmente') . '.',
        'Pulsa ' . $ui('Revisar listado') . ': verás qué se crea, qué cambia y en qué edición.',
        'Si todo está bien, pulsa ' . $ui('Guardar datos') . ' (o ' . $ui('Crear edición') . ').',
    ]) ?>
    <?= $fig('a13-cargar-datos.jpg', 'Ventana Cargar datos', '', true) ?>
    <?= $nota('Las ediciones separan los cursos (por ejemplo, 2026-27 y 2027-28) sin perder el histórico. Cuando un centro tiene varias, aparece el selector ' . $ui('Edición') . ' en sus pantallas y en las de los monitores.') ?>
    <?= $nota('Los centros de Sabadell tienen además la opción ' . $ui('Listado del Ayuntamiento de Sabadell') . ', que carga el PDF municipal. Solo la ven las cuentas con el permiso «Importar listados de Sabadell».') ?>
</section>

<!-- 13 ─────────────────────────────────────────── -->
<?= $cab('evaluaciones') ?>
    <p>En la pestaña <?= $ui('Evaluaciones') ?> de una actividad se programan pruebas para que los monitores anoten resultados (tiempos, repeticiones, distancias…).</p>
    <?= $fig('a14-evaluaciones.jpg', 'Pestaña Evaluaciones de una actividad', 'Evaluación puntual en curso con sus botones Ver resultados, Editar y Archivar.') ?>

    <h3>Evaluación puntual</h3>
    <?= $pasos([
        'Pulsa ' . $ui('Evaluación puntual') . '.',
        'Ponle nombre y unas ' . $ui('Indicaciones para el monitor') . '.',
        'Indica el ' . $ui('Periodo disponible') . ': el monitor elegirá el día real dentro de esas fechas.',
        'En ' . $ui('Dato que se registrará') . ' pon el nombre, el formato (número entero, decimal, duración o texto corto) y la unidad.',
        'Pulsa ' . $ui('Guardar evaluación') . '.',
    ]) ?>
    <?= $fig('a15-evaluacion-puntual.jpg', 'Formulario Nueva evaluación', '', true) ?>

    <h3>Series (Día de los retos o trimestral)</h3>
    <p><?= $ui('Nueva serie') ?> repite las mismas pruebas cada mes (<?= $ui('Día de los retos') ?>) o cada tres meses (<?= $ui('Evaluación trimestral') ?>). Indica el primer período, hasta cuándo se repite, a qué actividades se asigna (esta, varias, toda la instalación o todo el centro) y las pruebas.</p>
    <?= $fig('a16-nueva-serie.jpg', 'Formulario Nueva serie de evaluaciones', '', true) ?>
    <?= $nota('La serie se asigna a las actividades que existen al crearla. Para cambiar las pruebas de los próximos ciclos, archiva la serie y crea otra. ' . $ui('Ver progresión') . ' muestra la evolución de cada persona ciclo a ciclo.') ?>

    <h3>Ver y corregir resultados</h3>
    <p><?= $ui('Ver resultados') ?> abre lo que ha anotado el monitor. Desde ahí puedes corregir un valor o pulsar <?= $ui('Reabrir para el monitor') ?> si la finalizó antes de tiempo.</p>
    <?= $fig('a17-resultados.jpg', 'Resultados de la Prueba de 25 m', '', true) ?>
</section>

<!-- 14 ─────────────────────────────────────────── -->
<?= $cab('listas-espera') ?>
    <p>Las listas de espera guardan a las personas que quieren plaza en una actividad llena. Se abren con el botón <?= $ui('Listas de espera') ?> de la ficha del centro (solo aparece si el superadministrador las ha activado en ese centro).</p>
    <?= $fig('a18-listas-espera.jpg', 'Ventana Listas de espera con varias personas', 'Lista «Natación infantil 2026-27», que sirve para los grupos G1 y G2.') ?>
    <?= $pasos([
        'Crea una lista con ' . $ui('+ Nueva lista') . ' y elige a qué actividades sirve.',
        'Añade personas una a una con ' . $ui('+ Añadir persona') . ', o muchas a la vez con ' . $ui('Cargar personas') . ' (Excel o CSV, por ejemplo el de un formulario de Google).',
        'Con ' . $ui('Editar') . ' cambias los datos, el estado (a la espera, contactada, no le interesa…) y añades comentarios, que quedan en el historial.',
        'Cuando haya hueco, pulsa ' . $ui('Asignar plaza') . ', marca la actividad y pulsa ' . $ui('Inscribir') . ': la persona pasa a la lista de la actividad desde hoy.',
    ]) ?>
    <?= $fig('a19-persona.jpg', 'Ficha de una persona en la lista de espera', '', true) ?>
    <?= $fig('a20-asignar-plaza.jpg', 'Ventana Asignar plaza', '', true) ?>
    <?= $fig('a21-cargar-personas.jpg', 'Ventana Cargar personas', 'Cargar personas: selecciona el archivo, revisa la tabla y añade.', true) ?>
    <?= $nota('No hay ningún dato obligatorio, pero cada persona necesita al menos nombre, apellidos, teléfono o email. Para asignar plaza sí hacen falta nombre y apellidos.') ?>
</section>

<!-- 15 ─────────────────────────────────────────── -->
<?= $cab('informes') ?>
    <?= $pasos([
        'Pulsa ' . $ui('Informes') . ' en la barra de arriba.',
        'Elige el centro y marca una o varias instalaciones (' . $ui('✓ Todas') . ' las marca todas).',
        'Marca las actividades, hasta 50 (puedes buscarlas por nombre o instalación, o filtrarlas por activas o finalizadas).',
        'Elige las fechas. Aparece una vista previa del resumen: media de asistentes, % de asistencia y % de ocupación.',
        'Pulsa ' . $ui('Generar Informes') . ' para descargar las listas de asistencia (un solo Excel con todas las actividades en la misma pestaña, una debajo de otra, con una X en cada día que vino cada persona), o ' . $ui('Descargar resumen') . ' para el resumen con medias y porcentajes.',
    ]) ?>
    <?= $fig('a22-informes.jpg', 'Pantalla de informes con actividades elegidas y la vista previa del resumen', 'Informes de septiembre y octubre con la vista previa del resumen.') ?>
    <?= $nota('El resumen trae una pestaña por mes, cada una con una tabla limpia (una fila por actividad o grupo, sin títulos ni celdas combinadas) para poder hacer tablas dinámicas: instalación, actividad, grupo, tipo, plazas, inscritos, asistentes de cada día, total, días con datos, media, % de asistencia (asistentes sobre los inscritos, es decir, sobre las plazas ocupadas) y % de ocupación (inscritos sobre plazas máximas). Las actividades de aforo van en la misma tabla con el tipo «Aforo».') ?>
</section>

<!-- 16 ─────────────────────────────────────────── -->
<?= $cab('buscar') ?>
    <p><?= $ui('Buscar') ?> encuentra a una persona por nombre o apellidos en todos tus centros, y te dice en qué actividad, instalación y centro está.</p>
    <?= $fig('a23-buscar.jpg', 'Búsqueda de participantes con tres resultados', 'Buscando «Gómez».') ?>
</section>

<!-- 17 ─────────────────────────────────────────── -->
<?= $cab('mi-cuenta') ?>
    <p>En el menú con tu usuario → <?= $ui('Mi Cuenta') ?> ves tu rol y tus centros asignados, y puedes <strong>cambiar tu contraseña</strong> (mínimo 8 caracteres).</p>
    <?= $fig('a24-mi-cuenta.jpg', 'Pantalla Mi Cuenta') ?>
</section>

<?php if ($esSuper): ?>
<!-- 18 ─────────────────────────────────────────── -->
<?= $cab('administradores') ?>
    <p>Solo los superadministradores ven el botón <?= $ui('Administradores') ?> en el escritorio.</p>
    <?= $fig('a25-escritorio-super.jpg', 'Escritorio de un superadministrador con el botón Administradores', 'El superadministrador ve todos los centros.') ?>
    <?= $pasos([
        'Pulsa ' . $ui('+ Nuevo Administrador') . '.',
        'Escribe nombre, apellidos, ' . $ui('Correo de avisos') . ' (ahí recibirá las observaciones de sus centros), usuario y contraseña.',
        'Elige el rol: ' . $ui('Admin') . ' (solo sus centros) o ' . $ui('Superadmin') . ' (todo).',
        'Marca sus ' . $ui('Centros asignados') . ' y pulsa ' . $ui('Crear Administrador') . '.',
    ]) ?>
    <?= $fig('a27-nuevo-admin.jpg', 'Formulario Nuevo Administrador', '', true) ?>
    <?= $nota('Los avisos de observaciones solo llegan a quien está asignado al centro y tiene correo; un superadministrador sin asignación no los recibe. La casilla ' . $ui('Importar listados de Sabadell') . ' da acceso a la carga del PDF municipal.') ?>
</section>

<!-- 19 ─────────────────────────────────────────── -->
<?= $cab('activar-listas') ?>
    <p>Las listas de espera solo aparecen en los centros que las tienen activadas.</p>
    <?= $pasos([
        'Entra en el centro y pulsa ' . $ui('Editar') . '.',
        'Marca ' . $ui('Listas de espera activadas') . ' y pulsa ' . $ui('Guardar cambios') . '.',
    ]) ?>
    <?= $fig('a28-editar-centro.jpg', 'Ventana Editar Centro con la casilla Listas de espera activadas', 'Esta casilla solo la ven los superadministradores.', true) ?>
</section>
<?php endif; ?>

    <p class="guia-pie">¿Algo no funciona como dice la guía? Coméntaselo a tu coordinador.</p>
</main>

<a href="#indice" class="guia-subir" aria-label="Volver al índice"><span aria-hidden="true">&uarr;</span><span class="guia-subir-txt"> Índice</span></a>

<div class="guia-zoom" hidden>
    <button type="button" class="guia-zoom-cerrar">Cerrar ✕</button>
    <img alt="">
</div>

<script src="public/assets/js/guia.js?v=<?= (int) @filemtime(__DIR__ . '/public/assets/js/guia.js') ?>"></script>
</body>
</html>
