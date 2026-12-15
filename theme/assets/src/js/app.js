import '../scss/app.scss';

/**
 * Interacciones de front-end de Diario del Norte.
 * El bundle se sirve como <script type="module"> (diferido), así que en
 * lugar de escuchar DOMContentLoaded se comprueba readyState.
 */

function initSubmenu() {
  const more = document.querySelector('.mainnav__menu .menu-item--more');
  if (!more) return;

  const link = more.querySelector(':scope > a');
  const panel = more.querySelector(':scope > .sub-menu');
  if (!link || !panel) return;

  link.setAttribute('aria-haspopup', 'true');
  link.setAttribute('aria-expanded', 'false');

  const open = () => {
    more.classList.add('is-open');
    link.setAttribute('aria-expanded', 'true');
  };
  const close = () => {
    more.classList.remove('is-open');
    link.setAttribute('aria-expanded', 'false');
  };

  link.addEventListener('click', (e) => {
    // El href es "#": en pantallas táctiles el primer toque abre el panel.
    e.preventDefault();
    more.classList.contains('is-open') ? close() : open();
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') close();
  });

  document.addEventListener('click', (e) => {
    if (!more.contains(e.target)) close();
  });

  more.addEventListener('focusout', (e) => {
    if (!more.contains(e.relatedTarget)) close();
  });
}

function initHeroSlider() {
  const slider = document.querySelector('[data-hero-slider]');
  if (!slider) return;

  const slides = Array.from(slider.querySelectorAll('.hero-slide'));
  const dots = Array.from(slider.querySelectorAll('.hero-slider__thumb'));
  if (slides.length < 2) return;

  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  let index = 0;
  let timer = null;

  const show = (n) => {
    index = (n + slides.length) % slides.length;
    slides.forEach((s, i) => {
      const on = i === index;
      s.classList.toggle('is-active', on);
      if (on) { s.removeAttribute('aria-hidden'); } else { s.setAttribute('aria-hidden', 'true'); }
    });
    dots.forEach((d, i) => d.classList.toggle('is-active', i === index));
  };

  const start = () => {
    if (reduce || timer) return;
    timer = window.setInterval(() => show(index + 1), 6000);
  };
  const stop = () => {
    if (timer) { window.clearInterval(timer); timer = null; }
  };

  dots.forEach((dot, i) => {
    dot.addEventListener('click', () => { show(i); stop(); start(); });
  });

  slider.addEventListener('mouseenter', stop);
  slider.addEventListener('mouseleave', start);
  slider.addEventListener('focusin', stop);
  slider.addEventListener('focusout', start);

  start();
}

function initCardSliders() {
  document.querySelectorAll('[data-card-slider]').forEach((slider) => {
    const track = slider.querySelector('.card-slider__track');
    const prev = slider.querySelector('.card-slider__nav--prev');
    const next = slider.querySelector('.card-slider__nav--next');
    if (!track || !prev || !next) return;

    const update = () => {
      const max = track.scrollWidth - track.clientWidth - 2;
      prev.hidden = track.scrollLeft <= 2;
      next.hidden = track.scrollLeft >= max;
    };
    const step = () => Math.max(track.clientWidth * 0.85, 240);

    prev.addEventListener('click', () => track.scrollBy({ left: -step(), behavior: 'smooth' }));
    next.addEventListener('click', () => track.scrollBy({ left: step(), behavior: 'smooth' }));
    track.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    update();
  });
}

function initMoreNews() {
  document.querySelectorAll('[data-more-news]').forEach((wrap) => {
    const btn = wrap.querySelector('[data-more-news-btn]');
    if (!btn) return;

    btn.addEventListener('click', () => {
      wrap.classList.add('is-expanded');
      btn.setAttribute('aria-expanded', 'true');
    });
  });
}

// «Cargar más noticias» del archivo de categoría: pide el siguiente lote
// por REST y lo agrega al final de la cuadrícula, sin recargar la página.
// El botón desaparece solo cuando el servidor avisa que no queda nada más.
function initCategoryMore() {
  const wrap = document.querySelector('[data-cat-more]');
  if (!wrap) return;

  const grid = wrap.querySelector('[data-cat-more-grid]');
  const btn = wrap.querySelector('[data-cat-more-btn]');
  if (!grid || !btn) return;

  let offset = parseInt(btn.dataset.offset, 10) || 0;
  let busy = false;
  const restUrl = btn.dataset.restUrl;
  const termId = btn.dataset.termId;
  const labelDefault = btn.textContent;
  const labelLoading = btn.dataset.labelLoading || labelDefault;

  btn.addEventListener('click', async () => {
    if (busy) return;
    busy = true;
    btn.disabled = true;
    btn.textContent = labelLoading;

    try {
      const url = restUrl + '?term_id=' + encodeURIComponent(termId) + '&offset=' + encodeURIComponent(String(offset));
      const res = await fetch(url, { headers: { Accept: 'application/json' } });
      if (!res.ok) throw new Error('http ' + res.status);
      const data = await res.json();

      if (data.html) grid.insertAdjacentHTML('beforeend', data.html);
      offset += Number(data.count) || 0;

      if (data.has_more) {
        btn.disabled = false;
        btn.textContent = labelDefault;
      } else {
        btn.remove();
      }
    } catch (e) {
      // Sin conexión o el REST no respondió: se deja reintentar.
      btn.disabled = false;
      btn.textContent = labelDefault;
    } finally {
      busy = false;
    }
  });
}

