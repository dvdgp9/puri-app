// Guía de uso: filtro por rol, ampliación de capturas y botón de vuelta al índice.
(function () {
  var body = document.body;
  var botones = document.querySelectorAll('.guia-filtro button');
  var conRoles = document.querySelectorAll('[data-roles]');

  function mostrar(perfil) {
    botones.forEach(function (b) {
      var activo = b.getAttribute('data-perfil') === perfil;
      b.classList.toggle('activo', activo);
      b.setAttribute('aria-pressed', activo ? 'true' : 'false');
    });
    conRoles.forEach(function (el) {
      var roles = el.getAttribute('data-roles').split(' ');
      el.classList.toggle('oculto', perfil !== 'todos' && roles.indexOf(perfil) === -1);
    });
  }
  botones.forEach(function (b) {
    b.addEventListener('click', function () { mostrar(b.getAttribute('data-perfil')); });
  });
  var inicial = body.getAttribute('data-perfil') || 'monitor';
  // Si se entra con un enlace a un apartado de otro rol, se muestran todos
  var destino = location.hash ? document.getElementById(location.hash.slice(1)) : null;
  if (destino && destino.hasAttribute('data-roles') && destino.getAttribute('data-roles').split(' ').indexOf(inicial) === -1) {
    inicial = 'todos';
  }
  mostrar(inicial);
  if (destino) destino.scrollIntoView();

  // Ampliar capturas. En el móvil, las de ordenador se abren a tamaño real y se pueden desplazar.
  var zoom = document.querySelector('.guia-zoom');
  var zoomImg = zoom.querySelector('img');
  function cerrar() { zoom.hidden = true; zoomImg.removeAttribute('src'); body.style.overflow = ''; }
  document.querySelectorAll('.guia-zoom-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var img = btn.querySelector('img');
      var src = img.currentSrc || img.src;
      var real = window.innerWidth < 768 && src.indexOf('-m.jpg') === -1;
      zoomImg.src = src;
      zoomImg.alt = img.alt;
      zoomImg.style.width = real ? Math.round(img.naturalWidth / 1.5) + 'px' : '';
      zoom.classList.toggle('real', real);
      zoom.hidden = false;
      body.style.overflow = 'hidden';
      zoom.scrollTop = 0;
      zoom.scrollLeft = 0;
    });
  });
  zoom.addEventListener('click', function (e) {
    // En tamaño real se deja desplazar sin cerrar al tocar la imagen
    if (e.target === zoomImg && zoom.classList.contains('real')) return;
    cerrar();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !zoom.hidden) cerrar(); });

  var subir = document.querySelector('.guia-subir');
  function revisar() { subir.classList.toggle('visible', window.scrollY > 700); }
  window.addEventListener('scroll', revisar, { passive: true });
  revisar();
})();
