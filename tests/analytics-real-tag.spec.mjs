import fs from 'node:fs/promises';
import path from 'node:path';
import { createHash } from 'node:crypto';
import { runInNewContext } from 'node:vm';
import { test, expect } from 'playwright/test';
import { collectionEntries, inspectGoogleTraffic, isGoogleTrackingRequest } from './fixtures/real-tag-wire.mjs';

const canary = 'AFA_SYNTHETIC_PATIENT_CANARY_7931';
const requiredKeys = ['AFA_REAL_GA_ID', 'AFA_STAGING_URL', 'AFA_SENSITIVE_PATHS', 'AFA_STAGING_SYNTHETIC'];
const configured = requiredKeys.some(key => Boolean(process.env[key]))
  || Boolean(process.env.AFA_APPROVED_PATHS || process.env.AFA_APPROVED_PATH);
const observeMs = 3000;

function forbiddenGaId(value, measurementId) {
  if (!value) return '';
  if (!/^G-[A-Z0-9]+$/.test(value)) throw new Error('AFA_FORBIDDEN_GA_ID must be a GA4 web-stream ID.');
  if (value === measurementId) throw new Error('The test measurement ID must not match AFA_FORBIDDEN_GA_ID.');
  return value;
}

function referencesForbiddenGaId(url, body, measurementId) {
  if (!measurementId) return false;
  return [url, body].some(value => {
    // IDs are ASCII; a separate malformed escape must not conceal an encoded ID.
    const decoded = value.replace(/%([0-9a-f]{2})/gi, (_, hex) => String.fromCharCode(Number.parseInt(hex, 16)));
    return value.toUpperCase().includes(measurementId) || decoded.toUpperCase().includes(measurementId);
  });
}

function observeCollectionFetch() {
  const nativeFetch = window.fetch;
  const pending = [];
  Object.defineProperty(window, '__afaFlushFetchOutcomes', { value: () => Promise.allSettled(pending) });
  window.fetch = function (...args) {
    const promise = nativeFetch.apply(this, args);
    const input = args[0];
    const request = typeof Request === 'function' && input instanceof Request ? input : null;
    const rawUrl = typeof input === 'string' ? input : request ? request.url : input instanceof URL ? input.href : '';
    let url;
    try { url = new URL(rawUrl, window.location.href); } catch { return promise; }
    if (!(url.hostname === 'google-analytics.com' || url.hostname.endsWith('.google-analytics.com')) || url.pathname !== '/g/collect') return promise;
    const method = String(args[1]?.method || request?.method || 'GET').toUpperCase();
    const report = fetchOutcome => {
      const observation = Promise.resolve(window.__afaReportFetchOutcome({ url: url.href, method, fetchOutcome })).catch(() => {});
      pending.push(observation);
    };
    promise.then(
      response => report({ resolved: true, type: response.type, status: response.status, ok: response.ok }),
      error => report({ resolved: false, error: String(error) })
    ).catch(() => {});
    return promise;
  };
}

function readConfiguration() {
  for (const key of requiredKeys) {
    if (!process.env[key]) throw new Error(`Missing real-tag configuration: ${key}`);
  }
  if (process.env.AFA_STAGING_SYNTHETIC !== '1') {
    throw new Error('Use synthetic-only, non-production staging and set AFA_STAGING_SYNTHETIC=1.');
  }
  const site = new URL(process.env.AFA_STAGING_URL);
  if (site.protocol !== 'https:' || site.username || site.password || site.search || site.hash) {
    throw new Error('AFA_STAGING_URL must be a trusted HTTPS staging origin/base path without credentials or parameters.');
  }
  const measurementId = process.env.AFA_REAL_GA_ID;
  if (!/^G-[A-Z0-9]+$/.test(measurementId)) throw new Error('AFA_REAL_GA_ID must be a GA4 web-stream ID.');
  const forbiddenMeasurementId = forbiddenGaId(process.env.AFA_FORBIDDEN_GA_ID, measurementId);
  const approvedPaths = process.env.AFA_APPROVED_PATHS
    ? JSON.parse(process.env.AFA_APPROVED_PATHS)
    : [process.env.AFA_APPROVED_PATH];
  const sensitivePaths = JSON.parse(process.env.AFA_SENSITIVE_PATHS);
  for (const [name, values] of [['approved', approvedPaths], ['sensitive', sensitivePaths]]) {
    if (!Array.isArray(values) || !values.length || new Set(values).size !== values.length) {
      throw new Error(`Provide a nonempty, unique ${name} path array.`);
    }
    for (const value of values) {
      if (typeof value !== 'string' || !value.startsWith('/') || value.startsWith('//')) {
        throw new Error(`Invalid ${name} path.`);
      }
      const target = new URL(value, site);
      if (target.origin !== site.origin || target.search || target.hash || target.pathname !== value) {
        throw new Error(`Use canonical same-origin paths without query strings or fragments: ${value}`);
      }
    }
  }
  return { site, measurementId, forbiddenMeasurementId, approvedPaths, sensitivePaths };
}