function loadScriptOnce(src) {
  return new Promise((resolve, reject) => {
    if (document.querySelector('script[data-src="' + src + '"]')) { resolve(); return; }
    const s = document.createElement('script');
    s.src = src;
    s.dataset.src = src;
    s.onload = () => resolve();
    s.onerror = () => reject(new Error('load ' + src));
    document.head.appendChild(s);
  });
}

// Visor de la edición impresa: renderiza el PDF con pdf.js dentro de la
// entrada, ajustado al ancho de la pantalla. pdf.js se descarga solo al
// pulsar «Leer en línea». Zoom con − / +.
function initEditionReader() {
  const btn = document.querySelector('[data-edition-reader-toggle]');
  const reader = document.querySelector('[data-edition-reader]');
  if (!btn || !reader) return;

  const pagesEl = reader.querySelector('[data-edition-pages]');
  const levelEl = reader.querySelector('[data-edition-level]');
  const labelShow = btn.textContent;
  const labelHide = btn.dataset.labelHide || labelShow;
  const t = reader.dataset;

  const dpr = Math.min(window.devicePixelRatio || 1, 2);
  let started = false;
  let doc = null;
  let zoom = 1;
  let ratio = 1.29; // ancho/alto de página (tabloide ≈ 0.65, se recalcula)
  let renderT;

  // La portada de la edición ya está en la página (es la página 1): se
  // muestra al instante mientras llega el PDF, en vez de una caja vacía.
  const coverImg = document.querySelector('.edition__cover img');
  function coverClone() {
    if (!coverImg) return null;
    const img = document.createElement('img');
    img.className = 'edition__reader-cover';
    img.src = coverImg.currentSrc || coverImg.src;
    img.alt = '';
    return img;
  }

  function setStatus(html) {
    pagesEl.innerHTML = '<p class="edition__reader-status">' + html + '</p>';
    const cover = coverClone();
    if (cover) pagesEl.appendChild(cover);
  }

  // Carga pdf.js y abre el documento. Se puede adelantar (conexión rápida,
  // o al acercar el dedo / el puntero al botón) para que «Leer en línea»
  // encuentre casi todo listo. Trozos de 256 KB: el servidor tarda ~0,5 s en
  // responder cada petición y con los 64 KB de pdf.js por defecto eran
  // decenas de viajes para abrir la primera página.
  let preparing = null;
  function prepare() {
    if (!preparing) {
      preparing = (async () => {
        if (!window.pdfjsLib) await loadScriptOnce(t.lib);
        const pdfjsLib = window.pdfjsLib;
        pdfjsLib.GlobalWorkerOptions.workerSrc = t.worker;
        const task = pdfjsLib.getDocument({
          url: t.pdf,
          rangeChunkSize: 262144,
          disableAutoFetch: true,
          // Sin «streaming», pdf.js corta la descarga completa apenas el
          // servidor confirma que acepta rangos; con streaming seguía bajando
          // los 7 MB enteros en paralelo y retrasaba la primera página.
          disableStream: true,
        });
        task.onProgress = (p) => {
          if (!p.total || doc) return;
          const status = pagesEl.querySelector('.edition__reader-status');
          if (status) {
            status.textContent =
              (t.i18nLoading || 'Cargando…') + ' ' + Math.min(99, Math.round((p.loaded / p.total) * 100)) + ' %';
          }
        };
        const loaded = await task.promise;
        const first = (await loaded.getPage(1)).getViewport({ scale: 1 });
        return { loaded, ratio: first.width / first.height };
      })();
      preparing.catch(() => {
        preparing = null; // se podrá reintentar al pulsar de nuevo
      });
    }
    return preparing;
  }

  async function start() {
    setStatus(t.i18nLoading || 'Cargando…');
    try {
      const ready = await prepare();
      doc = ready.loaded;
      ratio = ready.ratio;
      build();
    } catch (e) {
      setStatus(
        (t.i18nError || 'No se pudo cargar el visor.') +
          ' <a href="' + t.pdf + '" target="_blank" rel="noopener">' + (t.i18nOpen || 'Abrir el PDF') + '</a>'
      );
    }
  }

  // Calentamiento: el script y el worker (cacheables una semana) se bajan
  // cuando el navegador está libre; el documento, solo con conexión rápida o
  // cuando la persona se acerca al botón.
  const conn = navigator.connection || {};
  const fast = !conn.saveData && (!conn.effectiveType || conn.effectiveType === '4g');
  const warm = () => {
    [t.lib, t.worker].forEach((href) => {
      const l = document.createElement('link');
      l.rel = 'prefetch';
      l.as = 'script';
      l.href = href;
      document.head.appendChild(l);
    });
    if (fast) prepare().catch(() => {});
  };
  (window.requestIdleCallback || ((fn) => window.setTimeout(fn, 1500)))(warm);
  ['pointerenter', 'touchstart'].forEach((ev) =>
    btn.addEventListener(ev, () => prepare().catch(() => {}), { once: true, passive: true })
  );

  // Alto aproximado de una página sin renderizar, para que la barra de
  // desplazamiento sea proporcional y el scroll no salte.
  function placeholderHeight() {
    return Math.round((pagesEl.clientWidth * zoom) / ratio);
  }

  // Mantiene renderizadas solo las páginas cercanas a la que se está
  // viendo (memoria acotada, sin importar cuántas tenga el PDF).
  function prune() {
    const kids = pagesEl.children;
    const mid = pagesEl.scrollTop + pagesEl.clientHeight / 2;
    let acc = 0;
    let center = 1;
    for (let i = 0; i < kids.length; i++) {
      acc += kids[i].offsetHeight;
      center = i + 1;
      if (acc >= mid) break;
    }
    for (let i = 0; i < kids.length; i++) {
      if (kids[i].dataset.rendered && Math.abs(i + 1 - center) > 3) unrender(kids[i]);
    }
    return center;
  }

  function build() {
    pagesEl.innerHTML = '';

    // Primero solo se pide la página que se ve: con una conexión lenta,
    // pedir también la 2 retrasaba la primera. Cuando la 1 ya está pintada
    // se amplía el margen para ir adelantando las siguientes.
    const makeObserver = (margin) =>
      new IntersectionObserver(
        (entries) => {
          entries.forEach((entry) => {
            if (entry.isIntersecting) renderPage(entry.target);
          });
        },
        { root: pagesEl, rootMargin: margin + 'px 0px' }
      );
    let io = makeObserver(0);
    const holders = [];

    for (let n = 1; n <= doc.numPages; n++) {
      const holder = document.createElement('div');
      holder.className = 'edition__reader-page';
      holder.dataset.page = String(n);
      holder.style.height = placeholderHeight() + 'px';
      if (n === 1) {
        const cover = coverClone();
        if (cover) {
          holder.appendChild(cover);
          holder.style.height = 'auto';
        }
      }
      pagesEl.appendChild(holder);
      holders.push(holder);
      io.observe(holder);
    }
    reader._widen = () => {
      io.disconnect();
      io = makeObserver(900);
      holders.forEach((h) => io.observe(h));
    };

    let pruneT;
    pagesEl.addEventListener(
      'scroll',
      () => {
        clearTimeout(pruneT);
        pruneT = setTimeout(prune, 400);
      },
      { passive: true }
    );

    reader._rerender = () => {
      clearTimeout(renderT);
      renderT = setTimeout(() => {
        const ph = placeholderHeight() + 'px';
        const view = pagesEl.getBoundingClientRect();
        pagesEl.querySelectorAll('.edition__reader-page').forEach((h) => {
          unrender(h);
          h.style.height = ph;
          const r = h.getBoundingClientRect();
          if (r.bottom > view.top - 1200 && r.top < view.bottom + 1200) renderPage(h);
        });
      }, 250);
    };
  }

  function unrender(holder) {
    if (!holder.dataset.rendered) return;
    holder._job = null;
    holder.innerHTML = '';
    delete holder.dataset.rendered;
    holder.style.height = placeholderHeight() + 'px';
  }

  async function renderPage(holder) {
    if (holder.dataset.rendered || !doc) return;
    holder.dataset.rendered = '1';
    const page = await doc.getPage(Number(holder.dataset.page));
    const cssWidth = pagesEl.clientWidth * zoom;
    const unit = page.getViewport({ scale: 1 });
    const viewport = page.getViewport({ scale: (cssWidth / unit.width) * dpr });
    const canvas = document.createElement('canvas');
    canvas.width = Math.floor(viewport.width);
    canvas.height = Math.floor(viewport.height);
    canvas.style.width = cssWidth + 'px';
    canvas.style.height = 'auto';
    holder._job = canvas;
    try {
      await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
      // Si mientras tanto se cambió el zoom o se descartó la página, este
      // resultado ya no sirve.
      if (holder._job !== canvas) return;
      holder.innerHTML = '';
      holder.style.height = 'auto';
      holder.appendChild(canvas);
      if (reader._widen && !reader._widened) {
        reader._widened = true;
        reader._widen();
      }
    } catch (e) {
      if (holder._job === canvas) delete holder.dataset.rendered;
    }
  }

  function setZoom(next) {
    zoom = Math.min(3, Math.max(1, Math.round(next * 4) / 4));
    if (levelEl) levelEl.textContent = Math.round(zoom * 100) + ' %';
    if (reader._rerender) reader._rerender();
  }

  reader.querySelectorAll('[data-edition-zoom]').forEach((b) => {
    b.addEventListener('click', () => setZoom(zoom + (b.dataset.editionZoom === 'in' ? 0.25 : -0.25)));
  });

  window.addEventListener('resize', () => {
    if (reader._rerender) reader._rerender();
  });

  btn.addEventListener('click', () => {
    const willOpen = reader.hidden;
    reader.hidden = !willOpen;
    btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    btn.textContent = willOpen ? labelHide : labelShow;
    if (willOpen) {
      reader.scrollIntoView({ behavior: 'smooth', block: 'start' });
      if (!started) {
        started = true;
        start();
      }
    }
  });
}

