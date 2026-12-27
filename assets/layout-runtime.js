/*
 * PowerPub advanced layout runtime (v2). Local creatives only.
 * - Never evaluates or injects HTML: every node is built with createElement + textContent.
 * - Never creates <script> elements, never loads AdSense/Adsterra, never reports network fill.
 * - Runs alongside the legacy runtime and only touches div[data-pp-layout-slot] markers.
 */
(function () {
  'use strict';
  if (typeof window === 'undefined' || window.__powerpubLayoutRuntimeV2) return;
  window.__powerpubLayoutRuntimeV2 = true;

  var DESKTOP = window.matchMedia ? window.matchMedia('(min-width: 1024px)') : { matches: true, addEventListener: function () {} };
  var diagnostics = window.__powerpubLayoutDiagnostics = window.__powerpubLayoutDiagnostics || {};
  var initialized = {};
  var rendered = []; // {slot, marker, el, kind}
  var overlay = { modal: false, closeModal: null, dockOwner: null, anchors: [] };
  var NAV_KEY = 'pp-lv2-nav-pending';
  var pendingNavigation = null;
  try { pendingNavigation = window.sessionStorage.getItem(NAV_KEY); window.sessionStorage.removeItem(NAV_KEY); } catch (e) {}
  var COOKIE_SELECTORS = ['#onetrust-banner-sdk', '#CybotCookiebotDialog', '.cky-consent-container', '.cmplz-cookiebanner', '#cookie-notice', '#cookie-law-info-bar', '.cookie-notice-container', '#moove_gdpr_cookie_info_bar', '[data-pp-cookie-banner]'];

  function diag(id, status, extra) {
    var d = { status: status, fill: 'unknown', at: Date.now() };
    if (extra) for (var k in extra) if (Object.prototype.hasOwnProperty.call(extra, k)) d[k] = extra[k];
    diagnostics[id] = d;
    var m = markerFor(id);
    if (m) m.setAttribute('data-pp-layout-status', status);
  }
  function markerFor(id) {
    var all = document.querySelectorAll('div[data-pp-layout-slot]');
    for (var i = 0; i < all.length; i++) if (all[i].getAttribute('data-pp-layout-slot') === id) return all[i];
    return null;
  }
  function safeHttps(value, videoOnly) {
    if (typeof value !== 'string' || !value || value.length > 2048) return '';
    try {
      var u = new URL(value, window.location.href);
      if (u.protocol !== 'https:' || u.username || u.password) return '';
      if (videoOnly && !/\.(mp4|webm)$/i.test(u.pathname)) return '';
      return u.href;
    } catch (e) { return ''; }
  }
  function str(v, max) { return typeof v === 'string' ? v.slice(0, max || 500) : ''; }
  function ss(get, key, val) {
    try { if (get) return window.sessionStorage.getItem(key); window.sessionStorage.setItem(key, val); } catch (e) { return null; }
    return null;
  }
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; }
  function closeButton(label, onClose) {
    var b = el('button', 'pp-lv2-close', '\u00d7');
    b.type = 'button'; b.setAttribute('aria-label', label);
    b.addEventListener('click', onClose);
    return b;
  }
  var HEX = /^#(?:[0-9a-f]{3}){1,2}$/i, LEN = /^\d{1,3}(?:px|%)$/;
  function applyStyle(node, style) {
    if (!style || typeof style !== 'object') return;
    if (HEX.test(style.backgroundColor || '')) node.style.backgroundColor = style.backgroundColor;
    if (HEX.test(style.color || '')) node.style.color = style.color;
    if (HEX.test(style.borderColor || '')) node.style.borderColor = style.borderColor;
    if (['left', 'center', 'right'].indexOf(style.textAlign) >= 0) node.style.textAlign = style.textAlign;
    if (LEN.test(style.padding || '')) node.style.padding = style.padding;
    if (LEN.test(style.borderRadius || '')) node.style.borderRadius = style.borderRadius;
    if (LEN.test(style.maxWidth || '')) node.style.maxWidth = style.maxWidth;
  }
  function disclosure(type) { return type === 'affiliate' ? 'Affiliate link' : type === 'ad' ? 'Ad' : 'Sponsored'; }

  /* Sponsored Product Card built entirely with textContent. */
  function card(c) {
    var href = safeHttps(c.destinationUrl);
    var root = el(href ? 'a' : 'div', 'pp-lv2-card');
    root.setAttribute('data-pp-layout-creative', str(c.id, 64));
    if (href) { root.href = href; root.rel = 'sponsored noopener noreferrer'; root.target = '_blank'; }
    applyStyle(root, c.style);
    root.appendChild(el('span', 'pp-lv2-label', disclosure(c.disclosureType)));
    var img = safeHttps(c.imageUrl);
    if (img) { var i = document.createElement('img'); i.src = img; i.alt = str(c.imageAlt, 300); i.loading = 'lazy'; i.decoding = 'async'; i.referrerPolicy = 'no-referrer'; root.appendChild(i); }
    root.appendChild(el('span', 'pp-lv2-title', str(c.title, 180) || str(c.name, 180)));
    var t = str(c.description, 1000) || str(c.text, 1000);
    if (t) root.appendChild(el('span', 'pp-lv2-text', t));
    root.appendChild(el('span', 'pp-lv2-cta', str(c.ctaLabel, 64) || 'Learn more'));
    return root;
  }
  function creativesFor(slot, manifest) {
    var list = Array.isArray(manifest.creatives) ? manifest.creatives : [];
    var max = slot.format === 'recommendations' ? 6 : 1;
    var ids = Array.isArray(slot.creativeIds) ? slot.creativeIds : [];
    var picked = ids.length ? ids.map(function (id) { return list.filter(function (c) { return c && c.id === id; })[0]; }).filter(Boolean) : list.filter(Boolean);
    return picked.slice(0, max);
  }
  function deviceAllowed(slot) {
    var railLike = /_rail$/.test(slot.placement);
    if (railLike) return DESKTOP.matches;
    if (slot.device === 'desktop') return DESKTOP.matches;
    if (slot.device === 'mobile') return !DESKTOP.matches;
    return true;
  }

  /* Overlay arbiter: modal > docked video > anchor. One persistent overlay visible. */
  function arbitrate() {
    var dock = overlay.dockOwner;
    if (dock) dock.player.classList.toggle('pp-lv2-suppressed', overlay.modal);
    overlay.anchors.forEach(function (a) {
      var blocked = overlay.modal || !!dock || a.dismissed || !deviceAllowed(a.slot) || bottomBlocked(a);
      a.el.hidden = blocked;
      if (!a.dismissed) diag(a.slot.id, blocked ? (deviceAllowed(a.slot) ? 'suppressed_overlap' : 'device_disabled') : 'visible');
    });
  }
  function visible(node) {
    if (!node || !node.getBoundingClientRect) return false;
    var r = node.getBoundingClientRect(), cs = window.getComputedStyle(node);
    return r.width > 0 && r.height > 0 && cs.visibility !== 'hidden' && cs.display !== 'none' && r.bottom > 0 && r.top < window.innerHeight;
  }
  function bottomBlocked(a) {
    for (var i = 0; i < COOKIE_SELECTORS.length; i++) {
      var c = document.querySelector(COOKIE_SELECTORS[i]);
      if (c && visible(c)) return true;
    }
    // Active third-party modal dialogs.
    var dialogs = document.querySelectorAll('[aria-modal="true"], dialog[open]');
    for (var d = 0; d < dialogs.length; d++) if (!a.el.contains(dialogs[d]) && dialogs[d].closest('.pp-lv2-modal') === null && visible(dialogs[d])) return true;
    // Host-declared bottom occupants: numeric pixel heights only, otherwise conservatively hide.
    var occ = document.querySelectorAll('[data-pp-occupies-bottom]'), extra = 0;
    for (var o = 0; o < occ.length; o++) {
      if (!visible(occ[o])) continue;
      var h = Number(occ[o].getAttribute('data-pp-occupies-bottom'));
      if (!isFinite(h) || h < 0 || h > 200) return true;
      extra += h;
    }
    a.el.style.setProperty('--pp-lv2-bottom', extra + 'px');
    // Untagged fixed elements touching the bottom edge (nav bars, article controls) also block.
    var probe = document.elementsFromPoint ? document.elementsFromPoint(window.innerWidth / 2, window.innerHeight - 4 - extra) : [];
    for (var p = 0; p < probe.length; p++) {
      var n = probe[p];
      if (a.el.contains(n) || n === document.body || n === document.documentElement) continue;
      var pos = window.getComputedStyle(n).position;
      if ((pos === 'fixed' || pos === 'sticky') && !n.closest('.pp-lv2')) return true;
    }
    return false;
  }

  /* Collapse without moving text the reader is on: keep a spacer if the slot is above the viewport. */
  function collapse(wrap) {
    var r = wrap.getBoundingClientRect();
    wrap.classList.add('pp-lv2-collapsed');
    if (r.bottom <= 0) { wrap.style.height = r.height + 'px'; wrap.setAttribute('aria-hidden', 'true'); return; }
    wrap.hidden = true;
  }

  function renderVideo(slot, marker) {
    var src = safeHttps(slot.videoUrl, true);
    if (!src) { diag(slot.id, 'video_error', { reason: 'invalid_url' }); return null; }
    var wrap = el('div', 'pp-lv2 pp-lv2-video');
    var player = el('div', 'pp-lv2-player');
    var label = el('span', 'pp-lv2-label', 'Sponsored video');
    var v = document.createElement('video');
    v.muted = true; v.defaultMuted = true; v.setAttribute('muted', ''); v.playsInline = true; v.setAttribute('playsinline', '');
    v.controls = true; v.preload = 'metadata'; v.setAttribute('aria-label', 'Sponsored video');
    var source = document.createElement('source');
    source.src = src; source.type = /\.webm$/i.test(new URL(src).pathname) ? 'video/webm' : 'video/mp4';
    v.appendChild(source);
    var state = { slot: slot, player: player, wrap: wrap, video: v, closed: false, inView: false };
    var loadTimer = window.setTimeout(function () { finish('video_error'); }, 12000);
    v.addEventListener('loadeddata', function () { window.clearTimeout(loadTimer); });
    function finish(status) {
      if (state.closed) return;
      window.clearTimeout(loadTimer);
      state.closed = true; v.pause(); undock(state); collapse(wrap); diag(slot.id, status); arbitrate();
    }
    player.appendChild(closeButton('Close sponsored video', function () { finish('dismissed'); }));
    player.appendChild(v);
    wrap.appendChild(label); wrap.appendChild(player);
    v.addEventListener('error', function () { finish('video_error'); }, true);
    source.addEventListener('error', function () { finish('video_error'); });
    v.addEventListener('ended', function () { finish('completed'); });
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(function (entries) {
        entries.forEach(function (e) {
          if (state.closed) return;
          state.inView = e.isIntersecting && e.intersectionRatio >= 0.5;
          if (state.inView) { undock(state); if (deviceAllowed(slot)) { var p = v.play(); if (p && p.catch) p.catch(function () {}); } }
          else if (slot.format === 'docked_video' && !v.paused && e.boundingClientRect.bottom < 0 && !overlay.modal) dock(state);
          else if (overlay.dockOwner !== state) v.pause();
        });
      }, { threshold: [0, 0.5] }).observe(wrap);
    } else { diag(slot.id, 'video_error', { reason: 'no_intersection_observer' }); return null; }
    return { el: wrap, kind: 'video', state: state };
  }
  function dock(state) {
    if (overlay.dockOwner && overlay.dockOwner !== state) { state.video.pause(); return; } // one docked player
    if (overlay.dockOwner === state) return;
    state.wrap.style.minHeight = state.wrap.getBoundingClientRect().height + 'px'; // hold layout; same video node moves visually only
    state.player.classList.add('pp-lv2-docked');
    overlay.dockOwner = state; diag(state.slot.id, 'docked'); arbitrate();
  }
  function undock(state) {
    if (overlay.dockOwner !== state) return;
    state.player.classList.remove('pp-lv2-docked', 'pp-lv2-suppressed');
    state.wrap.style.minHeight = '';
    overlay.dockOwner = null; if (!state.closed) diag(state.slot.id, 'visible'); arbitrate();
  }

  function renderAnchor(slot, marker, creatives) {
    var key = 'pp-lv2-anchor-dismissed';
    var bar = el('div', 'pp-lv2 pp-lv2-anchor');
    bar.setAttribute('role', 'complementary'); bar.setAttribute('aria-label', 'Sponsored');
    var a = { slot: slot, el: bar, dismissed: ss(true, key) === '1' };
    bar.appendChild(card(creatives[0]));
    bar.appendChild(closeButton('Dismiss sponsored banner', function () { a.dismissed = true; ss(false, key, '1'); bar.hidden = true; diag(slot.id, 'dismissed'); }));
    overlay.anchors.push(a);
    if (a.dismissed) { bar.hidden = true; diag(slot.id, 'dismissed'); }
    return { el: bar, kind: 'anchor' };
  }

  function renderInterstitial(slot, creatives) {
    var capKey = 'pp-lv2-inter-count';
    var count = Number(ss(true, capKey)) || 0;
    var cap = Math.min(5, Math.max(1, Number(slot.sessionCap) || 1));
    var pending = null;
    try {
      var recorded = JSON.parse(pendingNavigation || 'null');
      if (recorded && Date.now() - recorded.at >= 0 && Date.now() - recorded.at < 30000 &&
          new URL(recorded.url).href === window.location.href) pending = recorded;
    } catch (e) {}
    var sameOriginReferrer = false;
    try { sameOriginReferrer = !!document.referrer && new URL(document.referrer).origin === window.location.origin; } catch (e) {}
    if (!pending || !sameOriginReferrer) { diag(slot.id, 'not_eligible', { reason: 'direct_entry' }); return; }
    if (count >= cap) { diag(slot.id, 'session_cap_reached'); return; }
    if (!deviceAllowed(slot)) { diag(slot.id, 'device_disabled'); return; }
    ss(false, capKey, String(count + 1));
    var previous = document.activeElement;
    var modal = el('div', 'pp-lv2 pp-lv2-modal');
    var dialog = el('div', 'pp-lv2-dialog');
    dialog.setAttribute('role', 'dialog'); dialog.setAttribute('aria-modal', 'true'); dialog.setAttribute('aria-label', 'Sponsored message');
    function close() {
      document.removeEventListener('powerpub:local-creative-expired', expired);
      document.removeEventListener('keydown', onKey, true);
      modal.remove(); overlay.modal = false; overlay.closeModal = null; diag(slot.id, 'dismissed'); arbitrate();
      if (previous && previous.focus && document.contains(previous)) previous.focus();
    }
    function expired(event) { if (slot.creativeIds.indexOf(event.detail) >= 0) close(); }
    document.addEventListener('powerpub:local-creative-expired', expired);
    function onKey(e) {
      if (e.key === 'Escape') { e.preventDefault(); close(); }
      else if (e.key === 'Tab') {
        var f = dialog.querySelectorAll('a[href],button'); if (!f.length) return;
        var first = f[0], last = f[f.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
      }
    }
    var btn = closeButton('Close sponsored message', close);
    dialog.appendChild(btn); dialog.appendChild(card(creatives[0])); modal.appendChild(dialog);
    modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
    document.body.appendChild(modal);
    document.addEventListener('keydown', onKey, true);
    overlay.modal = true; overlay.closeModal = close; arbitrate(); btn.focus();
    diag(slot.id, 'visible');
  }

  function railFits(slot, marker) {
    var parent = marker.parentElement; if (!parent) return false;
    var r = parent.getBoundingClientRect();
    if (r.width < 300) return false;
    if (slot.format === 'half_page') {
      var minH = parseFloat(window.getComputedStyle(parent).minHeight) || 0;
      if (Math.max(r.height, minH) < 600) return false;
    }
    return true;
  }

  function renderSlot(slot, manifest) {
    if (!slot || typeof slot.id !== 'string' || initialized[slot.id]) return;
    initialized[slot.id] = true;
    if (slot.provider !== 'local') { diag(slot.id, 'provider_unsupported'); return; }
    if (!slot.enabled) { diag(slot.id, 'disabled'); return; }
    var marker = markerFor(slot.id);
    if (slot.format !== 'interstitial' && !marker) { diag(slot.id, 'missing_marker'); return; }
    if (marker && marker.getAttribute('data-pp-layout-init') === '1') return;
    if (marker) marker.setAttribute('data-pp-layout-init', '1');
    var isVideo = slot.format === 'outstream' || slot.format === 'docked_video';
    var creatives = creativesFor(slot, manifest);
    if (!creatives.length) { diag(slot.id, 'no_creative'); return; }
    if (slot.format === 'interstitial') {
      if (!deviceAllowed(slot)) { diag(slot.id, 'device_disabled'); return; }
      if (!marker) { diag(slot.id, 'missing_marker'); return; } // only when the verified theme exposes the marker
      renderInterstitial(slot, creatives); return;
    }
    var out;
    if (isVideo) out = renderVideo(slot, marker);
    else if (slot.format === 'bottom_anchor') out = renderAnchor(slot, marker, creatives);
    else if (slot.format === 'recommendations') {
      var grid = el('div', 'pp-lv2 pp-lv2-grid'); grid.setAttribute('aria-label', 'Recommended and sponsored');
      creatives.forEach(function (c) { grid.appendChild(card(c)); });
      out = { el: grid, kind: 'grid' };
    } else if (/_rail$/.test(slot.placement)) {
      var rail = el('div', 'pp-lv2 pp-lv2-rail'); rail.setAttribute('data-size', slot.size);
      if (slot.format === 'sticky_sidebar' || (slot.format === 'half_page' && slot.sticky)) marker.classList.add('pp-lv2-sticky-marker');
      rail.appendChild(card(creatives[0]));
      out = { el: rail, kind: 'rail' };
    } else {
      var box = el('div', 'pp-lv2 pp-lv2-inline'); box.setAttribute('data-size', slot.size);
      box.appendChild(card(creatives[0]));
      out = { el: box, kind: 'inline' };
    }
    if (!out) return;
    marker.appendChild(out.el);
    rendered.push({ slot: slot, marker: marker, el: out.el, kind: out.kind, state: out.state });
    refresh(rendered[rendered.length - 1]);
  }

  function refresh(r) {
    if (r.kind === 'anchor') return; // handled by arbiter
    var status = diagnostics[r.slot.id] && diagnostics[r.slot.id].status;
    if (status === 'dismissed' || status === 'video_error' || status === 'completed' || status === 'campaign_expired') return;
    if (!deviceAllowed(r.slot)) { r.el.hidden = true; if (r.state) { r.state.video.pause(); undock(r.state); } diag(r.slot.id, 'device_disabled'); return; }
    if (r.kind === 'rail' && !railFits(r.slot, r.marker)) { r.el.hidden = true; diag(r.slot.id, 'insufficient_rail'); return; }
    r.el.hidden = false;
    if (status !== 'docked') diag(r.slot.id, 'visible');
  }
  function refreshAll() { rendered.forEach(refresh); arbitrate(); }

  /* Interstitial eligibility: record a genuine same-origin internal navigation click. Never blocks navigation. */
  document.addEventListener('click', function (e) {
    if (!e.isTrusted || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
    if (!a || a.hasAttribute('download') || (a.target && a.target !== '_self') || a.closest('form') || a.getAttribute('role') === 'button') return;
    var u; try { u = new URL(a.href, window.location.href); } catch (x) { return; }
    if (u.origin !== window.location.origin || !/^https?:$/.test(u.protocol)) return;
    if (/\/wp-(admin|login)|\/feed\/?$|[?&](action|replytocom|add-to-cart)=/i.test(u.pathname + u.search)) return;
    if (u.pathname === window.location.pathname && u.search === window.location.search) return; // hash/same page
    ss(false, NAV_KEY, JSON.stringify({ at: Date.now(), url: u.href }));
  }, true);

  function boot() {
    var manifests = Array.isArray(window.__powerpubLayouts) ? window.__powerpubLayouts : [];
    manifests.forEach(async function (m) {
      if (!m || m.version !== 1 || !Array.isArray(m.slots)) return;
      if (window.__powerpubLocalAdConsent === false) m.consent = false;
      // Read-only eligibility is checked once per page, including cached HTML.
      // This never refreshes/remounts a paid network unit or rotates creatives.
      if (m.consent === true && m.enabled) {
        var endpoint = safeHttps(m.eligibilityUrl);
        if (!endpoint || !/\/api\/public\/sites\/[^/]+\/layout-eligible$/.test(new URL(endpoint).pathname)) {
          m.slots.forEach(function (s) { diag(s.id, 'eligibility_unavailable'); }); return;
        }
        var controller = new AbortController(), timer = window.setTimeout(function () { controller.abort(); }, 6000);
        try {
          var response = await fetch(endpoint, { credentials: 'omit', cache: 'no-store', signal: controller.signal });
          var result = response.ok ? await response.json() : null;
          if (!result || !Array.isArray(result.ids)) throw new Error('Unavailable');
          if (result.overlaysAllowed !== true) m.slots = m.slots.filter(function (s) {
            if (['bottom_anchor','docked_video','interstitial'].indexOf(s.format) < 0) return true;
            diag(s.id, 'network_overlay_conflict'); return false;
          });
          m.creatives = (m.creatives || []).filter(function (c) { return result.ids.indexOf(c.id) >= 0; });
          Object.keys(result.expiresAt || {}).forEach(function (id) {
            var delay = Date.parse(result.expiresAt[id]) - Date.now();
            if (!Number.isFinite(delay)) return;
            var expire = function () {
              Array.from(document.querySelectorAll('[data-pp-layout-creative]')).filter(function (c) { return c.getAttribute('data-pp-layout-creative') === id; }).forEach(function (c) { c.remove(); });
              document.dispatchEvent(new CustomEvent('powerpub:local-creative-expired', { detail: id }));
              rendered.forEach(function (r) {
                if (r.slot.creativeIds.indexOf(id) < 0 || (r.slot.format === 'recommendations' && r.el.querySelector('[data-pp-layout-creative]'))) return;
                if (r.state) { r.state.closed = true; r.state.video.pause(); undock(r.state); }
                overlay.anchors.forEach(function (a) { if (a.slot.id === r.slot.id) a.dismissed = true; });
                collapse(r.el); diag(r.slot.id, 'campaign_expired');
              });
              arbitrate();
            };
            if (delay <= 2147483647) window.setTimeout(expire, Math.max(0, delay));
          });
        } catch (e) {
          m.slots.forEach(function (s) { diag(s.id, 'eligibility_unavailable'); }); return;
        } finally { window.clearTimeout(timer); }
      }
      if (window.__powerpubLocalAdConsent === false) m.consent = false;
      m.slots.slice(0, 12).forEach(function (slot) {
        if (!slot || typeof slot.id !== 'string' || initialized[slot.id]) return;
        if (m.consent !== true) { initialized[slot.id] = true; diag(slot.id, 'consent_missing'); return; }
        if (!m.enabled) { initialized[slot.id] = true; diag(slot.id, 'layout_disabled'); return; }
        renderSlot(slot, m);
      });
      refreshAll();
    });
    refreshAll();
  }
  window.addEventListener('powerpub:local-ad-consent-change', function () {
    if (window.__powerpubLocalAdConsent !== false) return; // A fresh page is required to re-enable.
    rendered.forEach(function (r) {
      if (r.state) { r.state.closed = true; r.state.video.pause(); undock(r.state); }
      overlay.anchors.forEach(function (a) { if (a.slot.id === r.slot.id) a.dismissed = true; });
      r.el.remove(); diag(r.slot.id, 'consent_withdrawn_reload_required');
    });
    if (overlay.closeModal) overlay.closeModal();
    overlay.modal = false; arbitrate();
  });

  var queued = false;
  function schedule() { if (queued) return; queued = true; window.requestAnimationFrame(function () { queued = false; refreshAll(); }); }
  if (DESKTOP.addEventListener) DESKTOP.addEventListener('change', schedule); else if (DESKTOP.addListener) DESKTOP.addListener(schedule);
  window.addEventListener('resize', schedule, { passive: true });
  window.addEventListener('scroll', function () { if (overlay.anchors.length) schedule(); }, { passive: true });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
