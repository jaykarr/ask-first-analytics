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
  var unavailable = root.querySelector('[data-afa-unavailable]');
  var status = root.querySelector('[data-afa-part="status"]');
  var analyticsLoaded = false;
  var currentState = 'unknown';
  var preferenceOpener = null;

  function validMeasurementId(value) {
    return typeof value === 'string' && /^G-[A-Z0-9]+$/.test(value);
  }

  function validConsentRecord(record) {
    return Boolean(
      record &&
      Number(record.version) === Number(config.consentVersion) &&
      (record.analytics === 'granted' || record.analytics === 'denied')
    );
  }

  function readConsent() {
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
      updated: new Date().toISOString()
    };

    try {
      window.localStorage.setItem(config.storageKey, JSON.stringify(record));
      return true;
    } catch (error) {
      return false;
    }
  }

  function announce(message) {
    if (!status) {
      return;
    }

    status.textContent = '';

    window.requestAnimationFrame(function () {
      status.textContent = message || '';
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

    var status = choice === 'granted' ? 'allow' : 'deny';
    window.wp_set_consent('statistics', status);
    window.wp_set_consent('statistics-anonymous', status);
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
    var reservesSpace = visible && (config.promptVariant === 'banner' || (!config.promptVariant.startsWith('card') && config.promptVariant !== 'corner'));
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

    prompt.hidden = !serviceAvailable() || currentState !== 'unknown';

    if (!prompt.hidden && !prompt.dataset.afaAnnounced) {
      prompt.dataset.afaAnnounced = 'true';
      announce(config.promptAnnouncement || '');
    }

    setPreferenceInputs();
    syncPromptReservation();
  }

  function trapFocus(event) {
    if (event.key !== 'Tab' || !preferences) {
      return;
    }

    var focusable = preferences.querySelectorAll(
      'input:not([disabled]), button:not([disabled]), a[href], [tabindex]:not([tabindex="-1"])'
    );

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
    if (!preferences) {
      return;
    }

    preferenceOpener = opener || document.activeElement;
    setPreferenceInputs();
    preferences.hidden = false;

    var firstControl = preferences.querySelector(
      'input:not([disabled]), button:not([disabled]), a[href]'
    );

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
    preferences.removeEventListener('keydown', trapFocus);

    if (preferenceOpener && typeof preferenceOpener.focus === 'function') {
      preferenceOpener.focus();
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
    return Array.from(document.scripts).some(function (script) {
      if (script.dataset.askFirstAnalytics === 'true') {
        return false;
      }

      try {
        var src = new URL(script.src, window.location.href);
        return src.hostname === 'www.googletagmanager.com' &&
          (src.pathname.indexOf('/gtag/js') === 0 || src.pathname.indexOf('/gtm.js') === 0);
      } catch (error) {
        return false;
      }
    });
  }

  function loadAnalytics() {
    if (
      analyticsLoaded ||
      currentState !== 'granted' ||
      !serviceAvailable() ||
      !config.analyticsAllowed ||
      anotherGoogleTagExists()
    ) {
      return;
    }

    analyticsLoaded = true;
    window.dataLayer = window.dataLayer || [];
    window.gtag = window.gtag || function () {
      window.dataLayer.push(arguments);
    };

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
    window.gtag('config', config.measurementId, {
      send_page_view: false,
      allow_google_signals: false,
      allow_ad_personalization_signals: false
    });

    var pageView = {
      page_title: document.title,
      page_location: sanitizedLocation()
    };
    var referrer = sanitizedReferrer();

    if (referrer) {
      pageView.page_referrer = referrer;
    }

    window.gtag('event', 'page_view', pageView);

    var script = document.createElement('script');
    script.async = true;
    script.src = 'https://www.googletagmanager.com/gtag/js?id=' +
      encodeURIComponent(config.measurementId);
    script.dataset.askFirstAnalytics = 'true';
    script.onerror = function () {
      window['ga-disable-' + config.measurementId] = true;
    };
    document.head.appendChild(script);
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
    var domains = ['', window.location.hostname, '.' + window.location.hostname];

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

  function withdrawAnalytics() {
    if (!writeConsent('denied')) {
      currentState = 'denied';
      window['ga-disable-' + config.measurementId] = true;
      renderState();
      announce(config.storageErrorNotice || '');
      return;
    }

    currentState = 'denied';
    window['ga-disable-' + config.measurementId] = true;

    if (typeof window.gtag === 'function') {
      window.gtag('consent', 'update', {
        analytics_storage: 'denied',
        ad_storage: 'denied',
        ad_user_data: 'denied',
        ad_personalization: 'denied'
      });
    }

    removeAnalyticsCookies();
    renderState();
    syncWpConsentApi('denied');
    announce(config.withdrawnNotice || '');

    window.setTimeout(function () {
      window.location.reload();
    }, 250);
  }

  function saveChoice(choice) {
    if (choice !== 'granted' && choice !== 'denied') {
      return;
    }

    var previousState = currentState;

    if (choice === 'denied' && previousState === 'granted') {
      closePreferences();
      withdrawAnalytics();
      return;
    }

    if (!writeConsent(choice)) {
      announce(config.storageErrorNotice || '');
      currentState = 'unknown';
      renderState();
      return;
    }

    currentState = choice;
    renderState();
    closePreferences();
    syncWpConsentApi(choice);

    if (choice === 'granted') {
      if (config.analyticsAllowed) {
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

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && preferences && !preferences.hidden) {
      event.preventDefault();
      closePreferences();
    }
  });

  var stored = readConsent();
  currentState = stored.state;
  renderState();

  if ('ResizeObserver' in window && prompt) {
    new ResizeObserver(syncPromptReservation).observe(prompt);
  }

  if (currentState === 'granted') {
    loadAnalytics();
  }

  window.AskFirstAnalytics = Object.freeze({
    getState: function () { return currentState; },
    openPreferences: openPreferences
  });

  /**
   * Listen for consent changes from an external CMP via the WP Consent API.
   * If another consent plugin calls wp_set_consent('statistics', 'allow'),
   * this handler synchronizes Ask First Analytics to match.
   */
  if (config.wpConsentApiActive) {
    document.addEventListener('wp_listen_for_consent_change', function (event) {
      var detail = event.detail || {};

      if (!detail.hasOwnProperty('statistics')) {
        return;
      }

      var externalChoice = detail.statistics === 'allow' ? 'granted' : 'denied';

      if (externalChoice !== currentState) {
        saveChoice(externalChoice);
      }
    });
  }
})();