function checkDocument(document) {
  expect(document.status, 'A reviewed route must return a successful document, not an error page.').toBeGreaterThanOrEqual(200);
  expect(document.status).toBeLessThan(300);
  expect(new URL(document.final_url).href, 'The tested document must be the requested canonical route.').toBe(new URL(document.requested_url).href);
}

async function navigateTracked(run, url) {
  const response = await run.page.goto(url, { waitUntil: 'load' });
  const document = { requested_url: url, final_url: run.page.url(), status: response?.status() ?? null };
  run.evidence.documents.push(document);
  checkDocument(document);
  return run.page.locator('#ask-first-analytics-config').evaluate(node => JSON.parse(node.textContent));
}

async function openTracked(browser, url, allEvidence, forbiddenMeasurementId) {
  const context = await browser.newContext({ serviceWorkers: 'block' });
  const records = [];
  const pending = [];
  const fetchOutcomes = [];
  const requestRecords = new WeakMap();
  context.on('request', request => {
    const forbidden = referencesForbiddenGaId(request.url(), request.postData() || '', forbiddenMeasurementId);
    if (!isGoogleTrackingRequest(request.url()) && !forbidden) return;
    const record = { url: request.url(), method: request.method(), resourceType: request.resourceType(), body: request.postData() || '', headers: {}, at: new Date().toISOString() };
    if (forbidden) record.blocked_forbidden_id = forbiddenMeasurementId;
    records.push(record);
    requestRecords.set(request, record);
    pending.push(request.allHeaders().then(headers => { record.headers = headers; }).catch(() => { record.headersUnavailable = true; }));
  });
  context.on('response', response => {
    const record = requestRecords.get(response.request());
    if (!record) return;
    record.status = response.status();
    const target = new URL(record.url);
    if (target.hostname === 'www.googletagmanager.com' && ['/gtag/js', '/gtag/destination'].includes(target.pathname)) {
      pending.push(response.body().then(body => {
        record.script_sha256 = createHash('sha256').update(body).digest('hex');
        record.script_bytes = body.length;
      }).catch(() => { record.script_body_unavailable = true; }));
    }
  });
  context.on('requestfailed', request => {
    const record = requestRecords.get(request);
    if (record) record.failure = request.failure()?.errorText || 'Request failed';
  });
  if (forbiddenMeasurementId) {
    await context.route('**/*', async route => {
      const request = route.request();
      if (referencesForbiddenGaId(request.url(), request.postData() || '', forbiddenMeasurementId)) {
        await route.abort('blockedbyclient');
        return;
      }
      await route.continue();
    });
  }
  await context.exposeBinding('__afaReportFetchOutcome', (_, outcome) => { fetchOutcomes.push(outcome); });
  await context.addInitScript(observeCollectionFetch);
  const page = await context.newPage();
  const evidence = { path: new URL(url).pathname, records, documents: [] };
  allEvidence.push(evidence);
  const run = { context, page, records, evidence, flush: async () => {
    await Promise.all(context.pages().map(currentPage => currentPage.evaluate(() => window.__afaFlushFetchOutcomes?.()).catch(() => {})));
    let captured = 0;
    while (captured < pending.length) {
      const batch = pending.slice(captured);
      captured = pending.length;
      await Promise.all(batch);
    }
    for (const outcome of fetchOutcomes) {
      if (outcome.recorded) continue;
      const record = records.find(record => !record.fetchOutcome && record.resourceType === 'fetch' && record.url === outcome.url && record.method === outcome.method);
      if (record) {
        record.fetchOutcome = outcome.fetchOutcome;
        outcome.recorded = true;
      }
    }
  } };
  try {
    run.config = await navigateTracked(run, url);
    return run;
  } catch (error) {
    await run.flush();
    await context.close();
    await run.flush();
    throw error;
  }
}

