import fs from 'node:fs/promises';
import { test, expect } from 'playwright/test';
import { isGoogleTrackingRequest } from './fixtures/real-tag-wire.mjs';

const siteUrl = process.env.AFA_SITE_UI_URL;
// Pages of the tested site that must stay off, as a JSON array of paths.
const sensitivePaths = JSON.parse(process.env.AFA_SENSITIVE_PATHS || '["/contact/"]');

test.describe('Protected installed-site consent checks', () => {
  test.skip(!siteUrl, 'Set AFA_SITE_UI_URL to the local test origin.');

  async function open(page, target = '/') {
    const origin = new URL(siteUrl).origin;
    const attempts = [];
    await page.route('**/*', async route => {
      const url = new URL(route.request().url());
      if (url.origin === origin) return route.continue();
      attempts.push({ host: url.hostname, path: url.pathname,
        googleTrackingCandidate: isGoogleTrackingRequest(url.href),
        googleFormEmbed: url.hostname === 'docs.google.com' && /^\/forms\/d\/e\/[A-Za-z0-9_-]+\/viewform$/.test(url.pathname) });
      return route.abort();
    });
    await navigate(page, target);
    return attempts;
  }

  async function navigate(page, target) {
    const url = new URL(target, siteUrl).href;
    const response = await page.goto(url, { waitUntil: 'load' });
    expect(response?.ok(), 'The workflow must exist and respond successfully.').toBe(true);
    expect(page.url()).toBe(url);
    const config = await page.locator('#ask-first-analytics-config').evaluate(element => JSON.parse(element.textContent));
    expect(config.pluginVersion).toBe('1.5.0');
    expect(config.healthcareMode).toBe(true);
    expect(config.analyticsAllowed, 'These protected checks require collection to remain gated.').toBe(false);
    return config;
  }

  async function observe(page, attempts) {
    await page.waitForTimeout(3000);
    // The known form is a separately reviewed provider, and remains blocked here.
    expect(attempts.filter(attempt => attempt.googleTrackingCandidate && !attempt.googleFormEmbed)).toEqual([]);
    await expect(page.locator('script[data-ask-first-analytics]')).toHaveCount(0);
  }

  async function record(testInfo, attempts, details) {
    const result = { status: 'passed', scope: 'protected browser controls only; external requests blocked',
      origin: new URL(siteUrl).origin, checkedAt: new Date().toISOString(), externalAttempts: attempts,
      providerRequestsRequiringSeparateReview: attempts.filter(attempt => attempt.googleFormEmbed), ...details };
    await fs.mkdir('artifacts/ga-acceptance/controls', { recursive: true });
    const file = `artifacts/ga-acceptance/controls/${testInfo.title.replace(/[^a-z0-9]+/gi, '-').toLowerCase()}.json`;
    await fs.writeFile(file, JSON.stringify(result, null, 2));
    await testInfo.attach('protected control evidence', { path: file, contentType: 'application/json' });
  }

  test('unknown and rejected choices make no Google request attempts', async ({ page }, testInfo) => {
    const attempts = await open(page);
    expect(await page.evaluate(() => AskFirstAnalytics.getState())).toBe('unknown');
    await observe(page, attempts);
    await page.locator('[data-afa-action="deny"]').click();
    await navigate(page, '/');
    expect(await page.evaluate(() => AskFirstAnalytics.getState())).toBe('denied');
    await observe(page, attempts);
    await record(testInfo, attempts, { checks: ['unknown', 'rejection persistence'] });
  });

  test('gated grant can be withdrawn and clears synthetic GA cookies', async ({ page, context }, testInfo) => {
    const attempts = await open(page);
    await page.locator('[data-afa-action="grant"]').click();
    expect(await page.evaluate(() => AskFirstAnalytics.getState())).toBe('granted');
    expect(await page.evaluate(() => AskFirstAnalytics.getEffectiveState())).toBe('denied');
    await observe(page, attempts);
    await context.addCookies([{ name: '_ga', value: 'GA1.1.123.456', domain: new URL(siteUrl).hostname, path: '/' }]);
    await page.evaluate(() => AskFirstAnalytics.openPreferences());
    await page.getByRole('radio', { name: 'Off', exact: true }).check();
    await page.locator('[data-afa-action="save"]').click();
    expect(await page.evaluate(() => AskFirstAnalytics.getState())).toBe('denied');
    expect((await context.cookies()).filter(cookie => /^_ga(?:_|$)/.test(cookie.name))).toEqual([]);
    await navigate(page, '/');
    expect(await page.evaluate(() => AskFirstAnalytics.getState())).toBe('denied');
    await observe(page, attempts);
    await record(testInfo, attempts, { checks: ['saved grant with effective denial', 'preference withdrawal', 'synthetic cookie cleanup'],
      loadedRealGoogleTag: false });
  });

  for (const target of sensitivePaths) {
    test(`sensitive ${target} suppresses a saved grant and holds on return`, async ({ page }, testInfo) => {
      const attempts = await open(page);
      await page.locator('[data-afa-action="grant"]').click();
      const config = await navigate(page, target);
      expect(config.sensitiveContext).toBe(true);
      expect(await page.evaluate(() => AskFirstAnalytics.getState())).toBe('granted');
      expect(await page.evaluate(() => AskFirstAnalytics.getEffectiveState())).toBe('denied');
      expect(await page.evaluate(() => AskFirstAnalytics.isSuppressed())).toBe(true);
      await observe(page, attempts);
      await navigate(page, '/');
      expect(await page.evaluate(() => AskFirstAnalytics.isSuppressed())).toBe(true);
      expect(await page.evaluate(() => AskFirstAnalytics.getEffectiveState())).toBe('denied');
      await observe(page, attempts);
      await record(testInfo, attempts, { sensitivePath: target, checks: ['saved-grant sensitive denial', 'return-page hold'],
        loadedRealGoogleTag: false });
    });
  }
});
