import fs from 'node:fs/promises';
import { test, expect } from 'playwright/test';
import AxeBuilder from '@axe-core/playwright';

// This opt-in UI check blocks external services; it is not Google tag acceptance.
const siteUrl = process.env.AFA_SITE_UI_URL;
const viewports = [[320, 640], [390, 844], [768, 1024], [1440, 900], [667, 320]];

test.describe('Installed WordPress consent rendering', () => {
  test.skip(!siteUrl, 'Set AFA_SITE_UI_URL to the synthetic WordPress test site.');
  test.use({ ignoreHTTPSErrors: true });

  for (const [width, height] of viewports) {
    test(`${width}x${height}: readable prompt and usable preferences`, async ({ page }) => {
      const origin = new URL(siteUrl).origin;
      const blocked = [];
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.setViewportSize({ width, height });
      await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.origin === origin) return route.continue();
        blocked.push(url.hostname);
        return route.abort();
      });
      await page.goto(siteUrl, { waitUntil: 'networkidle' });
      const prompt = page.locator('[data-afa-component="prompt"]');
      await expect(prompt).toBeVisible();
      const config = await page.locator('#ask-first-analytics-config').evaluate(element => JSON.parse(element.textContent));
      expect(config.pluginVersion, 'Install the current iteration before qualifying its rendering').toBe('1.3.0');
      await expectFitsViewport(page, prompt);
      const decisions = prompt.locator('button');
      for (const button of await decisions.all()) await expectUsable(button);
      await expectUsable(prompt.locator('a'));
      const decisionBoxes = await decisions.evaluateAll(elements => elements.map(element => element.getBoundingClientRect().height));
      expect(Math.abs(decisionBoxes[0] - decisionBoxes[1])).toBeLessThanOrEqual(1);
      await expectAccessible(page);
      await fs.mkdir('artifacts/consent-ui', { recursive: true });
      await page.screenshot({ path: `artifacts/consent-ui/installed-prompt-${width}x${height}.png` });

      await prompt.locator('[data-afa-action="deny"]').click();
      await expect(prompt).toBeHidden();
      const launcher = page.locator('[data-afa-action="open-preferences"]:visible').first();
      await launcher.scrollIntoViewIfNeeded();
      await expectUsable(launcher);
      await launcher.click();
      const dialog = page.locator('[data-afa-component="preferences"]');
      await expect(dialog).toBeVisible();
      expect(await dialog.evaluate(element => element.matches(':modal'))).toBe(true);
      await expectFitsViewport(page, dialog);
      const off = dialog.getByRole('radio', { name: 'Off', exact: true });
      await expect(off).toBeChecked();
      await expect(off).toBeFocused();
      await page.keyboard.press('Shift+Tab');
      await expect(dialog.getByRole('link')).toBeFocused();
      await page.keyboard.press('Tab');
      await expect(off).toBeFocused();
      await page.locator('main').evaluate(element => {
        const control = element.querySelector('a, button, input');
        if (control) control.focus();
      });
      expect(await dialog.evaluate(element => element.contains(document.activeElement))).toBe(true);
      for (const control of await dialog.locator('button, .ask-first-analytics-choice__option, a').all()) await expectUsable(control);
      await expectAccessible(page);
      await page.screenshot({ path: `artifacts/consent-ui/installed-preferences-${width}x${height}.png` });
      await page.keyboard.press('Escape');
      await expect(dialog).toBeHidden();
      await expect(launcher).toBeFocused();
      await launcher.click();
      await dialog.locator('[data-afa-action="save"]').click();
      await expect(dialog).toBeHidden();
      await expect(launcher).toBeFocused();
      await page.reload({ waitUntil: 'networkidle' });
      await expect(prompt).toBeHidden();
      expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('denied');
      expect(blocked.filter(host => /google|doubleclick/.test(host))).toEqual([]);
      expect(errors).toEqual([]);
      await fs.writeFile(`artifacts/consent-ui/installed-${width}x${height}.json`, JSON.stringify({
        origin, viewport: { width, height }, pluginVersion: config.pluginVersion,
        healthcareMode: config.healthcareMode, analyticsAllowed: config.analyticsAllowed,
        promptVariant: config.promptVariant, blockedExternalHosts: [...new Set(blocked)],
        checkedAt: new Date().toISOString(), status: 'passed'
      }, null, 2));
    });
  }

  test('Allow saves a preference while healthcare review keeps collection off', async ({ page }) => {
    const origin = new URL(siteUrl).origin;
    const google = [];
    await page.setViewportSize({ width: 390, height: 844 });
    await page.route('**/*', async route => {
      const url = new URL(route.request().url());
      if (url.origin === origin) return route.continue();
      if (/google|doubleclick/.test(url.hostname)) google.push(url.hostname);
      return route.abort();
    });
    await page.goto(siteUrl, { waitUntil: 'networkidle' });
    const config = await page.locator('#ask-first-analytics-config').evaluate(element => JSON.parse(element.textContent));
    test.skip(!config.healthcareMode || config.analyticsAllowed, 'This case requires a restricted page awaiting review.');
    await page.locator('[data-afa-action="grant"]').click();
    await expect(page.locator('[data-afa-component="prompt"]')).toBeHidden();
    expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('granted');
    expect(await page.evaluate(() => window.AskFirstAnalytics.getEffectiveState())).toBe('denied');
    await page.reload({ waitUntil: 'networkidle' });
    await expect(page.locator('[data-afa-component="prompt"]')).toBeHidden();
    const launcher = page.locator('[data-afa-action="open-preferences"]:visible').first();
    await launcher.click();
    const dialog = page.locator('[data-afa-component="preferences"]');
    await expect(dialog.getByRole('radio', { name: 'On', exact: true })).toBeChecked();
    await dialog.getByRole('radio', { name: 'Off', exact: true }).check();
    await dialog.locator('[data-afa-action="save"]').click();
    await expect(dialog).toBeHidden();
    expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('denied');
    expect(google).toEqual([]);
  });
});