function initShareCopy() {
  const btn = document.querySelector('.article__share-copy');
  if (!btn) return;

  const url = btn.dataset.url || window.location.href;

  btn.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(url);
    } catch (err) {
      const tmp = document.createElement('input');
      tmp.value = url;
      document.body.appendChild(tmp);
      tmp.select();
      document.execCommand('copy');
      tmp.remove();
    }
    btn.classList.add('is-copied');
    window.setTimeout(() => btn.classList.remove('is-copied'), 1600);
  });
}

function initBarPanels(barSelector, pairs) {
  const bar = document.querySelector(barSelector);
  if (!bar) return;

  const panels = pairs
    .map(([btnSel, panelId]) => ({
      btn: bar.querySelector(btnSel),
      panel: document.getElementById(panelId),
    }))
    .filter((p) => p.btn && p.panel);

  const setOpen = (pair, open) => {
    pair.panel.hidden = !open;
    pair.btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) {
      const field = pair.panel.querySelector('input');
      if (field) field.focus({ preventScroll: true });
    }
  };
  const closeAll = () => panels.forEach((p) => setOpen(p, false));

  panels.forEach((pair) => {
    pair.btn.addEventListener('click', () => {
      const willOpen = pair.panel.hidden;
      closeAll();
      if (willOpen) setOpen(pair, true);
    });
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeAll();
  });
  document.addEventListener('click', (e) => {
    if (!bar.contains(e.target)) closeAll();
  });
}

