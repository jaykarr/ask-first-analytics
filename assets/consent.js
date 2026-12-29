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
  var initialPage = pageAddress(window.location.href);
  var holdKey = config.storageKey + '_hold';
  var revokedKey = config.storageKey + '_revoked';
  // Closing the pop-up without choosing. Nothing is allowed; the question waits for the next tab or visit.
  var laterKey = config.storageKey + '_later';
  var modalPrompt = Boolean(prompt && prompt.tagName === 'DIALOG' && typeof prompt.showModal === 'function');
  // Also kept in memory, because a browser that refuses storage must still let go of the page.
  var dismissed = false;
  var movedHeaders = [];
  // "Held" lasts for the browser session. "Blocked" is about this page view only.
  var held = false;
  var pageBlocked = false;
  var blockReason = '';
  var syncingConsent = false;
  var ownedGtag = null;
  var ownedScript = null;
  var bootstrapping = false;
  var reloadPending = false;
  var channel = null;
  var consentLifetime = 365 * 24 * 60 * 60 * 1000;

  // Moving to an anchor stays on the same page; a new path or query does not.
  function pageAddress(address) {
    return new URL(address, window.location.href).href.split('#')[0];
  }

  function sessionValue(key) {
    try {
      return window.sessionStorage.getItem(key);
    } catch (error) {
      return undefined;
    }
  }

  function setSessionValue(key, value) {
    try {
      if (value === null) {
        window.sessionStorage.removeItem(key);
      } else {
        window.sessionStorage.setItem(key, value);
      }
      return true;
    } catch (error) {
      return false;
    }
  }

  // A session cookie covers every tab and ends with the browser session.
  function readHold() {
    return sessionValue(holdKey) === '1' ||
      ('; ' + document.cookie).indexOf('; ' + holdKey + '=1') !== -1;
  }

  function writeHold() {
    setSessionValue(holdKey, '1');
    document.cookie = holdKey + '=1; path=/; SameSite=Lax' +
      (window.location.protocol === 'https:' ? '; Secure' : '');
  }

  // Before 1.4.0 a hold was permanent and Allow could not clear it.
  function removeLegacyHold() {
    try {
      window.localStorage.removeItem(holdKey);
    } catch (error) {
      // Without storage there is no legacy hold to remove.
    }
  }

  function globalPrivacyControl() {
    return !config.checkMode && window.navigator.globalPrivacyControl === true;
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

  // A cached page can be served for an address that carries a query. The owner's check uses one itself.
  function requestData() {
    return Boolean(window.location.search) && !config.checkMode;
  }

  function eligible() {
    return Boolean(serviceAvailable() && config.analyticsAllowed && !held && !pageBlocked &&
      Number(config.validUntil) * 1000 > Date.now() && !anotherGoogleTagExists() &&
      (!healthcareMode || (approvedPage() && !requestData() && !sensitiveContentExists())));
  }

  function effectivePermission() {
    return currentState === 'granted' && eligible();
  }

  function validMeasurementId(value) {
    return typeof value === 'string' && /^G-[A-Z0-9]+$/.test(value);
  }

  function validConsentRecord(record) {
    var updated = record ? Date.parse(record.updated) : NaN;
    return Boolean(
      record &&
      Number(record.version) === Number(config.consentVersion) &&
      (record.analytics === 'granted' || record.analytics === 'denied') &&
      (!config.policyVersion || record.policyVersion === config.policyVersion) &&
      updated <= Date.now() + 300000 && updated > Date.now() - consentLifetime
    );
  }

  function readConsent() {
    var unknown = globalPrivacyControl() ? 'denied' : 'unknown';
    // Set when a withdrawal could not replace the stored grant. Only a newer grant outranks it.
    var revoked = sessionValue(revokedKey);
    var revokedAt = Number(revoked || 0);
    if (revoked === undefined) {
      // Without session storage a failed withdrawal could not be remembered.
      return 'denied';
    }

    try {
      var record = JSON.parse(window.localStorage.getItem(config.storageKey) || 'null');

      if (!validConsentRecord(record)) {
        return revokedAt ? 'denied' : unknown;
      }

      if (record.analytics === 'granted' && ((revokedAt && Date.parse(record.updated) <= revokedAt) ||
        (globalPrivacyControl() && !record.gpc))) {
        return 'denied';
      }

      return record.analytics;
    } catch (error) {
      return revokedAt ? 'denied' : unknown;
    }
  }

  function writeConsent(analytics) {
    var record = {
      version: Number(config.consentVersion),
      analytics: analytics,
      updated: new Date().toISOString(),
      policyVersion: config.policyVersion || '',
      // Remembers that the visitor chose this knowing their browser signals an objection.
      gpc: globalPrivacyControl()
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
   * Tells other plugins about a decision. No decision means nothing to tell.
   */
  function syncWpConsentApi(choice) {
    if (!config.wpConsentApiActive || config.checkMode || choice === 'unknown' ||
      typeof window.wp_set_consent !== 'function') {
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
    if (modalPrompt || variant === 'modal') {
      reservesSpace = false;
    }
    var onTop = reservesSpace && variant === 'bar-top';
    document.documentElement.classList.toggle(
      'ask-first-analytics-prompt-visible',
      reservesSpace && !onTop
    );
    document.documentElement.classList.toggle('ask-first-analytics-prompt-top', onTop);
    restoreHeaders();

    if (!reservesSpace) {
      document.documentElement.style.removeProperty('--afa-prompt-height');
      return;
    }

    window.requestAnimationFrame(function () {
      document.documentElement.style.setProperty(
        '--afa-prompt-height',
        Math.ceil(prompt.getBoundingClientRect().height) + 'px'
      );
      if (onTop) {
        clearHeaders();
      }
    });
  }

  function restoreHeaders() {
    movedHeaders.forEach(function (moved) {
      moved.node.style.setProperty('top', moved.value, moved.priority);
    });
    movedHeaders = [];
  }

  // A header fixed to the top of the window ignores the space reserved for the top bar, so its menu
  // would be hidden until the visitor chooses. It moves below the bar until then.
  function clearHeaders() {
    if (!document.documentElement.classList.contains('ask-first-analytics-prompt-top') || prompt.hidden) {
      return;
    }
    var bar = prompt.getBoundingClientRect();
    var pinned = function (node) {
      var position = window.getComputedStyle(node).position;
      return position === 'fixed' || position === 'sticky' || (position === 'absolute' && window.scrollY === 0);
    };
    if (movedHeaders.some(function (moved) { return !pinned(moved.node); })) {
      restoreHeaders();
    }
    // A header can be shorter than the bar, or start a little below the top.
    var middle = bar.left + bar.width / 2;
    var behind = document.elementsFromPoint(middle, bar.top + 2)
      .concat(document.elementsFromPoint(middle, bar.top + bar.height / 2));
    behind.forEach(function (node) {
      var header = null;
      if (root.contains(node)) {
        return;
      }
      for (; node && node !== document.body && node !== document.documentElement; node = node.parentElement) {
        header = node.id !== 'wpadminbar' && pinned(node) ? node : header;
      }
      if (!header || header.getBoundingClientRect().height > window.innerHeight / 2 ||
        movedHeaders.some(function (moved) { return moved.node === header; })) {
        return;
      }
      movedHeaders.push({
        node: header,
        value: header.style.getPropertyValue('top'),
        priority: header.style.getPropertyPriority('top')
      });
      var top = parseFloat(window.getComputedStyle(header).top) || 0;
      header.style.setProperty('top', Math.ceil(top + bar.height) + 'px', 'important');
    });
  }

  function renderState() {
    if (!prompt) {
      return;
    }

    var promptHadFocus = prompt.contains(document.activeElement);
    prompt.hidden = !serviceAvailable() || currentState !== 'unknown' ||
      (modalPrompt && (dismissed || sessionValue(laterKey) === '1'));
    if (modalPrompt && prompt.hidden && prompt.open) {
      prompt.close();
    } else if (modalPrompt && !prompt.hidden && !prompt.open) {
      prompt.showModal();
      // Neither button is focused first, so a stray Enter or Space cannot decide.
      var title = prompt.querySelector('[data-afa-part="title"]');
      if (title) {
        title.tabIndex = -1;
        title.focus();
      }
    }

    if (!prompt.hidden && !prompt.dataset.afaAnnounced) {
      prompt.dataset.afaAnnounced = 'true';
      announce(config.promptAnnouncement || '');
    }

    setPreferenceInputs();
    syncPromptReservation();
    // A pop-up returns the focus to where the visitor was, not to the end of the page.
    if (prompt.hidden && promptHadFocus && !modalPrompt) {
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

  // Consent plugins, such as Site Kit's consent mode, queue consent defaults without loading any tag.
  function onlyConsentIsQueued() {
    return Array.isArray(window.dataLayer) && window.dataLayer.length > 0 &&
      window.dataLayer.push === Array.prototype.push &&
      window.dataLayer.every(function (entry) {
        return entry && entry[0] === 'consent' && (entry[1] === 'default' || entry[1] === 'update');
      });
  }

  function anotherGoogleTagExists() {
    if (analyticsLoaded || !onlyConsentIsQueued()) {
      if ((typeof window.gtag === 'function' && window.gtag !== ownedGtag) ||
        (!analyticsLoaded && window.dataLayer &&
          (!Array.isArray(window.dataLayer) || window.dataLayer.length || window.dataLayer.push !== Array.prototype.push))) {
        return true;
      }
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

  // The server already inspected this page. This catches content added by scripts since then.
  function sensitiveContentExists() {
    var hosts = Array.isArray(config.providerHosts) ? config.providerHosts : [];
    var embedded = Array.from(document.querySelectorAll('iframe[src], script[src], form[action]')).some(function (node) {
      try {
        var url = new URL(node.getAttribute('src') || node.getAttribute('action'), window.location.href);
        return hosts.some(function (entry) {
          var slash = entry.indexOf('/');
          var host = slash === -1 ? entry : entry.slice(0, slash);
          var path = slash === -1 ? '' : entry.slice(slash);
          return (url.hostname === host || url.hostname.slice(-host.length - 1) === '.' + host) &&
            url.pathname.indexOf(path) === 0;
        });
      } catch (error) {
        return false;
      }
    });

    return embedded || Array.from(document.forms).some(function (form) {
      return !root.contains(form) && String(form.getAttribute('action') || '').indexOf('wp-comments-post.php') === -1 &&
        form.querySelector('textarea, input[type="tel"], input[type="password"], input[type="file"], input[type="date"], input[type="radio"]');
    });
  }

  function loadAnalytics() {
    if (analyticsLoaded || !effectivePermission()) {
      return;
    }
    var pageView = healthcareMode ? approvedPage() : {
      page_title: String(config.pageTitle || ''),
      page_location: sanitizedLocation(),
      page_referrer: sanitizedReferrer()
    };
    if (healthcareMode) {
      removeAnalyticsCookies();
    }
    analyticsLoaded = true;
    window['ga-disable-' + config.measurementId] = false;
    window.dataLayer = window.dataLayer || [];
    // Only consent commands can be waiting here. This plugin sets its own, so nothing else decides for its tag.
    window.dataLayer.length = 0;
    ownedGtag = function () {
      if (healthcareMode && !bootstrapping) {
        if (arguments[0] === 'consent') {
          // A consent plugin repeating the visitor's choice. Ignored: it cannot widen what was set below.
          return;
        }
        // Another script tried to add its own event. Nothing beyond the page view is allowed.
        blockPage('other_event');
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
    ownedScript.onerror = function () { blockPage('not_loaded'); };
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
    // Once Google's script has run on a page, only a fresh page may start it again.
    pageBlocked = pageBlocked || analyticsLoaded;
    window['ga-disable-' + config.measurementId] = true;
    if (ownedScript) {
      ownedScript.remove();
    }
    if (ownedGtag) {
      window.dataLayer.length = 0;
      window.gtag = function () {};
    }
    removeAnalyticsCookies();
    if (currentState !== 'unknown') {
      syncWpConsentApi('denied');
    }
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
        // Other tabs look again when they are shown.
      }
    } else if (action === 'hold') {
      try {
        // Writing and removing a value notifies other tabs and leaves nothing behind.
        window.localStorage.setItem(holdKey, '1');
        window.localStorage.removeItem(holdKey);
      } catch (error) {
        // Other tabs look again when they are shown.
      }
    }
  }

  function blockPage(reason) {
    if (!pageBlocked) {
      pageBlocked = true;
      blockReason = reason;
      stopAnalytics(false);
    }
  }

  function holdAnalytics() {
    held = true;
    writeHold();
    broadcast('hold');
    stopAnalytics(false);
  }

  function withdrawAnalytics() {
    currentState = 'denied';
    var persisted = writeConsent('denied');
    setSessionValue(revokedKey, persisted ? null : String(Date.now()));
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

    if (!writeConsent(choice) || !setSessionValue(revokedKey, null)) {
      currentState = 'unknown';
      try {
        window.localStorage.removeItem(config.storageKey);
      } catch (error) {
        // Browser restrictions may also prevent removing the previous grant.
      }
      setSessionValue(revokedKey, String(Date.now()));
      // An open pop-up would hide the message below and block the page.
      dismissed = true;
      blockPage('storage');
      renderState();
      announce(config.storageErrorNotice || '');
      return;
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
        announce((held ? config.heldNotice : config.sensitiveNotice) || config.savedNotice || '');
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

  if (modalPrompt) {
    var closeForNow = function () {
      if (!prompt.hidden && currentState === 'unknown') {
        dismissed = true;
        setSessionValue(laterKey, '1');
        renderState();
        announce(config.dismissedNotice || '');
      }
    };
    prompt.addEventListener('cancel', function (event) {
      event.preventDefault();
      closeForNow();
    });
    prompt.addEventListener('close', closeForNow);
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

  // Lets the owner's browser check say what stopped analytics on the page it opened.
  function stopReason() {
    if (pageBlocked) {
      return blockReason;
    }
    if (eligible()) {
      return '';
    }
    return held ? 'held' : anotherGoogleTagExists() ? 'other_tag' : healthcareMode && sensitiveContentExists() ? 'form' : 'unknown';
  }

  var api = {
    getState: function () { return currentState; },
    getEffectiveState: function () { return effectivePermission() ? 'granted' : 'denied'; },
    isSuppressed: function () { return held; },
    suppress: holdAnalytics,
    openPreferences: openPreferences
  };
  if (config.checkMode) {
    api.getStopReason = stopReason;
  }
  window.AskFirstAnalytics = Object.freeze(api);

  if (config.wpConsentApiActive) {
    document.addEventListener('wp_listen_for_consent_change', function (event) {
      var detail = event.detail || {};
      if (syncingConsent || !Object.prototype.hasOwnProperty.call(detail, 'statistics')) {
        return;
      }
      // Another plugin can take permission away, but only the visitor can give it here.
      if (detail.statistics === 'deny' && currentState === 'granted') {
        withdrawAnalytics();
      } else if (detail.statistics === 'allow') {
        syncWpConsentApi(currentState);
      }
    });
  }

  // Another tab decided. Its choice applies here, except that a running page never starts twice.
  function followOtherTab() {
    var state = readConsent();
    if (state === currentState) {
      return;
    }
    currentState = state;
    if (state === 'granted') {
      loadAnalytics();
    } else {
      stopAnalytics(true);
    }
    renderState();
  }
  function lookAgain() {
    if (readHold() && !held) {
      held = true;
      stopAnalytics(false);
    }
    followOtherTab();
  }
  window.addEventListener('storage', function (event) {
    if (event.key === config.storageKey) {
      followOtherTab();
    } else if (event.key === holdKey) {
      // The signal itself is enough: the cookie behind it can reach this tab later.
      if (event.newValue === '1' && !held) {
        held = true;
        stopAnalytics(false);
      }
      lookAgain();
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
          held = true;
          stopAnalytics(false);
        } else if (event.data === 'deny') {
          if (readConsent() === 'granted') {
            setSessionValue(revokedKey, String(Date.now()));
          }
          followOtherTab();
        }
      };
    }
  }

  // A page restored by the back button, or a tab left open, keeps its old state.
  window.addEventListener('pageshow', lookAgain);
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') {
      lookAgain();
    }
  });
  if (healthcareMode) {
    // Themes that swap pages without loading them show content nobody reviewed under this address.
    ['pushState', 'replaceState'].forEach(function (method) {
      var original = window.history[method];
      window.history[method] = function (state, unused, url) {
        if (url !== undefined && url !== null && pageAddress(url) !== initialPage) {
          blockPage('address');
        }
        return original.apply(this, arguments);
      };
    });
    window.addEventListener('popstate', function () {
      if (pageAddress(window.location.href) !== initialPage) {
        blockPage('address');
      }
    });
  }
  if ('MutationObserver' in window) {
    var inspecting = false;
    new MutationObserver(function () {
      if (!analyticsLoaded || pageBlocked) {
        return;
      }
      if (anotherGoogleTagExists()) {
        blockPage('other_tag');
        return;
      }
      if (healthcareMode && !inspecting) {
        inspecting = true;
        window.setTimeout(function () {
          inspecting = false;
          if (sensitiveContentExists()) {
            blockPage('form');
          }
        }, 50);
      }
    }).observe(document.documentElement, { childList: true, subtree: true });
  }

  removeLegacyHold();
  held = readHold();
  if (validMeasurementId(config.measurementId)) {
    window['ga-disable-' + config.measurementId] = true;
  }
  if (healthcareMode && config.sensitiveContext) {
    holdAnalytics();
  }
  currentState = readConsent();
  renderState();
  if (!effectivePermission()) {
    removeAnalyticsCookies();
  }

  if ('ResizeObserver' in window && prompt) {
    new ResizeObserver(syncPromptReservation).observe(prompt);
  }
  if (config.promptVariant === 'bar-top') {
    window.addEventListener('scroll', clearHeaders, { passive: true });
  }
  if (currentState === 'granted') {
    loadAnalytics();
  }
  syncWpConsentApi(currentState);
})();