async function expectFitsViewport(page, panel) {
  const metrics = await panel.evaluate(element => {
    const rect = element.getBoundingClientRect();
    return { left: rect.left, top: rect.top, right: rect.right, bottom: rect.bottom,
      width: innerWidth, height: innerHeight, overflow: element.scrollWidth - element.clientWidth,
      documentOverflow: document.documentElement.scrollWidth - innerWidth };
  });
  expect(metrics.left).toBeGreaterThanOrEqual(-1);
  expect(metrics.top).toBeGreaterThanOrEqual(-1);
  expect(metrics.right).toBeLessThanOrEqual(metrics.width + 1);
  expect(metrics.bottom).toBeLessThanOrEqual(metrics.height + 1);
  expect(metrics.overflow).toBeLessThanOrEqual(1);
  expect(metrics.documentOverflow).toBeLessThanOrEqual(1);
}

async function expectUsable(control) {
  await control.scrollIntoViewIfNeeded();
  const metrics = await control.evaluate(element => {
    const rect = element.getBoundingClientRect();
    const hit = document.elementFromPoint(rect.left + rect.width / 2, rect.top + rect.height / 2);
    return { width: rect.width, height: rect.height, overflow: element.scrollWidth - element.clientWidth,
      reachable: hit === element || element.contains(hit) };
  });
  expect(metrics.width).toBeGreaterThanOrEqual(44);
  expect(metrics.height).toBeGreaterThanOrEqual(44);
  expect(metrics.overflow).toBeLessThanOrEqual(1);
  expect(metrics.reachable).toBe(true);
}

async function expectAccessible(page) {
  const result = await new AxeBuilder({ page }).include('#ask-first-analytics').analyze();
  expect(result.violations.filter(violation => ['serious', 'critical'].includes(violation.impact))).toEqual([]);
}