// Aviso inmediato al tocar un enlace: una barra roja fina arriba de la
// pantalla. La página nueva tarda lo que tarda el servidor en responder y,
// sin aviso, parece que el toque no hizo nada (sobre todo en la app).
function initNavFeedback() {
  const root = document.documentElement;
  document.addEventListener('click', (e) => {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const a = e.target.closest && e.target.closest('a[href]');
    if (!a || (a.target && a.target !== '_self') || a.hasAttribute('download')) return;
    let url;
    try {
      url = new URL(a.href, window.location.href);
    } catch (err) {
      return;
    }
    if (url.origin !== window.location.origin || !/^https?:$/.test(url.protocol)) return;
    if (url.pathname === window.location.pathname && url.search === window.location.search) return; // ancla o misma página
    // El aviso solo se ve si la navegación de verdad empieza.
    window.setTimeout(() => {
      if (!e.defaultPrevented) root.classList.add('is-navigating');
    }, 0);
  });
  // Al volver con «atrás» la página puede salir de la caché con el aviso puesto.
  window.addEventListener('pageshow', () => root.classList.remove('is-navigating'));
}

function boot() {
  initNavFeedback();
  initSubmenu();
  initBarPanels('.topbar', [
    ['[data-drawer-toggle]', 'topbar-drawer'],
    ['[data-search-toggle]', 'topbar-search'],
    ['[data-account-toggle]', 'topbar-account'],
  ]);
  initBarPanels('.masthead', [
    ['[data-search-toggle]', 'masthead-search'],
  ]);
  initBarPanels('.mainnav', [['[data-account-toggle]', 'mainnav-account']]);
  initHeroSlider();
  initCardSliders();
  initMoreNews();
  initCategoryMore();
  initEditionReader();
  initShareCopy();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', boot);
} else {
  boot();
}
