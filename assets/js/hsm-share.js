/*
 * Share links for every public page: a row above the footer, and a "Share" button under the page title on
 * inner pages (products, articles, guides...). Plain links only: nothing loads from the networks until a visitor clicks.
 * No dependencies; brings its own CSS; English, French and Spanish.
 *
 * Never shown on private pages: anything marked noindex, sign-in forms, carts, checkouts, accounts and links with a token.
 * Turn it off on a page with <html data-no-share> (or on any element around the title for just the title button).
 * data-public on the script tag: a password field on the page (a sign-up form on the home page) does not make it private.
 * data-hash on the script tag: the part after # is a page of its own on this site, so keep it in the shared link.
 */
(function () {
  'use strict';
  if (window.hsmShare) return;
  window.hsmShare = true;

  var script = document.currentScript;
  var keepHash = !!(script && script.hasAttribute('data-hash'));
  var publicForms = !!(script && script.hasAttribute('data-public'));
  var root = document.documentElement;

  var TEXT = {
    en: { share: 'Share', site: 'Share this site', page: 'Share this page', product: 'Share this product', article: 'Share this article', course: 'Share this course', book: 'Share this book', on: 'Share on ', email: 'Share by email', copy: 'Copy link', copied: 'Link copied', opens: ' (opens in a new tab)' },
    fr: { share: 'Partager', site: 'Partager ce site', page: 'Partager cette page', product: 'Partager ce produit', article: 'Partager cet article', course: 'Partager ce cours', book: 'Partager ce livre', on: 'Partager sur ', email: 'Partager par courriel', copy: 'Copier le lien', copied: 'Lien copié', opens: ' (nouvel onglet)' },
    es: { share: 'Compartir', site: 'Compartir este sitio', page: 'Compartir esta página', product: 'Compartir este producto', article: 'Compartir este artículo', course: 'Compartir este curso', book: 'Compartir este libro', on: 'Compartir en ', email: 'Compartir por correo', copy: 'Copiar enlace', copied: 'Enlace copiado', opens: ' (se abre en otra pestaña)' }
  };
  var t = TEXT[(root.lang || 'en').slice(0, 2).toLowerCase()] || TEXT.en;

  var ICONS = {
    share: '<g fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 10.5 6.8-4M8.6 13.5l6.8 4"/></g>',
    facebook: '<path fill="currentColor" d="M13.5 22v-8.2h2.8l.4-3.2h-3.2V8.5c0-.9.3-1.6 1.6-1.6h1.7V4.1c-.3 0-1.3-.1-2.5-.1-2.4 0-4.1 1.5-4.1 4.2v2.4H7.5v3.2h2.7V22z"/>',
    x: '<path fill="currentColor" d="M17.8 3h3.1l-6.8 7.7L22 21h-6.2l-4.9-6.4L5.3 21H2.2l7.2-8.3L1.9 3h6.4l4.4 5.8zm-1.1 16.2h1.7L7.4 4.7H5.6z"/>',
    linkedin: '<path fill="currentColor" d="M4.98 3.5a2.25 2.25 0 1 1 0 4.5 2.25 2.25 0 0 1 0-4.5ZM3 9.5h4V21H3zM9.5 9.5h3.8v1.6h.1c.5-1 1.8-2 3.8-2 4 0 4.8 2.6 4.8 6V21h-4v-5.2c0-1.3 0-2.9-1.8-2.9s-2.1 1.4-2.1 2.8V21h-4z"/>',
    whatsapp: '<path d="M12 3a9 9 0 0 0-7.7 13.6L3 21l4.5-1.2A9 9 0 1 0 12 3Z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path fill="currentColor" d="M8.8 7.4c-.9.5-1.3 1.4-1.1 2.5.5 2.9 3.5 6 6.4 6.5 1.1.2 2.1-.2 2.6-1.1.2-.4.1-.7-.2-.9l-1.7-1c-.3-.2-.7-.1-.9.2l-.5.6c-1.3-.5-2.4-1.6-2.9-2.9l.6-.5c.3-.2.4-.6.2-.9l-1-1.7c-.3-.4-.9-.9-1.5-.8Z"/>',
    email: '<path d="M3 5.5h18v13H3zM3.5 6l8.5 7 8.5-7" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>',
    copy: '<path d="M10 14a4.5 4.5 0 0 0 6.5.2l3-3a4.5 4.5 0 0 0-6.4-6.4l-1.5 1.5M14 10a4.5 4.5 0 0 0-6.5-.2l-3 3a4.5 4.5 0 0 0 6.4 6.4l1.5-1.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
  };
  var NETWORKS = [
    ['facebook', 'Facebook', function (u) { return 'https://www.facebook.com/sharer/sharer.php?u=' + u; }],
    ['x', 'X', function (u, s) { return 'https://x.com/intent/tweet?url=' + u + '&text=' + s; }],
    ['linkedin', 'LinkedIn', function (u) { return 'https://www.linkedin.com/sharing/share-offsite/?url=' + u; }],
    ['whatsapp', 'WhatsApp', function (u, s) { return 'https://wa.me/?text=' + s + '%20' + u; }]
  ];

  // Whole path segments only, so /order-of-operations or /payroll-guide still get share links.
  var PRIVATE = /(^|\/)(admin|login|log-in|logout|signin|sign-in|signup|sign-up|register|account|my-account|dashboard|portal|cart|basket|checkout|pay|payment|orders?|invoice|receipt|password|forgot|forgot-password|reset|reset-password|verify|confirm|unsubscribe|thanks|thank-you|success|connexion|inscription|compte|panier|commande|paiement|merci|iniciar-sesion|registro|cuenta|carrito|pedido|pago|gracias)(\.php|\.html)?(\/|$)/i;
  var LEGAL = /(^|\/)(privacy|privacy-policy|terms|terms-of-use|terms-of-service|legal|confidentialite|conditions|privacidad|terminos|404)(\.php|\.html)?\/?$/i;
  var TOKEN = /[?&](token|key|sig|signature|session|session_id|auth)=/i;
  var TRACKING = /^(utm_.*|gclid|gbraid|wbraid|gad_.*|fbclid|msclkid|mc_.*|_gl|_ga)$/i;

  function seen(el) { var r = el.getBoundingClientRect(); return r.width > 2 && r.height > 2; }

  function privateHash() { return PRIVATE.test(location.hash.replace(/^#\/?/, '/')); }

  function isPrivate() {
    var robots = document.querySelector('meta[name="robots" i]');
    if (root.hasAttribute('data-no-share') || (robots && /noindex/i.test(robots.content))) return true;
    if (PRIVATE.test(location.pathname) || TOKEN.test(location.search)) return true;
    return !publicForms && [].some.call(document.querySelectorAll('input[type=password]'), seen);
  }

  /** The address to share: the page's own canonical address when it gives one, without ad and tracking codes. */
  function pageUrl() {
    var here = new URL(location.href), link = document.querySelector('link[rel="canonical"]');
    var out = here;
    try {
      var c = link && new URL(link.href);
      // A canonical that points somewhere else (another host, or the home page from an inner page) is not this page.
      if (c && c.host === here.host && (c.pathname !== '/' || here.pathname === '/')) out = c;
    } catch (e) { /* bad canonical: use the address bar */ }
    if (out === here) Array.from(here.searchParams.keys()).forEach(function (k) { if (TRACKING.test(k)) here.searchParams.delete(k); });
    // One-page sites: #/cart and the like are private too, so share the site itself from there.
    out.hash = keepHash && !privateHash() ? location.hash : '';
    return out.href;
  }

  function pageTitle() {
    var og = !keepHash && document.querySelector('meta[property="og:title"]');
    return ((og && og.content) || document.title || location.hostname).trim();
  }

  function isHome() {
    if (keepHash && location.hash.length > 1) return false;
    return /^\/((fr|es|ca|us|en)\/?)?(index\.(php|html))?$/i.test(location.pathname) && !/[?&](p|page|id|slug)=/i.test(location.search);
  }

  /** What this page is, for the row's heading. */
  function kind() {
    if (isHome()) return 'site';
    var og = document.querySelector('meta[property="og:type"]'), found = og ? og.content : '';
    document.querySelectorAll('script[type="application/ld+json"]').forEach(function (s) {
      try {
        var d = JSON.parse(s.textContent);
        [].concat(d['@graph'] || d).forEach(function (n) { if (n && n['@type']) found += ' ' + [].concat(n['@type']).join(' '); });
      } catch (e) { /* not valid JSON: ignore */ }
    });
    if (/\bproduct\b/i.test(found)) return 'product';
    if (/\bCourse\b/.test(found)) return 'course';
    if (/\bbook\b/i.test(found)) return 'book';
    if (/\b(\w*Article|BlogPosting)\b/i.test(found)) return 'article';
    return 'page';
  }

  function track(method) {
    if (typeof window.gtag === 'function') window.gtag('event', 'share', { method: method, content_type: kind(), item_id: location.pathname });
  }

  function icon(name) { return '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">' + ICONS[name] + '</svg>'; }

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
    return new Promise(function (ok, fail) {
      var a = document.createElement('textarea');
      a.value = text; a.style.cssText = 'position:fixed;top:0;opacity:0';
      document.body.appendChild(a); a.select();
      var done = document.execCommand('copy');
      a.remove();
      if (done) ok(); else fail();
    });
  }

  /** The set of links. Addresses are filled in when used, because one-page sites change them without a reload. */
  function links() {
    var box = document.createElement('span');
    box.className = 'hsm-share-links';
    function fill() {
      var u = encodeURIComponent(pageUrl()), s = encodeURIComponent(pageTitle());
      box.querySelectorAll('a').forEach(function (a) { a.href = a.hsmUrl(u, s); });
    }
    function add(tag, name, label) {
      var el = document.createElement(tag);
      el.innerHTML = icon(name);
      el.title = label;
      el.setAttribute('aria-label', label);
      box.appendChild(el);
      return el;
    }
    NETWORKS.forEach(function (n) {
      var a = add('a', n[0], t.on + n[1]);
      a.setAttribute('aria-label', t.on + n[1] + t.opens);
      a.target = '_blank'; a.rel = 'noopener nofollow';
      a.hsmUrl = n[2];
      a.addEventListener('click', function () { track(n[0]); });
    });
    var mail = add('a', 'email', t.email);
    mail.hsmUrl = function (u, s) { return 'mailto:?subject=' + s + '&body=' + s + '%0A' + u; };
    mail.addEventListener('click', function () { track('email'); });
    var copy = add('button', 'copy', t.copy), note = document.createElement('span');
    copy.type = 'button';
    note.className = 'hsm-share-note';
    note.setAttribute('role', 'status');
    copy.addEventListener('click', function () {
      var url = pageUrl();
      copyText(url).then(function () {
        note.textContent = t.copied; track('copy');
        setTimeout(function () { note.textContent = ''; }, 2500);
      }, function () { window.prompt(t.copy, url); });
    });
    box.appendChild(note);
    fill();
    ['pointerenter', 'focusin', 'touchstart'].forEach(function (ev) { box.addEventListener(ev, fill, { passive: true }); });
    return box;
  }

  function css() {
    var s = document.createElement('style');
    // Text colour comes from the page (or its title), so the links suit light and dark sites alike.
    s.textContent =
      '.hsm-share,.hsm-share-top{font-size:15px;line-height:1.4;letter-spacing:normal;text-transform:none;font-weight:400}' +
      '.hsm-share{box-sizing:border-box;width:100%;max-width:1200px;margin:0 auto;padding:28px 20px;display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:10px 16px;clear:both;flex:none;grid-column:1/-1}' +
      '.hsm-share-label{font-weight:600}' +
      '.hsm-share-top{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:12px 0 16px;padding:0;max-width:none}' +
      '.hsm-share-links{display:inline-flex;flex-wrap:wrap;align-items:center;gap:6px}.hsm-share-links[hidden]{display:none}' +
      '.hsm-share-links a,.hsm-share-links button,.hsm-share-open{all:unset;box-sizing:border-box;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:7px;height:40px;min-width:40px;border:1px solid;border-color:color-mix(in srgb,currentColor 35%,transparent);border-radius:20px;color:inherit;font:inherit;transition:background-color .15s}' +
      '.hsm-share-open{padding:0 15px 0 12px;font-weight:600;height:36px}' +
      '.hsm-share-links a:hover,.hsm-share-links button:hover,.hsm-share-open:hover{background-color:color-mix(in srgb,currentColor 14%,transparent)}' +
      '.hsm-share-links a:focus-visible,.hsm-share-links button:focus-visible,.hsm-share-open:focus-visible{outline:2px solid currentColor;outline-offset:2px}' +
      '.hsm-share svg,.hsm-share-top svg{display:block;width:20px;height:20px;flex:none;margin:0}' +
      '.hsm-share-note{font-size:14px}.hsm-share-note:empty{display:none}' +
      '@media print{.hsm-share,.hsm-share-top{display:none!important}}';
    document.head.appendChild(s);
  }

  function rgb(c) { var m = /rgba?\(([^)]+)\)/.exec(c); if (!m) return null; m = m[1].split(/[ ,/]+/).map(Number); return m.length > 3 && m[3] < 0.5 ? null : m; }
  function light(c) { return c ? (0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]) / 255 : 1; }

  /** Above the footer: heading and all the links. */
  function bottomRow() {
    var row = document.createElement('section');
    row.className = 'hsm-share';
    var label = document.createElement('span');
    label.className = 'hsm-share-label';
    label.textContent = t[kind()];
    row.setAttribute('aria-label', t.share);
    row.appendChild(label);
    row.appendChild(links());
    var footers = [].filter.call(document.querySelectorAll('footer'), function (f) { return !f.closest('main,article,section,dialog,blockquote,aside,form') && seen(f); });
    var foot = footers[footers.length - 1];
    if (foot) foot.parentNode.insertBefore(row, foot);
    else (document.querySelector('main') || document.body).appendChild(row);
    // The page's text colour can be meant for a different background than the one behind the row.
    var bg = null;
    for (var el = row.parentElement; el && !bg; el = el.parentElement) bg = rgb(getComputedStyle(el).backgroundColor);
    if (Math.abs(light(bg) - light(rgb(getComputedStyle(row).color))) < 0.4) row.style.color = light(bg) > 0.5 ? '#1f2937' : '#f3f4f6';
    return label;
  }

  /** Under the page title: one "Share" button that opens the phone's own share sheet, or shows the links beside it. */
  function topButton() {
    document.querySelectorAll('.hsm-share-top').forEach(function (el) { el.remove(); });
    if (isHome() || (keepHash && privateHash()) || LEGAL.test(location.pathname)) return;
    var h1 = [].filter.call(document.querySelectorAll('h1'), function (h) { return seen(h) && !h.closest('nav,footer,dialog,a,[data-no-share]'); })[0];
    if (!h1) return;
    // Only where a new line under the title is safe: not when the title sits in a row or grid with other things.
    var p = getComputedStyle(h1.parentElement);
    if (!(/^(block|flow-root|list-item)$/.test(p.display) || (p.display === 'flex' && /^column/.test(p.flexDirection)))) return;
    var bar = document.createElement('div'), open = document.createElement('button'), set = links(), h = getComputedStyle(h1);
    bar.className = 'hsm-share-top';
    // Follow the title: same colour, same side, same layer when the title sits on top of a photo or video.
    var ink = rgb(h.color);
    if (ink && h.webkitTextFillColor === h.color) bar.style.color = h.color;
    if (h.textAlign === 'center' || p.alignItems === 'center') bar.style.justifyContent = 'center';
    if (h.position !== 'static') { bar.style.position = 'relative'; bar.style.zIndex = h.zIndex; }
    open.type = 'button';
    open.className = 'hsm-share-open';
    open.innerHTML = icon('share') + '<span>' + t.share + '</span>';
    open.setAttribute('aria-expanded', 'false');
    set.hidden = true;
    open.addEventListener('click', function () {
      if (navigator.share && window.matchMedia('(pointer: coarse)').matches) {
        navigator.share({ title: pageTitle(), url: pageUrl() }).then(function () { track('device'); }, function (e) { if (e.name !== 'AbortError') show(true); });
      } else show(set.hidden);
    });
    function show(on) { set.hidden = !on; open.setAttribute('aria-expanded', String(on)); }
    bar.appendChild(open); bar.appendChild(set);
    h1.insertAdjacentElement('afterend', bar);
    // A title that is centred as a narrower column inside its box: give the button the same column.
    if (Math.abs(bar.getBoundingClientRect().left - h1.getBoundingClientRect().left) > 2 && h.maxWidth !== 'none') {
      bar.style.maxWidth = h.maxWidth; bar.style.marginLeft = bar.style.marginRight = 'auto';
      bar.style.boxSizing = h.boxSizing;
    }
    bar.style.paddingLeft = h.paddingLeft; bar.style.paddingRight = h.paddingRight;
  }

  function start() {
    if (isPrivate()) return;
    css();
    var label = bottomRow();
    topButton();
    if (keepHash) window.addEventListener('hashchange', function () { setTimeout(function () { label.textContent = t[kind()]; topButton(); }, 60); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
