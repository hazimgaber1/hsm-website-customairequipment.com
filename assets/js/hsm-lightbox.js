/* HSM photo lightbox. Clicking a photo opens a larger copy on the same page instead of a new tab.
   Works on links that point at an image file and on content photos (not logos, icons or tiny images).
   Esc or the X closes it, arrow keys or swipe step through the photos on the page.
   Opt out on any element (or a parent) with data-no-lightbox. Ctrl/Cmd-click still opens a new tab. */
(function () {
  'use strict';
  if (window.hsmLightbox || typeof HTMLDialogElement !== 'function') return;
  var api = window.hsmLightbox = {};

  var IMG_URL = /\.(jpe?g|png|webp|gif|avif)(\?[^#]*)?(#.*)?$/i;
  var SKIP = '[data-no-lightbox],[data-zoom],[data-zoomable],.no-lightbox,header,nav,footer,button,[role="button"],label,select';
  var NOT_PHOTO = /(^|[^a-z])(logo|icon|avatar|badge|emoji|sprite|favicon|flag|spinner|loader)([^a-z]|$)/i;
  var MIN = 140;
  var dlg, img, cap, count, prevB, nextB, items = [], idx = 0, opener = null, tx = null;

  function css() {
    var s = document.createElement('style');
    s.textContent =
      '.hsm-lb{position:fixed;inset:0;border:0;padding:0;margin:0;width:100%;height:100%;max-width:100%;max-height:100%;box-sizing:border-box;background:rgba(10,12,16,.92);color:#fff}' +
      '.hsm-lb::backdrop{background:rgba(10,12,16,.92)}' +
      '.hsm-lb-in{position:relative;width:100%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;box-sizing:border-box;padding:56px 16px 16px}' +
      '.hsm-lb-img{max-width:min(100%,1600px);max-height:calc(100% - 48px);object-fit:contain;border-radius:4px;box-shadow:0 8px 40px rgba(0,0,0,.5);background:#222;cursor:zoom-out}' +
      '.hsm-lb-cap{margin:12px 0 0;max-width:900px;text-align:center;font:15px/1.4 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:#e8e8e8}' +
      '.hsm-lb-count{opacity:.7;margin-left:6px;white-space:nowrap}' +
      '.hsm-lb-btn{position:absolute;border:0;background:rgba(255,255,255,.14);color:#fff;width:44px;height:44px;border-radius:50%;font:28px/44px system-ui,sans-serif;text-align:center;cursor:pointer;padding:0}' +
      '.hsm-lb-btn:hover,.hsm-lb-btn:focus-visible{background:rgba(255,255,255,.3);outline:2px solid #fff;outline-offset:2px}' +
      '.hsm-lb-close{top:8px;right:8px}.hsm-lb-prev{left:8px;top:50%;margin-top:-22px}.hsm-lb-next{right:8px;top:50%;margin-top:-22px}' +
      '.hsm-lb-btn[hidden]{display:none}html.hsm-lb-open{overflow:hidden}' +
      '@media (max-width:640px){.hsm-lb-in{padding:52px 4px 8px}.hsm-lb-prev,.hsm-lb-next{top:auto;bottom:10px;margin:0}.hsm-lb-img{max-height:calc(100% - 96px)}}';
    document.head.appendChild(s);
  }

  function build() {
    css();
    dlg = document.createElement('dialog');
    dlg.className = 'hsm-lb';
    dlg.setAttribute('aria-label', 'Photo viewer');
    dlg.innerHTML = '<div class="hsm-lb-in">' +
      '<button type="button" class="hsm-lb-btn hsm-lb-close" aria-label="Close photo">&times;</button>' +
      '<button type="button" class="hsm-lb-btn hsm-lb-prev" aria-label="Previous photo">&#8249;</button>' +
      '<img class="hsm-lb-img" alt="">' +
      '<button type="button" class="hsm-lb-btn hsm-lb-next" aria-label="Next photo">&#8250;</button>' +
      '<p class="hsm-lb-cap"><span class="hsm-lb-text"></span><span class="hsm-lb-count"></span></p></div>';
    document.body.appendChild(dlg);
    img = dlg.querySelector('.hsm-lb-img');
    cap = dlg.querySelector('.hsm-lb-text');
    count = dlg.querySelector('.hsm-lb-count');
    prevB = dlg.querySelector('.hsm-lb-prev');
    nextB = dlg.querySelector('.hsm-lb-next');
    dlg.querySelector('.hsm-lb-close').addEventListener('click', close);
    prevB.addEventListener('click', function () { show(idx - 1); });
    nextB.addEventListener('click', function () { show(idx + 1); });
    img.addEventListener('click', close);
    dlg.addEventListener('click', function (e) {
      if (e.target === dlg || e.target.classList.contains('hsm-lb-in')) close();
    });
    dlg.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowLeft') { e.preventDefault(); show(idx - 1); }
      else if (e.key === 'ArrowRight') { e.preventDefault(); show(idx + 1); }
    });
    dlg.addEventListener('touchstart', function (e) { tx = e.touches.length === 1 ? e.touches[0].clientX : null; }, { passive: true });
    dlg.addEventListener('touchend', function (e) {
      if (tx === null || !e.changedTouches.length) return;
      var dx = e.changedTouches[0].clientX - tx; tx = null;
      if (Math.abs(dx) > 50) show(idx + (dx < 0 ? 1 : -1));
    });
    dlg.addEventListener('close', function () {
      img.removeAttribute('src');
      document.documentElement.classList.remove('hsm-lb-open');
      if (opener && opener.focus) opener.focus();
    });
  }

  function close() { if (dlg && dlg.open) dlg.close(); }

  function biggestFromSrcset(ss) {
    var best = null, bw = 0;
    (ss || '').split(',').forEach(function (part) {
      var p = part.trim().split(/\s+/), w = parseFloat(p[1]) || 1;
      if (p[0] && w >= bw) { bw = w; best = p[0]; }
    });
    return best;
  }

  function isPhotoImg(im) {
    if (!im || im.tagName !== 'IMG' || im.closest(SKIP) || im.closest('a[href]')) return false;
    if (im.hasAttribute('onclick') || im.hasAttribute('usemap')) return false;
    if (im.getAttribute('aria-hidden') === 'true' || im.getAttribute('role') === 'presentation') return false;
    var src = im.currentSrc || im.src || '';
    if (!src || /^data:/i.test(src) || /\.svg(\?|#|$)/i.test(src)) return false;
    if (NOT_PHOTO.test((im.className || '') + ' ' + (im.id || '') + ' ' + src)) return false;
    var pos = getComputedStyle(im).position;
    if (pos === 'absolute' || pos === 'fixed') return false; /* background-style hero images sit behind text */
    var r = im.getBoundingClientRect();
    if (r.width < MIN || r.height < MIN * 0.5) return false;
    if (im.naturalWidth && im.naturalWidth < MIN) return false;
    return true;
  }

  function isPhotoLink(a) {
    if (!a || a.tagName !== 'A' || !a.href || a.hasAttribute('download')) return false;
    if (a.closest('[data-no-lightbox],[data-zoom],.no-lightbox')) return false;
    var u;
    try { u = new URL(a.href, location.href); } catch (e) { return false; }
    return /^https?:$/.test(u.protocol) && IMG_URL.test(u.pathname) && !/\/wiki\/|\/File:/i.test(u.pathname);
  }

  function entry(el) {
    var src, text = '', inner;
    if (el.tagName === 'A') {
      src = el.href;
      inner = el.querySelector('img');
      text = el.getAttribute('data-caption') || el.title || (inner && inner.alt) || '';
    } else {
      src = el.getAttribute('data-full') || el.getAttribute('data-large') || biggestFromSrcset(el.getAttribute('srcset')) || el.currentSrc || el.src;
      text = el.getAttribute('data-caption') || el.alt || '';
    }
    if (!text) {
      var fig = el.closest('figure'), fc = fig && fig.querySelector('figcaption');
      if (fc) text = fc.textContent;
    }
    return { el: el, src: src, text: (text || '').replace(/\s+/g, ' ').trim() };
  }

  function collect() {
    var list = [], seen = {};
    document.querySelectorAll('a[href], img').forEach(function (el) {
      if (el.tagName === 'A' ? !isPhotoLink(el) : !isPhotoImg(el)) return;
      var e = entry(el);
      if (seen[e.src]) return;
      seen[e.src] = 1; list.push(e);
    });
    return list;
  }

  function show(i) {
    if (!items.length) return;
    idx = (i + items.length) % items.length;
    var it = items[idx];
    img.src = it.src;
    img.alt = it.text;
    cap.textContent = it.text;
    count.textContent = items.length > 1 ? (idx + 1) + ' / ' + items.length : '';
    prevB.hidden = nextB.hidden = items.length < 2;
  }

  function open(el) {
    if (!dlg) build();
    opener = el;
    items = collect();
    var e = entry(el), at = -1;
    items.forEach(function (it, n) { if (at < 0 && (it.el === el || it.src === e.src)) at = n; });
    if (at < 0) { items.unshift(e); at = 0; }
    show(at);
    document.documentElement.classList.add('hsm-lb-open');
    dlg.showModal();
  }

  api.photos = function () { return collect().length; };
  api.open = open;

  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    var t = e.target;
    if (!t || !t.closest || (dlg && dlg.contains(t))) return;
    var a = t.closest('a[href]');
    if (a) {
      if (!isPhotoLink(a)) return;
    } else if (!isPhotoImg(t)) return;
    e.preventDefault();
    open(a || t);
  });

  document.addEventListener('mouseover', function (e) {
    var t = e.target;
    if (t && t.tagName === 'IMG' && !t.hasAttribute('data-hsm-lb') && isPhotoImg(t)) {
      t.setAttribute('data-hsm-lb', '');
      t.style.cursor = 'zoom-in';
    }
  });
})();
