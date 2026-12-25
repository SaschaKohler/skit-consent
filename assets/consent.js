/* Skit Consent — frontend controller.
   The banner markup is server-rendered; this file binds events, manages
   visibility/focus, pushes Consent Mode v2 updates, re-activates blocked
   scripts/embeds once consent exists, and reports decisions to the
   server-side consent log. */
(function () {
  'use strict';

  var SETTINGS = window.SKIT_CONSENT_SETTINGS || {};
  var STORAGE_KEY = SETTINGS.storageKey || 'skit_consent';
  var TTL_MS = (parseInt(SETTINGS.ttlDays, 10) || 365) * 86400000;
  var CONSENT_VERSION = parseInt(SETTINGS.version, 10) || 1;
  var LOG_URL = SETTINGS.logUrl || '';
  var FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])';

  // ---- Storage ----
  function getStored() {
    try { return JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null'); } catch (e) { return null; }
  }
  function setStored(v) {
    try { localStorage.setItem(STORAGE_KEY, JSON.stringify(v)); } catch (e) {}
  }
  function isStoredValid(o) {
    return !!(o && o.categories && o.v === CONSENT_VERSION && (Date.now() - (o.ts || 0)) < TTL_MS);
  }
  function hasConsent() { return isStoredValid(getStored()); }

  function newConsentId() {
    try {
      if (window.crypto && window.crypto.randomUUID) return window.crypto.randomUUID();
      var b = new Uint8Array(16); window.crypto.getRandomValues(b);
      b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
      var h = []; for (var i = 0; i < 16; i++) h.push(('0' + b[i].toString(16)).slice(-2));
      return h.slice(0,4).join('') + '-' + h.slice(4,6).join('') + '-' + h.slice(6,8).join('') +
             '-' + h.slice(8,10).join('') + '-' + h.slice(10,16).join('');
    } catch (e) {
      return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
        var r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
      });
    }
  }

  // ---- Geo region (Pro) ----
  // Same heuristic as the head check: the visitor's IANA timezone decides
  // whether they live in a prior-opt-in region (EEA+UK+CH). Anything not
  // confidently non-regulated counts as regulated — the banner errs on
  // the safe side. Exempt visitors get no banner; Consent Mode defaults
  // are already 'granted' for them, and blocked content unblocks.
  var GEO = SETTINGS.geo || null;

  function geoRegulated() {
    if (!GEO || GEO.mode !== 'regulated_only') return true;
    var tz = '';
    try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}
    if (!tz) return true;
    if (GEO.eu && GEO.eu.indexOf(tz) > -1) return true;
    if (/^Europe\//.test(tz) && (!GEO.nonEu || GEO.nonEu.indexOf(tz) === -1)) return true;
    return false;
  }

  // ---- Category state ----
  function toBool(val, fallback) {
    if (typeof val === 'boolean') return val;
    if (typeof val === 'number') return val === 1;
    if (typeof val === 'string') {
      var lower = val.trim().toLowerCase();
      if (lower === 'true' || lower === '1' || lower === 'yes') return true;
      if (lower === 'false' || lower === '0' || lower === 'no') return false;
    }
    return !!fallback;
  }

  var SERVICES = SETTINGS.services || {};          // service id -> category
  var SERVICE_TOGGLES = !!SETTINGS.serviceToggles;  // per-service switches in banner

  // ---- A/B variant (Pro) ----
  // Variant B's overrides ship in SETTINGS.ab.b and are applied to the
  // server-rendered (variant A) markup client-side — cache-safe because
  // the assignment happens in the visitor's browser. The choice persists
  // in its own localStorage key so the same visitor keeps the same
  // variant; revoke() clears it so a withdrawn consent re-randomizes.
  var AB = SETTINGS.ab || null;
  var abVariant = '';
  var AB_KEY = STORAGE_KEY + ':ab';

  function assignVariant() {
    if (!AB || !AB.b) return;
    try {
      abVariant = localStorage.getItem(AB_KEY) || '';
      if (abVariant !== 'a' && abVariant !== 'b') {
        abVariant = Math.random() < 0.5 ? 'a' : 'b';
        localStorage.setItem(AB_KEY, abVariant);
      }
    } catch (e) { abVariant = 'a'; }
  }

  function applyVariantB() {
    var root = document.getElementById('dkc-banner-root');
    if (!root || !AB || !AB.b) return;
    var b = AB.b;
    var dialog = root.querySelector('.dkc-dialog');
    if (dialog && b.template) {
      dialog.className = dialog.className.replace(/\bdkc-tpl-\w+/, 'dkc-tpl-' + b.template);
      // Modal needs its backdrop — variant A may not have rendered one.
      if (b.template === 'modal') {
        dialog.setAttribute('aria-modal', 'true');
        if (!root.querySelector('.dkc-backdrop')) {
          var bd = document.createElement('div');
          bd.className = 'dkc-backdrop';
          bd.setAttribute('aria-hidden', 'true');
          root.insertBefore(bd, dialog);
        }
      } else {
        dialog.removeAttribute('aria-modal');
      }
    }
    if (b.primary) root.style.setProperty('--dkc-primary', b.primary);
    if (b.title) { var t = root.querySelector('.dkc-title'); if (t) t.textContent = b.title; }
    if (b.text) { var p = root.querySelector('.dkc-text'); if (p) p.textContent = b.text; }
    if (b.accept) {
      root.querySelectorAll('[data-dkc-action="accept"]').forEach(function (btn) { btn.textContent = b.accept; });
    }
  }

  function normalizeCategories(raw) {
    var src = raw || {};
    return {
      necessary: toBool(src.necessary, true),
      functional: toBool(src.functional, false), // opt-in: never pre-selected
      analytics: toBool(src.analytics, false),
      marketing: toBool(src.marketing, false)
    };
  }

  // Per-service flags; missing entries derive from the category flag so
  // older stored consents (categories only) keep working.
  function normalizeServices(raw, cats) {
    var out = {};
    Object.keys(SERVICES).forEach(function (id) {
      var cat = SERVICES[id];
      out[id] = (raw && typeof raw[id] === 'boolean') ? raw[id] : !!cats[cat];
    });
    return out;
  }

  // Consent Mode works at category level: a category counts as granted
  // when at least one of its services is allowed. Categories without
  // services keep their toggle value.
  function effectiveCategories(cats, svcs) {
    var out = { necessary: true, functional: !!cats.functional, analytics: !!cats.analytics, marketing: !!cats.marketing };
    if (!SERVICE_TOGGLES) return out;
    var catHas = {};
    Object.keys(SERVICES).forEach(function (id) { catHas[SERVICES[id]] = true; });
    Object.keys(catHas).forEach(function (cat) {
      out[cat] = Object.keys(SERVICES).some(function (id) {
        return SERVICES[id] === cat && svcs[id];
      });
    });
    return out;
  }

  function categoriesToConsent(cats) {
    return {
      ad_storage: cats.marketing ? 'granted' : 'denied',
      analytics_storage: cats.analytics ? 'granted' : 'denied',
      ad_user_data: cats.marketing ? 'granted' : 'denied',
      ad_personalization: cats.marketing ? 'granted' : 'denied',
      functionality_storage: cats.functional ? 'granted' : 'denied',
      security_storage: 'granted'
    };
  }

  function gtag() { (window.dataLayer = window.dataLayer || []).push(arguments); }

  function pushConsentUpdate(cats) {
    var update = categoriesToConsent(cats);
    gtag('consent', 'update', update);
    gtag('event', 'skit_consent_update', { consent: update });
  }

  // ---- Consent log ----
  function logConsent(cats, consentId) {
    if (!LOG_URL) return;
    var body = JSON.stringify({ consent_id: consentId, categories: cats, services: services, version: CONSENT_VERSION, variant: abVariant });
    try {
      if (navigator.sendBeacon && navigator.sendBeacon(LOG_URL, new Blob([body], { type: 'application/json' }))) {
        return;
      }
      fetch(LOG_URL, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true })
        .catch(function () {});
    } catch (e) {}
  }

  // ---- Blocked content activation ----
  // A blocked element is granted via its service (when per-service
  // toggles are on and the service is known) or its category.
  function isGranted(cat, svcId) {
    if (cat === 'necessary') return true;
    if (SERVICE_TOGGLES && svcId && svcId in services) return !!services[svcId];
    return !!state[cat];
  }

  function activateScript(el) {
    var s = document.createElement('script');
    for (var i = 0; i < el.attributes.length; i++) {
      var a = el.attributes[i];
      if (a.name === 'type' || a.name.indexOf('data-dkc') === 0) continue;
      s.setAttribute(a.name, a.value);
    }
    var src = el.getAttribute('data-dkc-src');
    if (src) s.src = src;
    else s.text = el.textContent || el.text || '';
    el.parentNode.replaceChild(s, el);
  }

  function unblockScripts() {
    var blocked = document.querySelectorAll('script[type="text/plain"][data-dkc-category]');
    for (var i = 0; i < blocked.length; i++) {
      if (isGranted(blocked[i].getAttribute('data-dkc-category'), blocked[i].getAttribute('data-dkc-service'))) activateScript(blocked[i]);
    }
  }

  // ---- Divi map modules ----
  // The server locked the container with data-map-initialized and put a
  // placeholder inside. Load the Maps API once, then let Divi draw the map.
  var MAPS_API = 'maps.googleapis.com/maps/api/js';

  function mapsReady() {
    return !!(window.google && window.google.maps && typeof window.google.maps.Map === 'function');
  }

  function loadMapsApi(src) {
    if (mapsReady() || document.querySelector('script[src*="' + MAPS_API + '"]')) return;
    var blocked = document.querySelector('script[data-dkc-src*="' + MAPS_API + '"]');
    if (blocked) { activateScript(blocked); return; }
    if (!src) return;
    var s = document.createElement('script');
    s.src = src.replace(/&(amp|#0?38);/g, '&');
    s.async = true;
    document.body.appendChild(s);
  }

  function drawMap(container) {
    loadMapsApi(container.getAttribute('data-dkc-maps-src'));
    var tries = 0;
    var timer = setInterval(function () {
      if (mapsReady() && window.jQuery && typeof window.et_pb_map_init === 'function') {
        clearInterval(timer);
        container.setAttribute('data-map-initialized', 'true');
        window.et_pb_map_init(window.jQuery(container));
      } else if (++tries > 150) {
        clearInterval(timer);
      }
    }, 100);
  }

  // After stored consent, keep Divi's lazy loading: draw on approach only.
  function activateMap(box, now) {
    var container = box.parentNode;
    container.removeChild(box);
    if (now || !('IntersectionObserver' in window)) { drawMap(container); return; }
    var io = new IntersectionObserver(function (entries) {
      if (!entries.some(function (e) { return e.isIntersecting; })) return;
      io.disconnect();
      drawMap(container);
    }, { rootMargin: '200px' });
    io.observe(container);
  }

  function activateEmbed(el, now) {
    if (el.hasAttribute('data-dkc-map')) { activateMap(el, now); return; }
    var attrs;
    try { attrs = JSON.parse(el.getAttribute('data-dkc-attrs') || '{}'); } catch (e) { attrs = {}; }
    var f = document.createElement('iframe');
    Object.keys(attrs).forEach(function (k) { f.setAttribute(k, attrs[k]); });
    el.parentNode.replaceChild(f, el);
  }

  function activateEmbeds() {
    var embeds = document.querySelectorAll('[data-dkc-embed]');
    for (var i = 0; i < embeds.length; i++) {
      if (isGranted(embeds[i].getAttribute('data-dkc-category'), embeds[i].getAttribute('data-dkc-service'))) activateEmbed(embeds[i]);
    }
  }

  // <link> stylesheets gated by moving href into data-dkc-href.
  function unblockLinks() {
    var links = document.querySelectorAll('link[data-dkc-href][data-dkc-category]');
    for (var i = 0; i < links.length; i++) {
      if (isGranted(links[i].getAttribute('data-dkc-category'), links[i].getAttribute('data-dkc-service'))) {
        links[i].setAttribute('href', links[i].getAttribute('data-dkc-href'));
        links[i].removeAttribute('data-dkc-href');
      }
    }
  }

  // Scripts marked for re-gating after revocation would need a reload —
  // consent withdrawal applies from the next page view (standard CMP
  // behavior; cookies set earlier are not retroactively removed).
  function activateGranted() {
    unblockScripts();
    activateEmbeds();
    unblockLinks();
  }

  var state = normalizeCategories(getStored() && getStored().categories);
  var services = normalizeServices(getStored() && getStored().services, state);
  var lastFocus = null;

  function getRoot() { return document.getElementById('dkc-banner-root'); }
  function getDialog(root) { return root ? root.querySelector('.dkc-dialog') : null; }

  function syncToggles(root) {
    root.querySelectorAll('input[data-dkc-cat]').forEach(function (input) {
      var key = input.getAttribute('data-dkc-cat');
      if (!input.disabled && key in state) input.checked = !!state[key];
    });
    root.querySelectorAll('input[data-dkc-service]').forEach(function (input) {
      var id = input.getAttribute('data-dkc-service');
      if (id in services) input.checked = !!services[id];
    });
    root.querySelectorAll('input[data-dkc-cat]').forEach(function (input) {
      updateCatTriState(input);
    });
  }

  // Master category switch reflects its services: all on → checked,
  // none on → unchecked, mixed → indeterminate.
  function updateCatTriState(catInput) {
    var cat = catInput.getAttribute('data-dkc-cat');
    var svcInputs = document.querySelectorAll('input[data-dkc-service][data-dkc-service-cat="' + cat + '"]');
    if (!SERVICE_TOGGLES || !svcInputs.length) return;
    var on = 0;
    svcInputs.forEach(function (i) { if (i.checked) on++; });
    catInput.checked = on === svcInputs.length;
    catInput.indeterminate = on > 0 && on < svcInputs.length;
    state[cat] = on > 0;
  }

  // ---- Layer switching (main decision view <-> preferences view) ----
  // Each layer has its own pinned action row in .dkc-foot —
  // dkc-actions-main / dkc-actions-prefs follow the view toggle.
  function showLayer(root, prefs) {
    var main = root.querySelector('.dkc-view-main');
    var pref = root.querySelector('.dkc-view-prefs');
    if (!main || !pref) return;
    main.hidden = !!prefs;
    pref.hidden = !prefs;
    var aMain = root.querySelector('.dkc-actions-main');
    var aPref = root.querySelector('.dkc-actions-prefs');
    if (aMain) aMain.hidden = !!prefs;
    if (aPref) aPref.hidden = !prefs;
    root.classList.toggle('dkc-prefs', !!prefs);
    // A layer swap always starts at the top of the scrollable region.
    var body = root.querySelector('.dkc-body');
    if (body) body.scrollTop = 0;
  }

  // ---- Visibility + focus ----
  function open() {
    var root = getRoot();
    var dialog = getDialog(root);
    if (!root || !dialog) return;

    var stored = getStored();
    if (isStoredValid(stored)) {
      state = normalizeCategories(stored.categories);
      services = normalizeServices(stored.services, state);
    }
    syncToggles(root);
    // Re-opening preferences means the visitor wants to change something —
    // jump straight to the settings layer.
    showLayer(root, true);

    lastFocus = document.activeElement;
    root.classList.remove('dkc-hidden');
    root.classList.add('dkc-visible');
    document.documentElement.classList.remove('dkc-consent-given');
    dialog.focus();
  }

  function close() {
    var root = getRoot();
    if (!root) return;
    root.classList.remove('dkc-visible');
    root.classList.add('dkc-hidden');
    showLayer(root, false);
    if (hasConsent()) {
      document.documentElement.classList.add('dkc-consent-given');
    }
    if (lastFocus && typeof lastFocus.focus === 'function') {
      try { lastFocus.focus(); } catch (e) {}
      lastFocus = null;
    }
  }

  function saveAndClose(newState) {
    if (newState) {
      state = normalizeCategories(newState);
      services = normalizeServices(newState.services || null, state);
    }
    var stored = getStored();
    var consentId = (stored && stored.cid) || newConsentId();
    var effCats = effectiveCategories(state, services);
    var toSave = { categories: normalizeCategories(effCats), services: services, ts: Date.now(), v: CONSENT_VERSION, cid: consentId };
    setStored(toSave);
    pushConsentUpdate(toSave.categories);
    logConsent(toSave.categories, consentId);
    activateGranted();
    close();
  }

  function collectFromToggles(root) {
    root.querySelectorAll('input[data-dkc-cat]').forEach(function (input) {
      var key = input.getAttribute('data-dkc-cat');
      if (!input.disabled && key in state) state[key] = !!input.checked;
    });
    root.querySelectorAll('input[data-dkc-service]').forEach(function (input) {
      var id = input.getAttribute('data-dkc-service');
      if (id in services) services[id] = !!input.checked;
    });
  }

  // ---- Events ----
  // Single delegated handler covers banner buttons, FAB, shortcode,
  // footer link and embed placeholders — no inline onclick needed.
  document.addEventListener('click', function (e) {
    // Category accordion — the head row toggles the service panel.
    var expander = e.target.closest('[data-dkc-expand]');
    if (expander) {
      var cat = expander.closest('.dkc-cat');
      var panel = cat ? cat.querySelector('.dkc-cat-panel') : null;
      if (panel) {
        var isOpen = expander.getAttribute('aria-expanded') === 'true';
        expander.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
        expander.classList.toggle('is-open', !isOpen);
        panel.hidden = isOpen;
      }
      return;
    }

    var embedBtn = e.target.closest('[data-dkc-embed]');
    if (embedBtn) {
      var mode = embedBtn.getAttribute('data-dkc-embed');
      var box = embedBtn.closest('.dkc-embed');
      if (!box) return;
      if (mode === 'once') {
        activateEmbed(box, true);
      } else if (mode === 'always') {
        var cat = box.getAttribute('data-dkc-category');
        var svcId = box.getAttribute('data-dkc-service');
        if (SERVICE_TOGGLES && svcId && svcId in services) {
          services[svcId] = true;
          saveAndClose();
        } else if (cat && cat !== 'necessary' && cat in state) {
          state[cat] = true;
          saveAndClose();
        }
      }
      return;
    }

    var trigger = e.target.closest('[data-dkc-action]');
    if (!trigger) return;
    var action = trigger.getAttribute('data-dkc-action');
    var root = getRoot();

    switch (action) {
      case 'open':
        e.preventDefault();
        open();
        break;
      case 'customize':
        if (root) {
          syncToggles(root);
          showLayer(root, true);
          var prefFirst = root.querySelector('.dkc-view-prefs .dkc-back');
          if (prefFirst) prefFirst.focus();
        }
        break;
      case 'back':
        if (root) {
          showLayer(root, false);
          var mainBtn = root.querySelector('.dkc-actions-main .dkc-btn-secondary');
          if (mainBtn) mainBtn.focus();
        }
        break;
      case 'reject':
        saveAndClose({ necessary: true, functional: false, analytics: false, marketing: false });
        break;
      case 'save':
        if (root) collectFromToggles(root);
        saveAndClose();
        break;
      case 'accept':
        saveAndClose({ necessary: true, functional: true, analytics: true, marketing: true });
        break;
    }
  });

  // Keep touch scroll inside the dialog while the banner is open —
  // otherwise iOS lets the gesture fall through to the page behind,
  // so the (expanded) banner feels unscrollable on small viewports.
  document.addEventListener('touchmove', function (e) {
    var root = getRoot();
    if (!root || root.classList.contains('dkc-hidden')) return;
    if (document.documentElement.classList.contains('dkc-consent-given')) return;
    var dialog = getDialog(root);
    if (!dialog || !dialog.contains(e.target)) e.preventDefault();
  }, { passive: false });

  document.addEventListener('keydown', function (e) {
    var root = getRoot();
    if (!root || !root.classList.contains('dkc-visible')) return;

    if (e.key === 'Escape') {
      // Dismiss = no decision saved; Consent Mode stays default-denied and
      // the banner re-appears on next page load.
      close();
      return;
    }

    if (e.key !== 'Tab') return;
    var dialog = getDialog(root);
    if (!dialog) return;
    // Only currently visible elements participate in the trap —
    // the hidden layer's controls must be skipped.
    var focusable = Array.prototype.filter.call(
      dialog.querySelectorAll(FOCUSABLE),
      function (n) { return !n.closest('[hidden]'); }
    );
    if (!focusable.length) return;
    var first = focusable[0];
    var last = focusable[focusable.length - 1];
    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault(); last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault(); first.focus();
    }
  });

  // Track switch changes into state immediately (for "save" without click).
  document.addEventListener('change', function (e) {
    var svcInput = e.target.closest('input[data-dkc-service]');
    if (svcInput) {
      var sid = svcInput.getAttribute('data-dkc-service');
      if (sid in services) {
        services[sid] = !!svcInput.checked;
        var catInput = document.querySelector('input[data-dkc-cat="' + svcInput.getAttribute('data-dkc-service-cat') + '"]');
        if (catInput) updateCatTriState(catInput);
      }
      return;
    }

    var input = e.target.closest('input[data-dkc-cat]');
    if (!input) return;
    var key = input.getAttribute('data-dkc-cat');
    if (key in state) {
      state[key] = !!input.checked;
      input.indeterminate = false;
      // Master switch drives every service switch in its category.
      document.querySelectorAll('input[data-dkc-service][data-dkc-service-cat="' + key + '"]').forEach(function (si) {
        si.checked = input.checked;
        var sid2 = si.getAttribute('data-dkc-service');
        if (sid2 in services) services[sid2] = input.checked;
      });
    }
  });

  // ---- Public API ----
  window.DKConsent = window.DKConsent || {};
  window.SKConsent = window.DKConsent; // legacy alias
  window.DKConsent.openPreferences = open;
  window.DKConsent.getConsent = function () { return normalizeCategories(state); };
  window.DKConsent.hasConsent = hasConsent;
  window.DKConsent.revoke = function () {
    try { localStorage.removeItem(STORAGE_KEY); localStorage.removeItem(AB_KEY); } catch (e) {}
    document.documentElement.classList.remove('dkc-consent-given');
    open();
  };

  function init() {
    var root = getRoot();
    if (!root) return;

    if (hasConsent()) {
      // Hidden via CSS (html.dkc-consent-given); relay stored consent and
      // re-activate every blocked script/embed whose category is granted.
      var stored = getStored();
      state = normalizeCategories(stored.categories);
      services = normalizeServices(stored.services, state);
      pushConsentUpdate(effectiveCategories(state, services));
      activateGranted();
      document.documentElement.classList.add('dkc-consent-given');
    } else if (!geoRegulated()) {
      // Visitor outside prior-opt-in regions (Pro geo mode): the head
      // check already hid the banner via dkc-consent-given; treat every
      // category as granted without storing a consent decision.
      state = { necessary: true, functional: true, analytics: true, marketing: true };
      services = normalizeServices(null, state);
      activateGranted();
      document.documentElement.classList.add('dkc-consent-given');
      root.classList.add('dkc-hidden');
    } else {
      // No valid consent → banner is already rendered and visible. Assign
      // the A/B variant now and patch the markup before marking it — the
      // assignment key persists so repeat views keep the same variant.
      assignVariant();
      if (abVariant === 'b') applyVariantB();
      root.classList.add('dkc-visible');
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