function checkConfiguration(config, settings, approved) {
  expect(config.pluginVersion).toBe('1.4.0');
  expect(config.healthcareMode).toBe(true);
  expect(config.qualificationMode).toBe(true);
  expect(['local', 'development', 'staging']).toContain(config.environment);
  expect(config.measurementId).toBe(settings.measurementId);
  expect(config.reviewContextHash).toMatch(/^[a-f0-9]{64}$/);
  expect(config.serviceAvailable).toBe(true);
  expect(config.analyticsAllowed).toBe(approved);
  if (approved) {
    expect(config.approvedPage.page_title).toMatch(/^Public page [1-9]\d*$/);
    const location = new URL(config.approvedPage.page_location);
    expect(location.origin).toBe(settings.site.origin);
    expect(location.pathname).toMatch(/\/analytics\/page-[1-9]\d*\/$/);
    expect(location.search + location.hash).toBe('');
    expect(config.approvedPage.page_referrer).toBe('');
  }
}

async function noTraffic(run) {
  await run.page.waitForTimeout(observeMs);
  await run.flush();
  expect(run.records, 'No Google tag, Analytics, or Ads request is permitted in this state.').toEqual([]);
}

async function grant(run, settings) {
  await noTraffic(run);
  await run.page.evaluate(value => {
    document.title = value;
    const input = document.createElement('input');
    input.name = 'patient_canary';
    input.value = `${value}_INITIAL`;
    const form = document.createElement('form');
    form.id = 'afa-synthetic-wire-form';
    form.addEventListener('submit', event => event.preventDefault());
    form.append(input);
    document.body.append(form);
  }, canary);
  const grantStart = run.records.length;
  await run.page.locator('[data-afa-action="grant"]').click();
  expect(await run.page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('granted');
  expect(await run.page.evaluate(() => window.AskFirstAnalytics.getEffectiveState())).toBe('granted');
  await expect.poll(() => run.records.slice(grantStart).some(record => collectionEntries(record).some(entry => entry.en === 'page_view')), { timeout: 30000 }).toBe(true);
  await run.page.locator('#afa-synthetic-wire-form input').fill(`${canary}_TYPED`);
  await run.page.evaluate(() => {
    document.getElementById('afa-synthetic-wire-form').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    document.body.style.minHeight = '200vh';
    window.scrollTo(0, document.body.scrollHeight);
  });
  await run.page.waitForTimeout(observeMs);
  await run.flush();
  const events = inspectGoogleTraffic(run.records, { measurementId: settings.measurementId, approvedPage: run.config.approvedPage, canary });
  expect(events.filter(entry => entry.en === 'page_view')).toHaveLength(1);
  expect(run.records.some(record => new URL(record.url).pathname === '/gtag/js')).toBe(true);
  const cookies = (await run.context.cookies()).filter(cookie => /^_ga(?:_|$)/.test(cookie.name));
  expect(cookies.length, 'The real SDK must produce inspectable GA cookies after grant.').toBeGreaterThan(0);
  for (const cookie of cookies) {
    expect(cookie.domain).toBe(settings.site.hostname);
    expect(cookie.expires).toBe(-1);
  }
  run.evidence.cookies_after_grant = cookies;
  return events;
}

test('real wire decoder rejects unknown events, destinations, custom data and referrers', () => {
  expect(isGoogleTrackingRequest('https://region1.analytics.google.com/anything')).toBe(true);
  expect(isGoogleTrackingRequest('https://google-analytics.com.attacker.test/g/collect')).toBe(false);
  const approvedPage = { page_title: 'Public page 42', page_location: 'https://example.test/analytics/page-42/' };
  const base = { url: 'https://www.google-analytics.com/g/collect?v=2&tid=G-WIRE123&npa=1', method: 'POST', status: 204, headers: {}, body: 'en=page_view&dl=https%3A%2F%2Fexample.test%2Fanalytics%2Fpage-42%2F&dt=Public+page+42' };
  const tag = { url: 'https://www.googletagmanager.com/gtag/js?id=G-WIRE123', method: 'GET', status: 200, headers: {}, body: '' };
  const options = { approvedPage, measurementId: 'G-WIRE123', canary };
  const reviewedSdk = { ...base, url: `${base.url}&ngs=1&_nsi=1&rcb=12&_tu=wAg` };
  const canceledOpaque = {
    ...reviewedSdk, failure: 'net::ERR_ABORTED', resourceType: 'fetch',
    fetchOutcome: { resolved: true, type: 'opaque', status: 0, ok: false }
  };
  expect(inspectGoogleTraffic([base], options)).toHaveLength(1);
  expect(inspectGoogleTraffic([reviewedSdk], options)).toHaveLength(1);
  expect(inspectGoogleTraffic([canceledOpaque], options)).toHaveLength(1);
  for (const rcb of ['0', '19']) {
    expect(inspectGoogleTraffic([{ ...reviewedSdk, url: reviewedSdk.url.replace('rcb=12', `rcb=${rcb}`) }], options)).toHaveLength(1);
  }
  expect(inspectGoogleTraffic([tag], options)).toEqual([]);
  expect(collectionEntries({ ...base, body: `${base.body}\nen=user_engagement&dl=https%3A%2F%2Fexample.test%2Fanalytics%2Fpage-42%2F&dt=Public+page+42` })).toHaveLength(2);
  for (const unsafe of [
    { ...base, body: `${base.body}&ep.patient_name=anything` },
    { ...base, body: base.body.replace('page_view', 'form_start') },
    { ...base, url: base.url.replace('G-WIRE123', 'G-OTHER') },
    { ...base, headers: { referer: 'https://example.test/intake/' } },
    { ...base, body: `${base.body}&dr=${encodeURIComponent(canary)}` },
    { ...base, url: 'https://google-analytics.com.attacker.test/g/collect' },
    { ...base, url: `${base.url}&tid=G-OTHER` },
    { ...base, status: 403 },
    { ...base, failure: 'net::ERR_FAILED' },
    { ...base, fetchOutcome: { resolved: false, error: 'Failed to fetch' } },
    { ...base, headersUnavailable: true },
    { ...base, method: 'PUT' },
    { ...tag, method: 'POST' },
    { ...tag, body: 'patient=unapproved-custom-value' },
    { ...tag, url: `${tag.url}&id=G-WIRE123` },
    { ...canceledOpaque, fetchOutcome: undefined },
    { ...canceledOpaque, status: 200 },
    { ...canceledOpaque, status: 403 },
    { ...canceledOpaque, failure: 'net::ERR_FAILED' },
    { ...canceledOpaque, resourceType: 'script' },
    { ...canceledOpaque, blockedReason: 'csp' },
    { ...canceledOpaque, corsErrorStatus: { corsError: 'MissingAllowOriginHeader' } },
    { ...canceledOpaque, blocked_forbidden_id: 'G-PRODUCTION123' },
    { ...canceledOpaque, headersUnavailable: true },
    { ...canceledOpaque, headers: { referer: 'https://example.test/intake/' } },
    { ...canceledOpaque, body: `${base.body}&ep.patient_name=${canary}` },
    { ...canceledOpaque, url: `${tag.url}&ngs=1`, status: 204, method: 'GET', body: '' }
  ]) expect(() => inspectGoogleTraffic([unsafe], options)).toThrow();
  for (const fetchOutcome of [
    { type: 'opaque', status: 0, ok: false },
    { resolved: false, error: 'Failed to fetch' },
    { resolved: true, type: 'cors', status: 0, ok: false },
    { resolved: true, type: 'error', status: 0, ok: false },
    { resolved: true, type: 'opaque', status: 204, ok: false },
    { resolved: true, type: 'opaque', status: 0, ok: true }
  ]) expect(() => inspectGoogleTraffic([{ ...canceledOpaque, fetchOutcome }], options)).toThrow();
  for (const [key, values] of [
    ['ngs', ['0', 'true', '']], ['_nsi', ['0', 'true', '']],
    ['rcb', ['-1', '20', '1.5', '01', 'patient']], ['_tu', ['wAgA', 'anything', '']]
  ]) {
    for (const value of values) {
      expect(() => inspectGoogleTraffic([{ ...base, url: `${base.url}&${key}=${value}` }], options)).toThrow();
    }
  }
});

test('document qualification rejects missing, failed and redirected routes', () => {
  const document = { requested_url: 'https://example.test/intake/', final_url: 'https://example.test/intake/', status: 200 };
  expect(() => checkDocument(document)).not.toThrow();
  for (const invalid of [
    { ...document, status: null },
    { ...document, status: 404 },
    { ...document, status: 500 },
    { ...document, final_url: 'https://example.test/' },
    { ...document, final_url: 'https://another.test/intake/' }
  ]) expect(() => checkDocument(invalid)).toThrow();
});

test('forbidden stream guard detects URL and body IDs while allowing the test stream', () => {
  const prohibited = 'G-PRODUCTION123';
  expect(forbiddenGaId(undefined, 'G-TEST123')).toBe('');
  expect(forbiddenGaId(prohibited, 'G-TEST123')).toBe(prohibited);
  expect(() => forbiddenGaId('invalid', 'G-TEST123')).toThrow();
  expect(() => forbiddenGaId(prohibited, prohibited)).toThrow();
  for (const [url, body] of [
    [`https://www.googletagmanager.com/gtag/js?id=${prohibited}`, ''],
    ['https://www.google-analytics.com/g/collect?tid=%47%2dPRODUCTION123', ''],
    ['https://proxy.example.test/collect', `tid=${prohibited}`],
    ['https://proxy.example.test/collect', '{"id":"%47%2DPRODUCTION123","other":"%invalid"}']
  ]) expect(referencesForbiddenGaId(url, body, prohibited)).toBe(true);
  expect(referencesForbiddenGaId('https://www.googletagmanager.com/gtag/js?id=G-TEST123', 'tid=G-TEST123', prohibited)).toBe(false);
  expect(referencesForbiddenGaId('https://example.test/', prohibited, '')).toBe(false);
});

test('fetch observer preserves the original promise, request and response while recording outcomes', async () => {
  const observations = [];
  const calls = [];
  const response = { type: 'opaque', status: 0, ok: false };
  const success = Promise.resolve(response);
  const failure = Promise.reject(new Error('Native fetch failed'));
  const promises = [success, failure, success];
  const fakeWindow = {
    location: { href: 'https://example.test/' },
    fetch(...args) { calls.push({ receiver: this, args }); return promises.shift(); },
    __afaReportFetchOutcome(outcome) { observations.push(outcome); return Promise.resolve(); }
  };
  runInNewContext(`(${observeCollectionFetch.toString()})()`, { window: fakeWindow, URL, Request, Promise });
  const requestUrl = 'https://www.google-analytics.com/g/collect?tid=G-TEST123';
  const init = { method: 'POST', mode: 'no-cors', keepalive: true, body: 'en=page_view' };
  expect(fakeWindow.fetch(requestUrl, init)).toBe(success);
  expect(fakeWindow.fetch(requestUrl, init)).toBe(failure);
  expect(fakeWindow.fetch('https://example.test/other', init)).toBe(success);
  expect(await success).toBe(response);
  await expect(failure).rejects.toThrow('Native fetch failed');
  await fakeWindow.__afaFlushFetchOutcomes();
  expect(calls).toHaveLength(3);
  expect(calls.every(call => call.receiver === fakeWindow && call.args[1] === init)).toBe(true);
  expect(observations.map(outcome => ({ ...outcome, fetchOutcome: { ...outcome.fetchOutcome } }))).toEqual([
    { url: requestUrl, method: 'POST', fetchOutcome: { resolved: true, type: 'opaque', status: 0, ok: false } },
    { url: requestUrl, method: 'POST', fetchOutcome: { resolved: false, error: 'Error: Native fetch failed' } }
  ]);
});

test.describe('real Google tag site acceptance', () => {
  test.skip(!configured, 'SITE VERIFICATION NOT RUN: configure synthetic HTTPS staging and real GA4 ID; a skip is not acceptance.');

  test('records a receipt only after actual Google traffic and lifecycle checks pass', async ({ browser }, testInfo) => {
    test.setTimeout(240000);
    const evidence = [];
    const receipt = {
      schema: 'afa-site-acceptance-v1', status: 'incomplete', plugin_version: '',
      measurement_id: '', site_origin: '', context_hash: '', captured_at: new Date().toISOString(),
      approved_paths: [], sensitive_paths: [],
      checks: { unknown: false, denied: false, approved_payload: false, sensitive: false, withdrawal: false, history: false }
    };
    const outputDir = process.env.AFA_REAL_TAG_RECORD_DIR
      ? path.resolve(process.env.AFA_REAL_TAG_RECORD_DIR)
      : testInfo.outputPath('site-verification');
    let current;
    try {
      await fs.mkdir(outputDir, { recursive: true });
      const settings = readConfiguration();
      test.setTimeout(60000 + settings.approvedPaths.length * 30000 + settings.sensitivePaths.length * 45000);
      Object.assign(receipt, { measurement_id: settings.measurementId, site_origin: settings.site.origin, approved_paths: settings.approvedPaths, sensitive_paths: settings.sensitivePaths });
      const open = async (target, approved) => {
        current = await openTracked(browser, new URL(target, settings.site).href, evidence, settings.forbiddenMeasurementId);
        checkConfiguration(current.config, settings, approved);
        if (receipt.context_hash) expect(current.config.reviewContextHash).toBe(receipt.context_hash);
        else receipt.context_hash = current.config.reviewContextHash;
        receipt.plugin_version = current.config.pluginVersion;
        return current;
      };
      const close = async () => {
        await current.page.goto('about:blank');
        await current.page.waitForTimeout(observeMs);
        await current.flush();
        await current.context.close();
        await current.flush();
        current = undefined;
      };

      let run = await open(settings.approvedPaths[0], true);
      await noTraffic(run);
      receipt.checks.unknown = true;
      await run.page.locator('[data-afa-action="deny"]').click();
      await run.page.reload();
      await noTraffic(run);
      expect(await run.page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('denied');
      receipt.checks.denied = true;
      await close();
      expect(run.records).toEqual([]);

      for (const target of settings.approvedPaths) {
        run = await open(target, true);
        await grant(run, settings);
        await close();
        inspectGoogleTraffic(run.records, { measurementId: settings.measurementId, approvedPage: run.config.approvedPage, canary });
      }
      receipt.checks.approved_payload = true;

      for (const target of settings.sensitivePaths) {
        run = await open(target, false);
        expect(run.config.sensitiveContext).toBe(true);
        await run.page.evaluate(config => {
          localStorage.setItem(config.storageKey, JSON.stringify({ version: config.consentVersion, policyVersion: config.policyVersion || '', analytics: 'granted', updated: new Date().toISOString() }));
        }, run.config);
        const reloadedConfig = await navigateTracked(run, new URL(target, settings.site).href);
        checkConfiguration(reloadedConfig, settings, false);
        expect(reloadedConfig.reviewContextHash).toBe(receipt.context_hash);
        expect(reloadedConfig.sensitiveContext).toBe(true);
        await noTraffic(run);
        expect(await run.page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('granted');
        expect(await run.page.evaluate(() => window.AskFirstAnalytics.getEffectiveState())).toBe('denied');
        const freshReturnedConfig = await navigateTracked(run, new URL(settings.approvedPaths[0], settings.site).href);
        checkConfiguration(freshReturnedConfig, settings, true);
        expect(freshReturnedConfig.reviewContextHash).toBe(receipt.context_hash);
        await noTraffic(run);
        expect(await run.page.evaluate(() => window.AskFirstAnalytics.isSuppressed())).toBe(true);
        await close();
        expect(run.records).toEqual([]);

        run = await open(settings.approvedPaths[0], true);
        run.evidence.journey = 'granted-public-to-sensitive-to-public';
        await grant(run, settings);
        const sensitiveNavigationStart = run.records.length;
        const sensitiveConfig = await navigateTracked(run, new URL(target, settings.site).href);
        checkConfiguration(sensitiveConfig, settings, false);
        expect(sensitiveConfig.reviewContextHash).toBe(receipt.context_hash);
        expect(sensitiveConfig.sensitiveContext).toBe(true);
        const sensitiveStart = run.records.length;
        expect(run.records.slice(sensitiveNavigationStart).filter(record => !collectionEntries(record).length), 'Entering a sensitive route must not load a Google tag or destination.').toEqual([]);
        await run.page.waitForTimeout(observeMs);
        await run.flush();
        expect(await run.page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('granted');
        expect(await run.page.evaluate(() => window.AskFirstAnalytics.getEffectiveState())).toBe('denied');
        expect(run.records.slice(sensitiveStart)).toEqual([]);
        const returnedConfig = await navigateTracked(run, new URL(settings.approvedPaths[0], settings.site).href);
        checkConfiguration(returnedConfig, settings, true);
        expect(returnedConfig.reviewContextHash).toBe(receipt.context_hash);
        await run.page.waitForTimeout(observeMs);
        await run.flush();
        expect(await run.page.evaluate(() => window.AskFirstAnalytics.isSuppressed())).toBe(true);
        expect(await run.page.evaluate(() => window.AskFirstAnalytics.getEffectiveState())).toBe('denied');
        expect(run.records.slice(sensitiveStart)).toEqual([]);
        await close();
        expect(run.records.slice(sensitiveStart)).toEqual([]);
        inspectGoogleTraffic(run.records, { measurementId: settings.measurementId, approvedPage: run.config.approvedPage, canary });
      }
      receipt.checks.sensitive = true;

      run = await open(settings.approvedPaths[0], true);
      await grant(run, settings);
      const withdrawalStart = run.records.length;
      await run.page.evaluate(() => window.AskFirstAnalytics.openPreferences());
      await run.page.locator('[data-afa-component="preferences"] input[value="denied"]').check();
      await run.page.locator('[data-afa-action="save"]').click();
      await expect.poll(() => run.page.evaluate(() => window.AskFirstAnalytics?.getState()).catch(() => ''), { timeout: 10000 }).toBe('denied');
      await run.page.waitForTimeout(observeMs);
      await run.flush();
      expect(run.records.slice(withdrawalStart)).toEqual([]);
      run.evidence.cookies_after_withdrawal = (await run.context.cookies()).filter(cookie => /^_ga(?:_|$)/.test(cookie.name));
      expect(run.evidence.cookies_after_withdrawal).toEqual([]);
      await close();
      expect(run.records.slice(withdrawalStart)).toEqual([]);
      receipt.checks.withdrawal = true;

      run = await open(settings.approvedPaths[0], true);
      await grant(run, settings);
      const historyStart = run.records.length;
      await run.page.evaluate(value => history.pushState({}, '', `${location.pathname}?${value}`), canary);
      await expect.poll(() => run.page.evaluate(() => window.AskFirstAnalytics?.getEffectiveState()).catch(() => ''), { timeout: 10000 }).toBe('denied');
      await run.page.waitForTimeout(observeMs);
      await run.flush();
      expect(run.records.slice(historyStart)).toEqual([]);
      inspectGoogleTraffic(run.records, { measurementId: settings.measurementId, approvedPage: run.config.approvedPage, canary });
      await close();
      expect(run.records.slice(historyStart)).toEqual([]);
      inspectGoogleTraffic(run.records, { measurementId: settings.measurementId, approvedPage: run.config.approvedPage, canary });
      receipt.checks.history = true;
      expect(Object.values(receipt.checks).every(Boolean)).toBe(true);
      receipt.status = 'passed';
    } catch (error) {
      receipt.status = 'failed';
      receipt.failure = String(error.message);
      throw error;
    } finally {
      if (current) {
        await current.flush();
        await current.context.close();
        await current.flush();
      }
      const forbiddenAttempts = evidence.flatMap(run => run.records).filter(record => record.blocked_forbidden_id);
      if (forbiddenAttempts.length) {
        receipt.status = 'failed';
        receipt.failure = `Blocked ${forbiddenAttempts.length} request(s) referencing the prohibited production stream.`;
      }
      receipt.captured_at = new Date().toISOString();
      await fs.mkdir(outputDir, { recursive: true });
      await fs.writeFile(path.join(outputDir, 'acceptance-receipt.json'), `${JSON.stringify(receipt, null, 2)}\n`);
      await fs.writeFile(path.join(outputDir, 'synthetic-network-evidence.json'), `${JSON.stringify(evidence, null, 2)}\n`);
      await testInfo.attach('site acceptance receipt', { path: path.join(outputDir, 'acceptance-receipt.json'), contentType: 'application/json' });
      if (forbiddenAttempts.length) throw new Error(receipt.failure);
    }
  });
});
