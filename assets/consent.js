/**
 * Ask First Analytics browser consent and GA4 loader.
 *
 * This file has no production dependencies and makes no request until a valid
 * stored grant is present on an analytics-allowed page.
 */
(function () {
  'use strict';

  var root = document.getElementById('ask-first-analytics');
  var configNode = document.getElementById('ask-first-analytics-config');

  if (!root || !configNode) {
    return;
  }

  var config;

  try {
    config = JSON.parse(configNode.textContent || '{}');
  } catch (error) {
    return;
  }

  var prompt = root.querySelector('[data-afa-component="prompt"]');
  var preferences = root.querySelector('[data-afa-component="preferences"]');
  var preferencesForm = root.querySelector('[data-afa-preferences]');
  var fallbackControl = document.querySelector('.ask-first-analytics-fallback');
  var unavailable = root.querySelector('[data-afa-unavailable]');
  var status = root.querySelector('[data-afa-part="status"]');
  var preferenceStatus = root.querySelector('[data-afa-preferences-status]');
  var analyticsLoaded = false;
  var currentState = 'unknown';
  var preferenceOpener = null;
  var healthcareMode = config.healthcareMode !== false;
  var initialLocation = window.location.href;
  var holdKey = config.storageKey + '_hold';
  var revokedKey = config.storageKey + '_revoked';
  var localSuppressed = false;
  var runtimeBlocked = false;
  var syncingConsent = false;
  var ownedGtag = null;
  var ownedScript = null;
  var bootstrapping = false;
  var reloadPending = false;
  var channel = null;

  // A separate session marker keeps a failed preference write from reviving a grant.
  function sessionFlag(key) {
    try {
      return window.sessionStorage.getItem(key) === '1';
    } catch (error) {
      return true;
    }
  }

  function setSessionFlag(key, enabled) {
    try {
      if (enabled) {
        window.sessionStorage.setItem(key, '1');
      } else {
        window.sessionStorage.removeItem(key);
      }
      return true;
    } catch (error) {
      return false;
    }
  }

  function readHold() {
    try {
      return sessionFlag(holdKey) || window.localStorage.getItem(holdKey) === '1';
    } catch (error) {
      return true;
    }
  }

  function approvedPage() {
    var page = config.approvedPage;
    if (!page || page.page_referrer !== '' || typeof page.page_title !== 'string') {
      return null;
    }

    var title = /^Public page ([1-9][0-9]*)$/.exec(page.page_title);
    var siteBasePath = config.siteBasePath || '/';
    if (typeof siteBasePath !== 'string' || !/^\/(?:[a-z0-9_-]+\/)*$/i.test(siteBasePath)) {
      return null;
    }
    try {
      var location = new URL(page.page_location);
      if (!title || location.origin !== window.location.origin ||
        (location.protocol !== 'https:' && location.protocol !== 'http:') ||
        location.username || location.password || location.search || location.hash ||
        location.pathname !== siteBasePath + 'analytics/page-' + title[1] + '/') {
        return null;
      }
      return {
        page_title: page.page_title,
        page_location: location.href,
        page_referrer: ''
      };
    } catch (error) {
      return null;
    }
  }

  function eligible() {
    return Boolean(serviceAvailable() && config.analyticsAllowed && !localSuppressed &&
      !runtimeBlocked && !sessionFlag(revokedKey) && !anotherGoogleTagExists() &&
      (!healthcareMode || approvedPage()));
  }

  function effectivePermission() {
    return currentState === 'granted' && eligible();
  }

  function validMeasurementId(value) {
    return typeof value === 'string' && /^G-[A-Z0-9]+$/.test(value);
  }

  function validConsentRecord(record) {
    return Boolean(
      record &&
      Number(record.version) === Number(config.consentVersion) &&
      (record.analytics === 'granted' || record.analytics === 'denied') &&
      (!config.policyVersion || record.policyVersion === config.policyVersion)
    );
  }

  function readConsent() {
    if (sessionFlag(revokedKey)) {
      return { state: 'denied', storageAvailable: true };
    }

    try {
      var raw = window.localStorage.getItem(config.storageKey);

      if (!raw) {
        return { state: 'unknown', storageAvailable: true };
      }

      var record = JSON.parse(raw);

      if (!validConsentRecord(record)) {
        return { state: 'unknown', storageAvailable: true };
      }

      return { state: record.analytics, storageAvailable: true };
    } catch (error) {
      return { state: 'unknown', storageAvailable: false };
    }
  }

  function writeConsent(analytics) {
    var record = {
      version: Number(config.consentVersion),
      analytics: analytics,
      updated: new Date().toISOString(),
      policyVersion: config.policyVersion || ''
    };

    try {
      window.localStorage.setItem(config.storageKey, JSON.stringify(record));
      return true;
    } catch (error) {
      return false;
    }
  }

  function announce(message) {
    var liveStatus = preferences && !preferences.hidden && preferenceStatus ? preferenceStatus : status;
    if (!liveStatus) {
      return;
    }

    liveStatus.textContent = '';

    window.requestAnimationFrame(function () {
      liveStatus.textContent = message || '';
    });
  }

  function serviceAvailable() {
    return Boolean(config.serviceAvailable && validMeasurementId(config.measurementId));
  }

  /**
   * Pushes the current consent decision to the WP Consent API when active.
   */
  function syncWpConsentApi(choice) {
    if (!config.wpConsentApiActive || typeof window.wp_set_consent !== 'function') {
      return;
    }

    syncingConsent = true;
    try {
      window.wp_set_consent('statistics', choice === 'granted' && eligible() ? 'allow' : 'deny');
      // GA identifiers are not anonymous statistics.
      window.wp_set_consent('statistics-anonymous', 'deny');
    } finally {
      syncingConsent = false;
    }
  }

  function setPreferenceInputs() {
    if (!preferencesForm) {
      return;
    }

    var inputs = preferencesForm.querySelectorAll('input[name="analytics"]');
    var selected = currentState === 'granted' ? 'granted' : 'denied';

    inputs.forEach(function (input) {
      input.checked = input.value === selected;
      input.disabled = !serviceAvailable();
    });

    var saveButton = preferencesForm.querySelector('[data-afa-action="save"]');

    if (saveButton) {
      saveButton.disabled = !serviceAvailable();
    }

    if (unavailable) {
      unavailable.hidden = serviceAvailable();
    }
  }

  function syncPromptReservation() {
    var visible = Boolean(prompt && !prompt.hidden);
    var variant = typeof config.promptVariant === 'string' ? config.promptVariant : 'banner';
    var reservesSpace = visible && (variant === 'banner' || (!variant.startsWith('card') && variant !== 'corner'));
    if (fallbackControl) {
      fallbackControl.hidden = visible || Boolean(preferences && !preferences.hidden);
    }
    document.documentElement.classList.toggle(
      'ask-first-analytics-prompt-visible',
      reservesSpace
    );

    if (!reservesSpace) {
      document.documentElement.style.removeProperty('--afa-prompt-height');
      return;
    }

    window.requestAnimationFrame(function () {
      document.documentElement.style.setProperty(
        '--afa-prompt-height',
        Math.ceil(prompt.getBoundingClientRect().height) + 'px'
      );
    });
  }

  function renderState() {
    if (!prompt) {
      return;
    }

    var promptHadFocus = prompt.contains(document.activeElement);
    prompt.hidden = !serviceAvailable() || currentState !== 'unknown';

    if (!prompt.hidden && !prompt.dataset.afaAnnounced) {
      prompt.dataset.afaAnnounced = 'true';
      announce(config.promptAnnouncement || '');
    }

    setPreferenceInputs();
    syncPromptReservation();
    if (prompt.hidden && promptHadFocus) {
      focusVisibleLauncher();
    }
  }

  function focusVisibleLauncher() {
    var launchers = document.querySelectorAll('[data-afa-action="open-preferences"]');
    var offscreenLauncher = null;
    for (var i = 0; i < launchers.length; i += 1) {
      if (launchers[i].getClientRects().length) {
        var rect = launchers[i].getBoundingClientRect();
        if (rect.bottom > 0 && rect.top < window.innerHeight && rect.right > 0 && rect.left < window.innerWidth) {
          launchers[i].focus({ preventScroll: true });
          return;
        }
        offscreenLauncher = offscreenLauncher || launchers[i];
      }
    }
    if (offscreenLauncher) {
      offscreenLauncher.focus();
    }
  }

  function trapFocus(event) {
    if (event.key !== 'Tab' || !preferences) {
      return;
    }

    var focusable = Array.prototype.filter.call(preferences.querySelectorAll(
      'input:not([type="radio"]):not([disabled]), input[type="radio"]:checked:not([disabled]), button:not([disabled]), a[href], [tabindex]:not([tabindex="-1"])'
    ), function (control) {
      return control.tabIndex >= 0 && control.getClientRects().length;
    });

    if (focusable.length === 0) {
      event.preventDefault();
      return;
    }

    var first = focusable[0];
    var last = focusable[focusable.length - 1];

    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  }

  function openPreferences(opener) {
    if (!preferences || !preferences.hidden) {
      return;
    }

    preferenceOpener = opener || document.activeElement;
    if (preferenceStatus) {
      preferenceStatus.textContent = '';
    }
    setPreferenceInputs();
    preferences.hidden = false;
    if (typeof preferences.showModal === 'function') {
      preferences.showModal();
    }
    syncPromptReservation();

    var firstControl = preferences.querySelector('input[name="analytics"]:checked:not([disabled])') ||
      preferences.querySelector('input:not([disabled]), button:not([disabled]), a[href]');

    if (firstControl) {
      firstControl.focus();
    }

    preferences.addEventListener('keydown', trapFocus);

    if (!serviceAvailable()) {
      announce(config.unavailableNotice || '');
    }
  }

  function closePreferences() {
    if (!preferences || preferences.hidden) {
      return;
    }

    preferences.hidden = true;
    if (preferences.open && typeof preferences.close === 'function') {
      preferences.close();
    }
    preferences.removeEventListener('keydown', trapFocus);
    syncPromptReservation();

    if (preferenceOpener && preferenceOpener.isConnected && preferenceOpener.getClientRects().length) {
      preferenceOpener.focus({ preventScroll: true });
    } else {
      focusVisibleLauncher();
    }

    preferenceOpener = null;
  }

  function sanitizedLocation() {
    try {
      var parsed = new URL(window.location.href);
      return parsed.origin + parsed.pathname;
    } catch (error) {
      return window.location.origin + window.location.pathname;
    }
  }

  function sanitizedReferrer() {
    if (!document.referrer) {
      return '';
    }

    try {
      var parsed = new URL(document.referrer);

      if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
        return '';
      }

      return parsed.origin + parsed.pathname;
    } catch (error) {
      return '';
    }
  }

  function anotherGoogleTagExists() {
    if ((typeof window.gtag === 'function' && window.gtag !== ownedGtag) ||
      (!analyticsLoaded && window.dataLayer &&
        (!Array.isArray(window.dataLayer) || window.dataLayer.length || window.dataLayer.push !== Array.prototype.push))) {
      return true;
    }
    return Array.from(document.scripts).some(function (script) {
      if (script === ownedScript) {
        return false;
      }

      try {
        var src = new URL(script.src, window.location.href);
        return (src.hostname === 'www.googletagmanager.com' &&
          (src.pathname.indexOf('/gtag/js') === 0 || src.pathname.indexOf('/gtm.js') === 0)) ||
          (src.hostname === 'www.google-analytics.com' && src.pathname.indexOf('/analytics.js') === 0);
      } catch (error) {
        return false;
      }
    });
  }

  function loadAnalytics() {
    if (analyticsLoaded || !effectivePermission()) {
      return;
    }
    var pageView = healthcareMode ? approvedPage() : {
      page_title: document.title,
      page_location: sanitizedLocation(),
      page_referrer: sanitizedReferrer()
    };
    if (healthcareMode) {
      removeAnalyticsCookies();
    }
    analyticsLoaded = true;
    window['ga-disable-' + config.measurementId] = false;
    window.dataLayer = window.dataLayer || [];
    ownedGtag = function () {
      if (healthcareMode && !bootstrapping) {
        suppressAnalytics();
        return;
      }
      window.dataLayer.push(arguments);
    };
    window.gtag = ownedGtag;
    bootstrapping = true;

    window.gtag('consent', 'default', {
      analytics_storage: 'denied',
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied'
    });
    window.gtag('consent', 'update', {
      analytics_storage: 'granted',
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied'
    });
    window.gtag('js', new Date());
    // Set safe defaults before config so automatic events cannot inherit document metadata.
    window.gtag('set', pageView);
    window.gtag('config', config.measurementId, Object.assign({
      send_page_view: false,
      allow_google_signals: false,
      allow_ad_personalization_signals: false,
      cookie_domain: 'none',
      cookie_expires: 0,
      cookie_update: false
    }, pageView));
    window.gtag('event', 'page_view', pageView);
    bootstrapping = false;

    ownedScript = document.createElement('script');
    ownedScript.async = true;
    ownedScript.referrerPolicy = 'no-referrer';
    ownedScript.src = 'https://www.googletagmanager.com/gtag/js?id=' +
      encodeURIComponent(config.measurementId);
    ownedScript.dataset.askFirstAnalytics = 'true';
    ownedScript.onerror = function () {
      stopAnalytics(false);
    };
    document.head.appendChild(ownedScript);
  }

  function cookiePaths() {
    var paths = ['/'];
    var segments = window.location.pathname.split('/').filter(Boolean);
    var current = '';

    segments.forEach(function (segment) {
      current += '/' + segment;
      paths.push(current);
      paths.push(current + '/');
    });

    return Array.from(new Set(paths));
  }

  function removeAnalyticsCookies() {
    var names = document.cookie
      .split(';')
      .map(function (part) { return part.split('=')[0].trim(); })
      .filter(function (name) { return name === '_ga' || name.indexOf('_ga_') === 0; });
    var domains = [''];
    var labels = window.location.hostname.split('.');
    if (labels.every(function (label) { return /^[a-z0-9-]+$/i.test(label); })) {
      for (var index = 0; index < labels.length - 1; index += 1) {
        var domain = labels.slice(index).join('.');
        domains.push(domain, '.' + domain);
      }
    }

    names.forEach(function (name) {
      cookiePaths().forEach(function (path) {
        domains.forEach(function (domain) {
          var cookie = encodeURIComponent(name) +
            '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; Max-Age=0; path=' + path +
            '; SameSite=Lax';

          if (domain) {
            cookie += '; domain=' + domain;
          }

          if (window.location.protocol === 'https:') {
            cookie += '; Secure';
          }

          document.cookie = cookie;
        });
      });
    });
  }

  function stopAnalytics(reload) {
    runtimeBlocked = true;
    window['ga-disable-' + config.measurementId] = true;
    if (ownedScript) {
      ownedScript.remove();
    }
    if (ownedGtag) {
      window.dataLayer.length = 0;
      window.gtag = function () {};
    }
    removeAnalyticsCookies();
    syncWpConsentApi('denied');
    if (reload && analyticsLoaded && !reloadPending) {
      reloadPending = true;
      window.setTimeout(function () { window.location.reload(); }, 0);
    }
  }

  function broadcast(action) {
    if (channel) {
      try {
        channel.postMessage(action);
      } catch (error) {
        // Storage events remain the cross-tab fallback.
      }
    }
  }

  function suppressAnalytics(reload) {
    localSuppressed = true;
    setSessionFlag(holdKey, true);
    try {
      window.localStorage.setItem(holdKey, '1');
    } catch (error) {
      // The session marker still protects this tab when persistent storage fails.
    }
    broadcast('hold');
    stopAnalytics(reload !== false);
  }

  function withdrawAnalytics() {
    currentState = 'denied';
    setSessionFlag(revokedKey, true);
    var persisted = writeConsent('denied');
    broadcast('deny');
    stopAnalytics(true);
    renderState();
    announce(persisted ? config.withdrawnNotice || '' : config.storageErrorNotice || '');
  }

  function saveChoice(choice) {
    if (choice !== 'granted' && choice !== 'denied') {
      return;
    }

    if (choice === 'denied') {
      closePreferences();
      withdrawAnalytics();
      return;
    }

    if (!writeConsent(choice) || !setSessionFlag(revokedKey, false)) {
      currentState = 'unknown';
      try {
        window.localStorage.removeItem(config.storageKey);
      } catch (error) {
        // Browser restrictions may also prevent removing the previous grant.
      }
      // Keep a loaded tag stopped if this browser cannot persist a revocation.
      suppressAnalytics(setSessionFlag(revokedKey, true));
      renderState();
      announce(config.storageErrorNotice || '');
      return;
    }

    if (!analyticsLoaded && !localSuppressed && !anotherGoogleTagExists()) {
      runtimeBlocked = false;
    }
    currentState = choice;
    renderState();
    closePreferences();
    syncWpConsentApi(choice);

    if (choice === 'granted') {
      if (eligible()) {
        announce(config.savedNotice || '');
        loadAnalytics();
      } else {
        announce(config.sensitiveNotice || config.savedNotice || '');
      }
    } else {
      announce(config.savedNotice || '');
    }
  }

  document.addEventListener('click', function (event) {
    var target = event.target instanceof Element
      ? event.target.closest('[data-afa-action]')
      : null;

    if (!target) {
      return;
    }

    var action = target.getAttribute('data-afa-action');

    if (action === 'open-preferences') {
      event.preventDefault();
      openPreferences(target);
    } else if (action === 'grant') {
      saveChoice('granted');
    } else if (action === 'deny') {
      saveChoice('denied');
    } else if (action === 'cancel') {
      closePreferences();
    }
  });

  if (preferencesForm) {
    preferencesForm.addEventListener('submit', function (event) {
      event.preventDefault();

      var selected = preferencesForm.querySelector('input[name="analytics"]:checked');

      if (selected) {
        saveChoice(selected.value);
      }
    });
  }

  if (preferences) {
    preferences.addEventListener('cancel', function (event) {
      event.preventDefault();
      closePreferences();
    });
    preferences.addEventListener('close', function () {
      if (!preferences.open) {
        closePreferences();
      }
    });
  }

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && preferences && !preferences.hidden) {
      event.preventDefault();
      closePreferences();
    }
  });

  window.AskFirstAnalytics = Object.freeze({
    getState: function () { return currentState; },
    getEffectiveState: function () { return effectivePermission() ? 'granted' : 'denied'; },
    isSuppressed: function () { return localSuppressed; },
    suppress: function () { suppressAnalytics(); },
    openPreferences: openPreferences
  });

  if (config.wpConsentApiActive) {
    document.addEventListener('wp_listen_for_consent_change', function (event) {
      var detail = event.detail || {};
      if (syncingConsent || !Object.prototype.hasOwnProperty.call(detail, 'statistics')) {
        return;
      }
      if (detail.statistics === 'allow' && !eligible()) {
        syncWpConsentApi('denied');
        return;
      }
      var externalChoice = detail.statistics === 'allow' ? 'granted' : 'denied';
      if (externalChoice !== currentState) {
        saveChoice(externalChoice);
      }
    });
  }

  window.addEventListener('storage', function (event) {
    if (event.key === holdKey && event.newValue === '1') {
      localSuppressed = true;
      setSessionFlag(holdKey, true);
      stopAnalytics(true);
    } else if (event.key === config.storageKey) {
      var stored = readConsent();
      if (stored.state !== 'granted') {
        currentState = stored.state;
        setSessionFlag(revokedKey, true);
        stopAnalytics(true);
        renderState();
      }
    }
  });
  if (typeof window.BroadcastChannel === 'function') {
    try {
      channel = new window.BroadcastChannel(config.storageKey);
    } catch (error) {
      channel = null;
    }
    if (channel) {
      channel.onmessage = function (event) {
        if (event.data === 'hold') {
          localSuppressed = true;
          setSessionFlag(holdKey, true);
          stopAnalytics(true);
        } else if (event.data === 'deny') {
          currentState = 'denied';
          setSessionFlag(revokedKey, true);
          stopAnalytics(true);
          renderState();
        }
      };
    }
  }

  function checkLifecycle(event) {
    var stored = readConsent();
    if ((healthcareMode && (window.location.href !== initialLocation || (event && event.persisted))) || readHold()) {
      suppressAnalytics();
    } else if (stored.state !== 'granted' && analyticsLoaded) {
      currentState = stored.state;
      setSessionFlag(revokedKey, true);
      stopAnalytics(true);
      renderState();
    }
  }
  window.addEventListener('pageshow', checkLifecycle);
  if (healthcareMode) {
    ['pushState', 'replaceState'].forEach(function (method) {
      var original = window.history[method];
      window.history[method] = function (state, unused, url) {
        if (url != null && new URL(url, window.location.href).href !== initialLocation) {
          suppressAnalytics();
        }
        return original.apply(this, arguments);
      };
    });
    window.addEventListener('popstate', checkLifecycle);
    window.addEventListener('hashchange', checkLifecycle);
  }
  if ('MutationObserver' in window) {
    new MutationObserver(function () {
      if (analyticsLoaded && !runtimeBlocked && anotherGoogleTagExists()) {
        suppressAnalytics();
      }
    }).observe(document.documentElement, { childList: true, subtree: true });
  }

  localSuppressed = readHold();
  if (healthcareMode && config.sensitiveContext) {
    suppressAnalytics();
  }
  if (validMeasurementId(config.measurementId)) {
    window['ga-disable-' + config.measurementId] = true;
  }
  var stored = readConsent();
  currentState = stored.state;
  renderState();
  if (!effectivePermission()) {
    removeAnalyticsCookies();
  }

  if ('ResizeObserver' in window && prompt) {
    new ResizeObserver(syncPromptReservation).observe(prompt);
  }
  if (currentState === 'granted') {
    loadAnalytics();
  }
  syncWpConsentApi(currentState);
})();
