import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect } from 'playwright/test';
import AxeBuilder from '@axe-core/playwright';

const currentDir = path.dirname(fileURLToPath(import.meta.url));
const pluginDir = path.resolve(currentDir, '..');
const consentJs = await fs.readFile(path.join(pluginDir, 'assets/consent.js'), 'utf8');
const consentCss = await fs.readFile(path.join(pluginDir, 'assets/consent.css'), 'utf8');
const mockGtag = await fs.readFile(path.join(currentDir, 'fixtures/mock-gtag.js'), 'utf8');

test.describe.configure({ mode: 'parallel' });

function record(analytics, version = 1, updated = new Date().toISOString()) {
  return JSON.stringify({
    version,
    analytics,
    updated
  });
}

function harness({
  allowed = true,
  available = true,
  version = 1,
  promptVariant = 'banner',
  omitPromptVariant = false,
  themeCss = '',
  healthcareMode = false,
  omitHealthcareFields = false,
  approvedPage = { page_title: 'Public page 7', page_location: 'https://site.test/analytics/page-7/', page_referrer: '' },
  sensitiveContext = false,
  wpConsentApiActive = false,
  siteBasePath = '/',
  policyVersion = '',
  validUntil = Math.floor(Date.now() / 1000) + 86400,
  providerHosts = ['calendly.com', 'docs.google.com/forms'],
  bodyHtml = '',
  direction = 'ltr',
  fallbackPosition = '',
  motion = '',
  media = '',
  beforeHtml = '',
  promptDescription = 'Optional analytics helps improve this site.',
  denyLabel = 'Continue without analytics',
  grantLabel = 'Allow analytics',
  unavailableNotice = 'Analytics unavailable'
} = {}) {
  const html = value => String(value).replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[character]);
  const launcher = '<button class="ask-first-analytics-launcher" type="button" data-afa-component="launcher" data-afa-part="launcher" data-afa-action="open-preferences" aria-controls="ask-first-analytics-preferences" aria-haspopup="dialog">Privacy choices</button>';
  const config = JSON.stringify({
    storageKey: 'ask_first_analytics_consent',
    consentVersion: version,
    measurementId: 'G-TEST123',
    analyticsAllowed: allowed,
    serviceAvailable: available,
    healthcareMode: omitHealthcareFields ? undefined : healthcareMode,
    approvedPage: omitHealthcareFields ? undefined : approvedPage,
    sensitiveContext,
    wpConsentApiActive,
    siteBasePath,
    policyVersion,
    validUntil,
    providerHosts,
    pageTitle: healthcareMode ? '' : 'Server title',
    promptVariant: omitPromptVariant ? undefined : promptVariant,
    privacyPolicyUrl: 'https://site.test/privacy/',
    storageErrorNotice: 'Storage error',
    savedNotice: 'Choice saved',
    withdrawnNotice: 'Analytics off',
    sensitiveNotice: 'Saved; sensitive page',
    heldNotice: 'Saved; off for this visit',
    dismissedNotice: 'Analytics stays off',
    unavailableNotice
  }).replaceAll('<', '\\u003c');

  const element = promptVariant === 'modal' ? 'dialog' : 'section';
  const classes = [`ask-first-analytics-root--prompt-${promptVariant}`, motion && `ask-first-analytics-root--motion-${motion}`, media && 'ask-first-analytics-root--media'].filter(Boolean).join(' ');

  return `<!doctype html>
<html lang="en" dir="${html(direction)}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Test page</title>
  <style>${themeCss}\n${consentCss}</style>
</head>
<body>
  ${beforeHtml}
  <main style="min-height:120vh;padding:2rem">
    <h1>Consent test</h1>
    <form><label>Email <input type="email" name="email"></label><button type="submit">Primary page action</button></form>
    ${bodyHtml}
  </main>
  ${fallbackPosition ? '' : launcher}
  <div id="ask-first-analytics" class="ask-first-analytics-root ${classes}" data-analytics-allowed="${allowed}" data-prompt-variant="${promptVariant}">
    <script id="ask-first-analytics-config" type="application/json">${config}</script>
    <${element} class="ask-first-analytics-panel ask-first-analytics-prompt" data-afa-component="prompt" aria-labelledby="afa-title" hidden>
      <div class="ask-first-analytics-panel__content">
        ${media}
        <h2 id="afa-title" class="ask-first-analytics-panel__title" data-afa-part="title">Your privacy choices</h2>
        <p class="ask-first-analytics-panel__description" data-afa-part="description">${html(promptDescription)}</p>
        <a class="ask-first-analytics-policy-link" data-afa-part="policy" href="/privacy/">Learn about website privacy</a>
        <div class="ask-first-analytics-panel__actions" data-afa-part="actions">
          <button class="ask-first-analytics-button ask-first-analytics-button--decision" type="button" data-afa-action="deny">${html(denyLabel)}</button>
          <button class="ask-first-analytics-button ask-first-analytics-button--decision" type="button" data-afa-action="grant">${html(grantLabel)}</button>
        </div>
      </div>
    </${element}>
    <dialog class="ask-first-analytics-panel ask-first-analytics-preferences" id="ask-first-analytics-preferences" data-afa-component="preferences" aria-modal="true" aria-labelledby="afa-preferences-title" hidden>
      <form class="ask-first-analytics-panel__content" data-afa-preferences>
        <h2 id="afa-preferences-title" class="ask-first-analytics-panel__title" data-afa-part="title">Privacy choices</h2>
        <fieldset class="ask-first-analytics-choice" data-afa-part="choice">
          <legend>Optional analytics</legend>
          <label class="ask-first-analytics-choice__option"><input type="radio" name="analytics" value="granted"><span>On</span></label>
          <label class="ask-first-analytics-choice__option"><input type="radio" name="analytics" value="denied"><span>Off</span></label>
        </fieldset>
        <p class="ask-first-analytics-unavailable" data-afa-unavailable hidden>${html(unavailableNotice)}</p>
        <div class="ask-first-analytics-panel__actions">
          <button class="ask-first-analytics-button" type="submit" data-afa-action="save">Save choice</button>
          <button class="ask-first-analytics-button ask-first-analytics-button--secondary" type="button" data-afa-action="cancel">Cancel</button>
        </div>
        <a class="ask-first-analytics-policy-link" data-afa-part="policy" href="/privacy/">Website Privacy Policy</a>
      </form>
      <p class="ask-first-analytics-status" data-afa-preferences-status aria-live="polite" aria-atomic="true"></p>
    </dialog>
    <p class="ask-first-analytics-status" data-afa-part="status" aria-live="polite" aria-atomic="true"></p>
  </div>
  ${fallbackPosition ? `<div class="ask-first-analytics-fallback ask-first-analytics-fallback--${html(fallbackPosition)}">${launcher}</div>` : ''}
  <script>${consentJs}</script>
</body>
</html>`;
}

async function openHarness(page, options = {}, url = options.healthcareMode ? 'https://site.test/allowed/#fragment' : 'https://site.test/allowed/?private=secret#fragment') {
  const requests = [];

  page.on('request', request => {
    const host = new URL(request.url()).hostname;
    if (
      host.includes('googletagmanager.com') ||
      host.includes('google-analytics.com') ||
      host.includes('doubleclick.net')
    ) {
      requests.push(request.url());
    }
  });

  await page.route(/^https:\/\/(?:[a-z0-9-]+\.)?site\.test\//, route => {
    route.fulfill({
      status: 200,
      contentType: 'text/html',
      body: harness(options)
    });
  });
  await page.route('https://www.googletagmanager.com/**', route => {
    route.fulfill({
      status: 200,
      contentType: 'application/javascript',
      body: mockGtag
    });
  });
  await page.route('https://www.google-analytics.com/**', route => {
    route.fulfill({ status: 204, body: '' });
  });
  await page.route('https://*.doubleclick.net/**', route => {
    route.fulfill({ status: 204, body: '' });
  });

  await page.goto(url);
  return requests;
}

async function expectContainedPanel(page, panel) {
  const viewport = page.viewportSize();
  await expect(panel).toBeVisible();
  const box = await panel.boundingBox();
  expect(box.x).toBeGreaterThanOrEqual(-1);
  expect(box.y).toBeGreaterThanOrEqual(-1);
  expect(box.x + box.width).toBeLessThanOrEqual(viewport.width + 1);
  expect(box.y + box.height).toBeLessThanOrEqual(viewport.height + 1);
  expect(await panel.evaluate(element => element.scrollWidth - element.clientWidth)).toBeLessThanOrEqual(1);
  expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);
}

async function expectReachableControl(control) {
  await expect(control).toBeVisible();
  const box = await control.boundingBox();
  expect(box.width).toBeGreaterThanOrEqual(44);
  expect(box.height).toBeGreaterThanOrEqual(44);
  await control.scrollIntoViewIfNeeded();
  expect(await control.evaluate(element => {
    const rect = element.getBoundingClientRect();
    return element.contains(document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2));
  })).toBe(true);
}

test.describe('Rendered consent controls', () => {
  const viewports = [
    { width: 320, height: 640 },
    { width: 390, height: 844 },
    { width: 768, height: 1024 },
    { width: 1280, height: 800 },
    { width: 844, height: 320 }
  ];
  const longLabels = {
    promptDescription: 'Optional analytics helps improve this website. Your choice applies to this browser and you can change it at any time. Information: https://example.test/website-privacy-and-optional-analytics-information',
    denyLabel: 'Continue using this website without optional analytics',
    grantLabel: 'Allow optional website analytics for this browser'
  };

  test('a filtered config without a prompt variant retains banner reservation', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await openHarness(page, { omitPromptVariant: true, fallbackPosition: 'bottom-right' });
    await expect(page.locator('[data-afa-component="prompt"]')).toBeVisible();
    await expect(page.locator('html')).toHaveClass(/ask-first-analytics-prompt-visible/);
    await expect(page.locator('.ask-first-analytics-fallback')).toBeHidden();
    await page.locator('[data-afa-action="deny"]').click();
    await expect(page.getByRole('button', { name: 'Privacy choices' })).toBeFocused();
    expect(errors).toEqual([]);
  });

  test('a preference storage failure announces inside the open modal and keeps analytics off', async ({ context, page }) => {
    await context.addInitScript(() => {
      const setItem = Storage.prototype.setItem;
      Storage.prototype.setItem = function (...args) {
        if (this === localStorage) throw new DOMException('Blocked', 'SecurityError');
        return setItem.apply(this, args);
      };
    });
    const requests = await openHarness(page);
    await page.getByRole('button', { name: 'Privacy choices' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('radio', { name: 'On', exact: true }).check();
    await dialog.getByRole('button', { name: 'Save choice' }).click();
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('[data-afa-preferences-status]')).toHaveText('Storage error');
    expect(await page.evaluate(() => window.AskFirstAnalytics.getEffectiveState())).toBe('denied');
    expect(requests).toEqual([]);
  });

  test('a failed preference save stops a previously loaded tag and cannot revive its stale grant', async ({ context, page }) => {
    const requests = await openHarness(page, { healthcareMode: true });
    await page.getByRole('button', { name: 'Allow analytics' }).click();
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    await context.addCookies([{ name: '_ga', value: 'GA1.1.123.456', domain: 'site.test', path: '/' }]);
    await page.getByRole('button', { name: 'Privacy choices' }).click();
    await expect(page.getByRole('radio', { name: 'On', exact: true })).toBeChecked();
    await page.evaluate(() => {
      const setItem = Storage.prototype.setItem;
      Storage.prototype.setItem = function (...args) {
        if (this === localStorage) throw new DOMException('Blocked', 'SecurityError');
        return setItem.apply(this, args);
      };
    });
    await page.getByRole('button', { name: 'Save choice' }).click();
    await waitForDenied(page);
    expect(await page.evaluate(() => window['ga-disable-G-TEST123'])).toBe(true);
    await expect(page.locator('script[data-ask-first-analytics]')).toHaveCount(0);
    expect((await context.cookies()).some(cookie => cookie.name === '_ga')).toBe(false);
    expect(await page.evaluate(() => localStorage.getItem('ask_first_analytics_consent'))).toBeNull();
    await page.reload();
    await waitForDenied(page);
    expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('denied');
    await expect(page.locator('script[data-ask-first-analytics]')).toHaveCount(0);
    expect(requests.filter(url => url.includes('/g/collect'))).toHaveLength(1);
  });

  test('a failed save with all storage changes blocked stops the tag without an unsafe reload', async ({ page }) => {
    const requests = await openHarness(page, { healthcareMode: true });
    await page.getByRole('button', { name: 'Allow analytics' }).click();
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    await page.getByRole('button', { name: 'Privacy choices' }).click();
    let navigations = 0;
    page.on('framenavigated', frame => {
      if (frame === page.mainFrame()) navigations += 1;
    });
    await page.evaluate(() => {
      Storage.prototype.setItem = function () { throw new DOMException('Blocked', 'SecurityError'); };
      Storage.prototype.removeItem = function () { throw new DOMException('Blocked', 'SecurityError'); };
    });
    await page.getByRole('button', { name: 'Save choice' }).click();
    await waitForDenied(page);
    expect(await page.evaluate(() => window['ga-disable-G-TEST123'])).toBe(true);
    await expect(page.locator('script[data-ask-first-analytics]')).toHaveCount(0);
    await expect(page.getByRole('dialog').locator('[data-afa-preferences-status]')).toHaveText('Storage error');
    await page.waitForTimeout(100);
    expect(navigations).toBe(0);
    expect(await storedChoice(page)).toBe('granted');
    expect(requests.filter(url => url.includes('/g/collect'))).toHaveLength(1);
  });

  for (const variant of ['banner', 'bar-top', 'card-left', 'card-center', 'card-right', 'modal']) {
    for (const viewport of viewports) {
      test(`${variant} ${viewport.width}x${viewport.height} keeps long-copy decisions reachable`, async ({ page }) => {
        await page.setViewportSize(viewport);
        const requests = await openHarness(page, { ...longLabels, promptVariant: variant, fallbackPosition: 'bottom-right' });
        const prompt = page.locator('[data-afa-component="prompt"]');
        const deny = prompt.locator('[data-afa-action="deny"]');
        const grant = prompt.locator('[data-afa-action="grant"]');
        await expectContainedPanel(page, prompt);
        await expect(page.locator('.ask-first-analytics-fallback')).toBeHidden();
        await expectReachableControl(deny);
        await expectReachableControl(grant);
        const [denyBox, grantBox] = await Promise.all([deny.boundingBox(), grant.boundingBox()]);
        expect(Math.abs(denyBox.width - grantBox.width)).toBeLessThan(2);
        expect(Math.abs(denyBox.height - grantBox.height)).toBeLessThan(2);
        await deny.click();
        await expect(prompt).toBeHidden();
        const launcher = page.getByRole('button', { name: 'Privacy choices' });
        if (variant !== 'modal') {
          await expect(launcher).toBeFocused();
        }
        await expectReachableControl(launcher);
        await launcher.click();
        const preferences = page.getByRole('dialog');
        await expectContainedPanel(page, preferences);
        await expect(page.locator('.ask-first-analytics-fallback')).toBeHidden();
        await expectReachableControl(preferences.locator('.ask-first-analytics-choice__option').first());
        await expectReachableControl(preferences.locator('.ask-first-analytics-choice__option').last());
        await expectReachableControl(preferences.getByRole('button', { name: 'Save choice' }));
        await expectReachableControl(preferences.getByRole('button', { name: 'Cancel' }));
        await preferences.getByRole('button', { name: 'Cancel' }).click();
        await expect(launcher).toBeFocused();
        expect(requests).toEqual([]);
      });
    }
  }

  for (const variant of ['banner', 'bar-top', 'card-left', 'card-center', 'card-right', 'modal']) {
    test(`${variant} RTL remains inside the phone viewport`, async ({ page }) => {
      await page.setViewportSize({ width: 320, height: 640 });
      await openHarness(page, { promptVariant: variant, direction: 'rtl', fallbackPosition: 'bottom-left' });
      const prompt = page.locator('[data-afa-component="prompt"]');
      await expectContainedPanel(page, prompt);
      await expectReachableControl(prompt.locator('[data-afa-action="deny"]'));
      await expectReachableControl(prompt.locator('[data-afa-action="grant"]'));
      await prompt.locator('[data-afa-action="deny"]').click();
      await page.getByRole('button', { name: 'Privacy choices' }).click();
      await expectContainedPanel(page, page.getByRole('dialog'));
    });
  }

  for (const width of [320, 1280]) {
    test(`${width}px dismissing the prompt puts an inline footer launcher in view`, async ({ page }) => {
      await page.setViewportSize({ width, height: 640 });
      await openHarness(page);
      const launcher = page.getByRole('button', { name: 'Privacy choices' });
      const initialBox = await launcher.boundingBox();
      expect(initialBox.y).toBeGreaterThanOrEqual(page.viewportSize().height);
      await page.locator('[data-afa-action="deny"]').focus();
      await page.keyboard.press('Enter');
      await expect(launcher).toBeFocused();
      const box = await launcher.boundingBox();
      expect(box.y).toBeGreaterThanOrEqual(0);
      expect(box.y + box.height).toBeLessThanOrEqual(page.viewportSize().height + 1);
    });

    test(`${width}px enlarged prompt text keeps both choices reachable`, async ({ page }) => {
      await page.setViewportSize({ width, height: 640 });
      await openHarness(page, { ...longLabels, themeCss: 'html { font-size: 200%; }', fallbackPosition: 'bottom-right' });
      const prompt = page.locator('[data-afa-component="prompt"]');
      await expectContainedPanel(page, prompt);
      await expectReachableControl(prompt.locator('[data-afa-action="deny"]'));
      await expectReachableControl(prompt.locator('[data-afa-action="grant"]'));
    });

    test(`${width}px preferences contain keyboard and pointer focus, then restore the opener`, async ({ page }) => {
      await page.setViewportSize({ width, height: 640 });
      await openHarness(page);
      const launcher = page.getByRole('button', { name: 'Privacy choices' });
      await launcher.click();
      const dialog = page.getByRole('dialog');
      const off = dialog.getByRole('radio', { name: 'Off', exact: true });
      await expect(off).toBeFocused();
      await page.keyboard.press('Shift+Tab');
      await expect(dialog.getByRole('link', { name: 'Website Privacy Policy' })).toBeFocused();
      await page.keyboard.press('Tab');
      await expect(off).toBeFocused();
      await off.press('ArrowLeft');
      await expect(dialog.getByRole('radio', { name: 'On', exact: true })).toBeChecked();
      await page.keyboard.press('Shift+Tab');
      await expect(dialog.getByRole('link', { name: 'Website Privacy Policy' })).toBeFocused();
      for (let count = 0; count < 8; count += 1) {
        await page.keyboard.press('Tab');
        expect(await dialog.evaluate(element => element.contains(document.activeElement))).toBe(true);
      }
      await page.getByRole('button', { name: 'Primary page action' }).evaluate(element => element.focus());
      expect(await dialog.evaluate(element => element.contains(document.activeElement))).toBe(true);
      await page.evaluate(() => window.AskFirstAnalytics.openPreferences());
      await page.keyboard.press('Escape');
      await expect(dialog).toBeHidden();
      await expect(launcher).toBeFocused();
      await launcher.click();
      await dialog.getByRole('radio', { name: 'Off', exact: true }).check();
      await dialog.getByRole('button', { name: 'Save choice' }).click();
      await expect(dialog).toBeHidden();
      await expect(launcher).toBeFocused();
      expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('denied');
    });

    test(`${width}px unavailable preferences and enlarged text remain usable`, async ({ page }) => {
      await page.setViewportSize({ width, height: 320 });
      await openHarness(page, {
        available: false,
        themeCss: 'html { font-size: 200%; }',
        unavailableNotice: 'Optional analytics is currently unavailable on this website. Your existing choice is saved and analytics will remain off.'
      });
      const launcher = page.getByRole('button', { name: 'Privacy choices' });
      await launcher.click();
      const dialog = page.getByRole('dialog');
      const cancel = dialog.getByRole('button', { name: 'Cancel' });
      await expectContainedPanel(page, dialog);
      await expect(dialog.getByRole('radio', { name: 'On', exact: true })).toBeDisabled();
      await expect(dialog.getByRole('button', { name: 'Save choice' })).toBeDisabled();
      await expect(cancel).toBeFocused();
      await expect(dialog.locator('[data-afa-preferences-status]')).toContainText('currently unavailable');
      await page.keyboard.press('Shift+Tab');
      await expect(dialog.getByRole('link', { name: 'Website Privacy Policy' })).toBeFocused();
      await expectReachableControl(cancel);
      const results = await new AxeBuilder({ page }).include('#ask-first-analytics').analyze();
      expect(results.violations.filter(violation => ['serious', 'critical'].includes(violation.impact))).toEqual([]);
      await cancel.click();
      await expect(launcher).toBeFocused();
    });
  }
});

test.describe('Centered pop-up', () => {
  const prompt = page => page.locator('[data-afa-component="prompt"]');

  test('blocks the page, focuses neither choice and passes serious Axe checks', async ({ page }) => {
    const requests = await openHarness(page, { promptVariant: 'modal', fallbackPosition: 'bottom-right' });
    await expect(page.getByRole('dialog', { name: 'Your privacy choices' })).toBeVisible();
    await expect(prompt(page).locator('[data-afa-part="title"]')).toBeFocused();
    await page.keyboard.press('Enter');
    await page.keyboard.press('Space');
    expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('unknown');
    for (let count = 0; count < 6; count += 1) {
      await page.keyboard.press('Tab');
      expect(await page.evaluate(() => document.activeElement === document.body || document.activeElement.closest('[data-afa-component="prompt"]') !== null)).toBe(true);
    }
    const box = await prompt(page).boundingBox();
    const view = page.viewportSize();
    expect(Math.abs(box.x + box.width / 2 - view.width / 2)).toBeLessThan(2);
    expect(Math.abs(box.y + box.height / 2 - view.height / 2)).toBeLessThan(2);
    const results = await new AxeBuilder({ page }).include('#ask-first-analytics').analyze();
    expect(results.violations.filter(item => ['serious', 'critical'].includes(item.impact))).toEqual([]);
    expect(requests).toEqual([]);
  });

  test('a keyboard visitor can say No, and is not asked again', async ({ page }) => {
    const requests = await openHarness(page, { promptVariant: 'modal' });
    const deny = prompt(page).locator('[data-afa-action="deny"]');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Tab');
    await expect(deny).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(prompt(page)).toBeHidden();
    expect(await page.evaluate(() => window.scrollY)).toBe(0);
    await page.reload();
    await expect(prompt(page)).toBeHidden();
    expect(await storedChoice(page)).toBe('denied');
    expect(requests).toEqual([]);
  });

  test('Escape leaves analytics off and stores no answer', async ({ page }) => {
    const requests = await openHarness(page, { promptVariant: 'modal', fallbackPosition: 'bottom-right' });
    await page.keyboard.press('Escape');
    await expect(prompt(page)).toBeHidden();
    await expect(page.locator('[data-afa-part="status"]')).toHaveText('Analytics stays off');
    expect(await page.evaluate(() => localStorage.getItem('ask_first_analytics_consent'))).toBeNull();
    await page.reload();
    await expect(prompt(page)).toBeHidden();
    expect(await page.evaluate(() => window.AskFirstAnalytics.getEffectiveState())).toBe('denied');
    expect(requests).toEqual([]);
    await page.getByRole('button', { name: 'Privacy choices' }).click();
    await page.getByRole('radio', { name: 'On', exact: true }).check();
    await page.getByRole('button', { name: 'Save choice' }).click();
    await expect.poll(() => page.evaluate(() => window.AskFirstAnalytics.getEffectiveState())).toBe('granted');
  });

  for (const way of ['Escape', 'Allow', 'No']) {
    test(`${way} releases the page when the browser refuses to store anything`, async ({ context, page }) => {
      await context.addInitScript(() => {
        Storage.prototype.setItem = function () { throw new DOMException('Blocked', 'SecurityError'); };
      });
      const requests = await openHarness(page, { promptVariant: 'modal' });
      await expect(prompt(page)).toBeVisible();
      if (way === 'Escape') {
        await page.keyboard.press('Escape');
      } else {
        await prompt(page).locator(`[data-afa-action="${way === 'No' ? 'deny' : 'grant'}"]`).click();
        await expect(page.locator('[data-afa-part="status"]')).toHaveText('Storage error');
      }
      await expect(prompt(page)).toBeHidden();
      await page.getByRole('button', { name: 'Primary page action' }).click({ trial: true });
      expect(await page.evaluate(() => window.AskFirstAnalytics.getEffectiveState())).toBe('denied');
      expect(requests).toEqual([]);
    });
  }

  test('Allow closes the pop-up and loads one tag', async ({ page }) => {
    const requests = await openHarness(page, { promptVariant: 'modal' });
    await page.getByRole('button', { name: 'Allow analytics' }).click();
    await expect(prompt(page)).toBeHidden();
    await expect.poll(() => requests.filter(url => url.includes('/gtag/js')).length).toBe(1);
  });
});

test.describe('Top bar', () => {
  const headers = {
    normal: '<header id="menu" style="height:60px"><button type="button">Menu</button></header>',
    fixed: '<header id="menu" style="position:fixed;top:0;left:0;right:0;height:60px;background:#eee;z-index:9"><button type="button">Menu</button></header>',
    sticky: '<header id="menu" style="position:sticky;top:0;height:60px;background:#eee;z-index:9"><button type="button">Menu</button></header>',
    absolute: '<header id="menu" style="position:absolute;top:0;left:0;right:0;height:60px"><button type="button">Menu</button></header>'
  };

  for (const [name, beforeHtml] of Object.entries(headers)) {
    test(`does not cover a ${name} site header, and puts it back`, async ({ page }) => {
      await openHarness(page, { promptVariant: 'bar-top', beforeHtml, themeCss: '* { margin: 0; padding: 0; }' });
      const prompt = page.locator('[data-afa-component="prompt"]');
      const menu = page.getByRole('button', { name: 'Menu' });
      const gap = async () => {
        const [bar, header] = await Promise.all([prompt.boundingBox(), page.locator('#menu').boundingBox()]);
        return Math.round(header.y - bar.y - bar.height);
      };
      expect((await prompt.boundingBox()).y).toBe(0);
      await expect.poll(gap).toBeGreaterThanOrEqual(0);
      expect(await gap()).toBeLessThanOrEqual(1);
      await expectReachableControl(prompt.locator('[data-afa-action="deny"]'));
      if (name === 'sticky' || name === 'fixed') {
        await page.evaluate(() => window.scrollTo(0, 120));
        await expect.poll(gap).toBeGreaterThanOrEqual(0);
        expect(await gap()).toBeLessThanOrEqual(1);
        await page.evaluate(() => window.scrollTo(0, 0));
      }
      await menu.click({ trial: true });
      await prompt.locator('[data-afa-action="deny"]').click();
      await page.evaluate(() => window.scrollTo(0, 0));
      await expect.poll(async () => (await page.locator('#menu').boundingBox()).y).toBe(0);
      expect(await page.locator('#menu').evaluate(node => node.style.top)).toBe(name === 'normal' ? '' : '0px');
    });
  }
});

test.describe('Pictures, dark panels and motion', () => {
  const media = '<span class="ask-first-analytics-media ask-first-analytics-media--shield" data-afa-part="media" aria-hidden="true"></span>';

  for (const variant of ['banner', 'bar-top', 'card-right', 'modal']) {
    for (const width of [320, 1280]) {
      test(`${variant} at ${width}px keeps both choices equal with a picture and motion`, async ({ page }) => {
        await page.setViewportSize({ width, height: 700 });
        await openHarness(page, { promptVariant: variant, media, motion: 'slide', themeCss: 'span { display: none; } :root { --afa-color-scheme: dark; }' });
        const prompt = page.locator('[data-afa-component="prompt"]');
        await prompt.evaluate(node => Promise.all(node.getAnimations().map(item => item.finished)));
        await expectContainedPanel(page, prompt);
        const picture = await prompt.locator('[data-afa-part="media"]').boundingBox();
        const title = await prompt.locator('[data-afa-part="title"]').boundingBox();
        expect(picture.width).toBe(32);
        expect(picture.x + picture.width <= title.x || picture.y + picture.height <= title.y).toBe(true);
        const [deny, grant] = await Promise.all(['deny', 'grant'].map(name => prompt.locator(`[data-afa-action="${name}"]`).boundingBox()));
        expect(Math.abs(deny.width - grant.width)).toBeLessThan(2);
        expect(Math.abs(deny.height - grant.height)).toBeLessThan(2);
      });
    }
  }

  test('every animation plays once, and never for visitors who want less motion', async ({ page }) => {
    for (const motion of ['fade', 'slide', 'zoom']) {
      for (const reducedMotion of ['no-preference', 'reduce']) {
        await page.emulateMedia({ reducedMotion });
        await page.unrouteAll();
        await openHarness(page, { motion, promptVariant: 'card-center' });
        const names = await page.locator('[data-afa-component="prompt"]').evaluate(node => getComputedStyle(node).animationName);
        expect(names, `${motion} ${reducedMotion}`).toBe(reducedMotion === 'reduce' ? 'none' : 'afa-prompt-in');
      }
    }
  });
});

test.describe('Touch consent controls', () => {
  test.use({ isMobile: true, hasTouch: true });

  for (const viewport of [{ width: 320, height: 640 }, { width: 844, height: 320 }]) {
    test(`${viewport.width}x${viewport.height} supports tapping a decision and changing the saved choice`, async ({ page }) => {
      await page.setViewportSize(viewport);
      const requests = await openHarness(page, { fallbackPosition: 'bottom-right', allowed: false });
      const prompt = page.locator('[data-afa-component="prompt"]');
      await expectContainedPanel(page, prompt);
      await prompt.locator('[data-afa-action="deny"]').tap();
      await expect(prompt).toBeHidden();
      const launcher = page.getByRole('button', { name: 'Privacy choices' });
      await expectReachableControl(launcher);
      await launcher.tap();
      const dialog = page.getByRole('dialog');
      await expectContainedPanel(page, dialog);
      await dialog.getByRole('radio', { name: 'On', exact: true }).tap();
      await dialog.getByRole('button', { name: 'Save choice' }).tap();
      await expect(dialog).toBeHidden();
      expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('granted');
      await launcher.tap();
      await dialog.getByRole('radio', { name: 'Off', exact: true }).tap();
      await dialog.getByRole('button', { name: 'Save choice' }).tap();
      await expect(dialog).toBeHidden();
      await expect(launcher).toBeFocused();
      expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('denied');
      expect(requests).toEqual([]);
    });
  }
});

test.describe('Ask First Analytics', () => {
  test('themes can restyle through variables but not reach the choice buttons by accident', async ({ page }) => {
    expect(consentCss).toContain('@layer ask-first-analytics');
    await openHarness(page, {
      themeCss: `
        html { font-size: 10px; }
        button, .entry-content button { background: hotpink; text-transform: uppercase; width: 100%; border-radius: 99px; letter-spacing: 4px; }
        button:last-child { background: #0a0; font-size: 30px; }
        h2 { font-size: 60px; } p { font-size: 8px; } a { color: #eee; } section { padding: 200px; }
        :root { --afa-surface: #102030; --afa-text: #ffffff; }`
    });
    const style = name => page.getByRole('button', { name }).evaluate(node => {
      const { backgroundColor, color, fontSize, fontWeight, borderRadius, textTransform, letterSpacing } = getComputedStyle(node);
      return { backgroundColor, color, fontSize, fontWeight, borderRadius, textTransform, letterSpacing };
    });
    const allow = await style('Allow analytics');
    expect(allow).toEqual(await style('Continue without analytics'));
    expect(allow.textTransform).toBe('none');
    expect(allow.backgroundColor).not.toBe('rgb(255, 105, 180)');
    expect(parseFloat(allow.fontSize)).toBeGreaterThanOrEqual(15);
    await expect(page.locator('[data-afa-component="prompt"]')).toHaveCSS('background-color', 'rgb(16, 32, 48)');
  });

  test('unlayered site CSS can override launcher dimensions without important', async ({ page }) => {
    await openHarness(page, {
      themeCss: `.ask-first-analytics-launcher {
        min-height: 31px;
        padding: 3px 9px;
        font-size: 13px;
      }`
    });

    const launcher = page.getByRole('button', { name: 'Privacy choices' });
    await expect(launcher).toHaveCSS('min-height', '31px');
    await expect(launcher).toHaveCSS('padding-top', '3px');
    await expect(launcher).toHaveCSS('font-size', '13px');
  });

  test('card prompt variants float without reserving body space', async ({ page }) => {
    await openHarness(page, { promptVariant: 'corner' });

    const prompt = page.locator('[data-afa-component="prompt"]');
    await expect(prompt).toBeVisible();
    await expect(page.locator('html')).not.toHaveClass(/ask-first-analytics-prompt-visible/);
    expect(await page.evaluate(() => getComputedStyle(document.body).paddingBlockEnd)).toBe('0px');

    const box = await prompt.boundingBox();
    expect(box.x).toBeGreaterThan(page.viewportSize().width / 2);
  });

  test('card-left prompt floats on bottom-left', async ({ page }) => {
    await openHarness(page, { promptVariant: 'card-left' });
    const prompt = page.locator('[data-afa-component="prompt"]');
    await expect(prompt).toBeVisible();
    await expect(page.locator('html')).not.toHaveClass(/ask-first-analytics-prompt-visible/);
    const box = await prompt.boundingBox();
    expect(box.x).toBeLessThan(page.viewportSize().width / 2);
  });

  test('unknown choice shows equal decisions and makes no Google request', async ({ page }) => {
    const requests = await openHarness(page);
    const prompt = page.locator('[data-afa-component="prompt"]');

    await expect(prompt).toBeVisible();
    await expect(page.getByRole('button', { name: 'Allow analytics' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Continue without analytics' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Learn about website privacy' })).toBeVisible();
    expect(requests).toEqual([]);
    expect(await page.context().cookies()).toEqual([]);

    const [denyBox, grantBox] = await Promise.all([
      page.getByRole('button', { name: 'Continue without analytics' }).boundingBox(),
      page.getByRole('button', { name: 'Allow analytics' }).boundingBox()
    ]);
    expect(denyBox.x).toBeLessThan(grantBox.x);
    expect(Math.abs(denyBox.width - grantBox.width)).toBeLessThan(2);
    expect(Math.abs(denyBox.height - grantBox.height)).toBeLessThan(2);
  });

  test('denial persists and never loads Google', async ({ context, page }) => {
    await context.addInitScript(value => {
      if (!localStorage.getItem('ask_first_analytics_consent')) {
        localStorage.setItem('ask_first_analytics_consent', value);
      }
    }, record('denied'));

    const requests = await openHarness(page);
    await expect(page.locator('[data-afa-component="prompt"]')).toBeHidden();
    await page.getByRole('button', { name: 'Privacy choices' }).click();
    await expect(page.getByRole('radio', { name: 'Off' })).toBeChecked();
    await page.reload();
    expect(requests).toEqual([]);
  });

  test('grant loads one tag and one minimized page view', async ({ context, page }) => {
    await context.addInitScript(value => {
      if (!localStorage.getItem('ask_first_analytics_consent')) {
        localStorage.setItem('ask_first_analytics_consent', value);
      }
    }, record('granted'));

    const requests = await openHarness(page);
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);

    const tagRequests = requests.filter(url => url.includes('googletagmanager.com/gtag/js'));
    const collectionRequests = requests.filter(url => url.includes('google-analytics.com/g/collect'));
    expect(tagRequests).toHaveLength(1);
    expect(collectionRequests).toHaveLength(1);

    const collection = new URL(collectionRequests[0]);
    expect(collection.searchParams.get('en')).toBe('page_view');
    expect(collection.searchParams.get('dl')).toBe('https://site.test/allowed/');
    expect(collection.searchParams.get('dl')).not.toContain('?');
    expect(collection.searchParams.get('dl')).not.toContain('#');

    const commands = await page.evaluate(() => window.__askFirstAnalyticsMockCommands);
    const configCommand = commands.find(command => command[0] === 'config');
    const pageViewCommands = commands.filter(command => command[0] === 'event' && command[1] === 'page_view');
    expect(configCommand[2].send_page_view).toBe(false);
    expect(configCommand[2].allow_google_signals).toBe(false);
    expect(pageViewCommands).toHaveLength(1);
    expect(commands.some(command => String(command[1]).includes('form'))).toBe(false);
  });

  test('grant on a sensitive page stays stored without Google traffic', async ({ context, page }) => {
    await context.addInitScript(value => {
      if (!localStorage.getItem('ask_first_analytics_consent')) {
        localStorage.setItem('ask_first_analytics_consent', value);
      }
    }, record('granted'));

    const requests = await openHarness(page, { allowed: false });
    expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('granted');
    expect(requests).toEqual([]);
  });

  test('old consent version becomes unknown and blocks analytics', async ({ context, page }) => {
    await context.addInitScript(value => {
      if (!localStorage.getItem('ask_first_analytics_consent')) {
        localStorage.setItem('ask_first_analytics_consent', value);
      }
    }, record('granted', 1));

    const requests = await openHarness(page, { version: 2 });
    await expect(page.locator('[data-afa-component="prompt"]')).toBeVisible();
    expect(requests).toEqual([]);
  });

  test('a fresh grant persists and starts analytics', async ({ page }) => {
    const requests = await openHarness(page);
    await page.getByRole('button', { name: 'Allow analytics' }).click();
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);

    const stored = await page.evaluate(() => JSON.parse(
      localStorage.getItem('ask_first_analytics_consent')
    ));
    expect(stored.version).toBe(1);
    expect(stored.analytics).toBe('granted');
    expect(requests.filter(url => url.includes('google-analytics.com/g/collect'))).toHaveLength(1);
  });

  test('storage failure fails closed', async ({ context, page }) => {
    await context.addInitScript(() => {
      Storage.prototype.setItem = function () {
        throw new DOMException('Blocked', 'SecurityError');
      };
    });

    const requests = await openHarness(page);
    await page.getByRole('button', { name: 'Allow analytics' }).click();
    await expect(page.locator('[data-afa-component="prompt"]')).toBeVisible();
    await expect(page.locator('[data-afa-part="status"]')).toHaveText('Storage error');
    expect(requests).toEqual([]);
  });

  test('withdrawal disables, removes GA cookies, reloads denied', async ({ context, page }) => {
    await context.addInitScript(value => {
      if (!localStorage.getItem('ask_first_analytics_consent')) {
        localStorage.setItem('ask_first_analytics_consent', value);
      }
    }, record('granted'));
    await context.addCookies([{
      name: '_ga',
      value: 'GA1.1.123.456',
      domain: 'site.test',
      path: '/'
    }]);

    const requests = await openHarness(page);
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    await page.getByRole('button', { name: 'Privacy choices' }).click();
    await page.getByRole('radio', { name: 'Off' }).check();
    await page.getByRole('button', { name: 'Save choice' }).click();

    expect(await page.evaluate(() => window['ga-disable-G-TEST123'])).toBe(true);
    expect((await context.cookies()).some(cookie => cookie.name === '_ga')).toBe(false);

    await page.waitForTimeout(450);
    expect(await storedChoice(page)).toBe('denied');
    expect(requests.filter(url => url.includes('googletagmanager.com/gtag/js'))).toHaveLength(1);
  });

  test('preferences return focus and pass serious Axe checks', async ({ page }) => {
    await openHarness(page, {
      themeCss: 'button { all: unset !important; font-size: 40px !important; }'
    });

    const launcher = page.getByRole('button', { name: 'Privacy choices' });
    await launcher.focus();
    await launcher.click();
    await expect(page.getByRole('dialog')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).toBeHidden();
    await expect(launcher).toBeFocused();

    const results = await new AxeBuilder({ page }).analyze();
    const serious = results.violations.filter(
      violation => violation.impact === 'serious' || violation.impact === 'critical'
    );
    expect(serious).toEqual([]);
  });

  test('320px layout remains inside the viewport', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await openHarness(page);

    const box = await page.locator('[data-afa-component="prompt"]').boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(320);
    expect(box.y).toBeGreaterThanOrEqual(0);
    expect(box.y + box.height).toBeLessThanOrEqual(640);
  });

  [
    {
      name: 'Block Theme',
      surface: 'rgb(250, 248, 244)',
      css: `:root {
        --afa-font-body: system-ui, sans-serif;
        --afa-font-heading: Georgia, serif;
        --afa-text: #142f38;
        --afa-muted: #555d68;
        --afa-surface: #faf8f4;
        --afa-surface-elevated: #ffffff;
        --afa-border: rgb(11 31 36 / 20%);
        --afa-link: #a94d18;
        --afa-primary-bg: #2b6470;
        --afa-primary-text: #ffffff;
        --afa-secondary-bg: #faf8f4;
        --afa-secondary-text: #142f38;
        --afa-focus: #2b6470;
        --afa-radius: 0.375rem;
      }`
    },
    {
      name: 'Classic Theme',
      surface: 'rgb(244, 242, 236)',
      css: `:root {
        --afa-font-body: "Open Sans", system-ui, sans-serif;
        --afa-font-heading: Georgia, serif;
        --afa-text: #2a2824;
        --afa-muted: #53524f;
        --afa-surface: #f4f2ec;
        --afa-surface-elevated: #ffffff;
        --afa-border: #8c887c;
        --afa-link: #8a5a2b;
        --afa-primary-bg: #d3cfb7;
        --afa-primary-text: #2a2824;
        --afa-secondary-bg: #ffffff;
        --afa-secondary-text: #2a2824;
        --afa-focus: #4a5540;
        --afa-radius: 0;
      }`
    }
  ].forEach(adapter => {
    test(`${adapter.name} token adapter remains accessible`, async ({ page }) => {
      await openHarness(page, { themeCss: adapter.css });

      const prompt = page.locator('[data-afa-component="prompt"]');
      await expect(prompt).toBeVisible();
      await expect(prompt).toHaveCSS('font-family', /serif|sans/i);
      await expect(prompt).toHaveCSS('background-color', adapter.surface);

      const results = await new AxeBuilder({ page }).analyze();
      const serious = results.violations.filter(
        violation => violation.impact === 'serious' || violation.impact === 'critical'
      );
      expect(serious).toEqual([]);
    });
  });
});

async function storeGrant(context) {
  await context.addInitScript(value => {
    if (!localStorage.getItem('ask_first_analytics_consent')) {
      localStorage.setItem('ask_first_analytics_consent', value);
    }
  }, record('granted'));
}

async function installWpConsentApi(context) {
  await context.addInitScript(() => {
    window.__wpConsent = [];
    window.wp_set_consent = (category, value) => {
      window.__wpConsent.push([category, value]);
      document.dispatchEvent(new CustomEvent('wp_listen_for_consent_change', {
        detail: { [category]: value }
      }));
    };
  });
}

async function storedChoice(page) {
  await expect.poll(() => page.evaluate(() => Boolean(window.AskFirstAnalytics)).catch(() => false)).toBe(true);
  return page.evaluate(() => JSON.parse(localStorage.getItem('ask_first_analytics_consent')).analytics);
}

async function waitForDenied(page) {
  await expect.poll(() => page.evaluate(() => window.AskFirstAnalytics?.getEffectiveState()).catch(() => null))
    .toBe('denied');
}

test.describe('Restricted healthcare collection', () => {
  test('sets neutral defaults before config, session cookies and no advertising', async ({ page }) => {
    const requests = await openHarness(page, { healthcareMode: true });
    await page.evaluate(() => {
      document.title = 'Synthetic patient PATIENT-CANARY and appointment 123';
      Object.defineProperty(document, 'referrer', { value: 'https://portal.test/patient/PATIENT-CANARY' });
    });
    await page.getByRole('button', { name: 'Allow analytics' }).click();
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    const commands = await page.evaluate(() => window.__askFirstAnalyticsMockCommands);
    const safePage = {
      page_title: 'Public page 7',
      page_location: 'https://site.test/analytics/page-7/',
      page_referrer: ''
    };
    const configIndex = commands.findIndex(command => command[0] === 'config');
    const defaultsIndex = commands.findIndex(command => command[0] === 'set');
    expect(defaultsIndex).toBeLessThan(configIndex);
    expect(commands[defaultsIndex][1]).toEqual(safePage);
    expect(commands[configIndex][2]).toMatchObject({
      ...safePage,
      send_page_view: false,
      allow_google_signals: false,
      allow_ad_personalization_signals: false,
      cookie_domain: 'none',
      cookie_expires: 0,
      cookie_update: false
    });
    for (const command of commands.filter(command => command[0] === 'consent')) {
      expect(command[2]).toMatchObject({ ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied' });
    }
    expect(await page.locator('script[data-ask-first-analytics]').getAttribute('referrerpolicy')).toBe('no-referrer');
    expect(requests.join('\n')).not.toMatch(/PATIENT-CANARY|private|secret|fragment|portal/);
    const collection = new URL(requests.find(url => url.includes('/g/collect')));
    expect(collection.searchParams.get('dl')).toBe(safePage.page_location);
    expect(collection.searchParams.get('dt')).toBe(safePage.page_title);
    expect(collection.searchParams.has('dr')).toBe(false);
  });

  test('stale cached config without healthcare fields cannot revive an old grant', async ({ context, page }) => {
    await storeGrant(context);
    const requests = await openHarness(page, { omitHealthcareFields: true });
    expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('granted');
    await waitForDenied(page);
    expect(requests).toEqual([]);
  });

  test('WordPress installation subdirectory has a neutral canonical payload', async ({ page }) => {
    const requests = await openHarness(page, {
      healthcareMode: true,
      siteBasePath: '/wordpress/',
      approvedPage: { page_title: 'Public page 7', page_location: 'https://site.test/wordpress/analytics/page-7/', page_referrer: '' }
    }, 'https://site.test/wordpress/allowed/');
    await page.getByRole('button', { name: 'Allow analytics' }).click();
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    expect(new URL(requests.find(url => url.includes('/g/collect'))).searchParams.get('dl'))
      .toBe('https://site.test/wordpress/analytics/page-7/');
  });

  for (const [name, approvedPage] of [
    ['missing metadata', null],
    ['raw title', { page_title: 'PATIENT-CANARY', page_location: 'https://site.test/analytics/page-7/', page_referrer: '' }],
    ['raw route', { page_title: 'Public page 7', page_location: 'https://site.test/patient/PATIENT-CANARY/', page_referrer: '' }],
    ['query', { page_title: 'Public page 7', page_location: 'https://site.test/analytics/page-7/?patient=123', page_referrer: '' }],
    ['referrer', { page_title: 'Public page 7', page_location: 'https://site.test/analytics/page-7/', page_referrer: 'https://portal.test/' }],
    ['another origin', { page_title: 'Public page 7', page_location: 'https://portal.test/analytics/page-7/', page_referrer: '' }],
    ['mismatched page', { page_title: 'Public page 8', page_location: 'https://site.test/analytics/page-7/', page_referrer: '' }]
  ]) {
    test(`${name} fails closed despite a saved grant`, async ({ context, page }) => {
      await storeGrant(context);
      const requests = await openHarness(page, { healthcareMode: true, approvedPage });
      await waitForDenied(page);
      expect(requests).toEqual([]);
    });
  }

  test('excluded-page grants never enable either WP statistics category or overwrite preference', async ({ context, page }) => {
    await installWpConsentApi(context);
    const requests = await openHarness(page, { healthcareMode: true, allowed: false, wpConsentApiActive: true });
    await page.getByRole('button', { name: 'Allow analytics' }).click();
    expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('granted');
    await waitForDenied(page);
    expect(await page.evaluate(() => window.__wpConsent.some(([, value]) => value === 'allow'))).toBe(false);
    expect(await storedChoice(page)).toBe('granted');
    expect(requests).toEqual([]);
  });

  test('external WP allow is rejected on an excluded page', async ({ context, page }) => {
    await installWpConsentApi(context);
    const requests = await openHarness(page, { healthcareMode: true, allowed: false, wpConsentApiActive: true });
    await page.evaluate(() => document.dispatchEvent(new CustomEvent('wp_listen_for_consent_change', { detail: { statistics: 'allow' } })));
    expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('unknown');
    expect(await page.evaluate(() => window.__wpConsent)).toEqual([]);
    expect(requests).toEqual([]);
  });

  test('another plugin cannot answer for the visitor, but can withdraw permission', async ({ context, page }) => {
    await installWpConsentApi(context);
    const requests = await openHarness(page, { healthcareMode: true, wpConsentApiActive: true });
    const fromOtherPlugin = value => page.evaluate(statistics => document.dispatchEvent(
      new CustomEvent('wp_listen_for_consent_change', { detail: { statistics } })), value);
    expect(await page.evaluate(() => window.__wpConsent)).toEqual([]);
    await fromOtherPlugin('allow');
    expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('unknown');
    expect(requests).toEqual([]);
    await page.getByRole('button', { name: 'Allow analytics' }).click();
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    expect(await page.evaluate(() => window.__wpConsent)).toEqual([['statistics', 'allow'], ['statistics-anonymous', 'deny']]);
    await fromOtherPlugin('deny');
    await waitForDenied(page);
    expect(await storedChoice(page)).toBe('denied');
  });

  test('patient-context hold survives navigation back to a public page and explicit grant', async ({ context, page }) => {
    await storeGrant(context);
    const sensitiveRequests = await openHarness(page, { healthcareMode: true, allowed: false, sensitiveContext: true });
    expect(await page.evaluate(() => window.AskFirstAnalytics.isSuppressed())).toBe(true);
    expect(sensitiveRequests).toEqual([]);
    const publicRequests = await openHarness(page, { healthcareMode: true });
    await page.getByRole('button', { name: 'Privacy choices' }).click();
    await page.getByRole('radio', { name: 'On', exact: true }).check();
    await page.getByRole('button', { name: 'Save choice' }).click();
    expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('granted');
    await waitForDenied(page);
    await expect(page.locator('[data-afa-part="status"]')).toHaveText('Saved; off for this visit');
    expect(publicRequests).toEqual([]);
  });

  test('a new browser session ends the pause and keeps the saved choice', async ({ browser, context, page }) => {
    await storeGrant(context);
    await openHarness(page, { healthcareMode: true, allowed: false, sensitiveContext: true });
    const hold = (await context.cookies()).find(cookie => cookie.name === 'ask_first_analytics_consent_hold');
    expect(hold.expires).toBe(-1);
    const { origins } = await context.storageState();
    const later = await browser.newContext({ storageState: { cookies: [], origins } });
    const laterPage = await later.newPage();
    const requests = await openHarness(laterPage, { healthcareMode: true }, 'https://site.test/allowed/');
    await laterPage.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    expect(requests.filter(url => url.includes('/g/collect'))).toHaveLength(1);
    await later.close();
  });

  test('the permanent pause from earlier versions is cleared', async ({ context, page }) => {
    await storeGrant(context);
    await context.addInitScript(() => localStorage.setItem('ask_first_analytics_consent_hold', '1'));
    await openHarness(page, { healthcareMode: true }, 'https://site.test/allowed/');
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    expect(await page.evaluate(() => localStorage.getItem('ask_first_analytics_consent_hold'))).toBe(null);
  });

  test('an unreviewed page stays off without pausing the visit', async ({ context, page }) => {
    await storeGrant(context);
    const requests = await openHarness(page, { healthcareMode: true, allowed: false });
    await waitForDenied(page);
    expect(await page.evaluate(() => window.AskFirstAnalytics.isSuppressed())).toBe(false);
    expect((await context.cookies()).map(cookie => cookie.name)).not.toContain('ask_first_analytics_consent_hold');
    expect(requests).toEqual([]);
  });

  for (const [name, bodyHtml] of [
    ['a booking frame', '<iframe src="https://calendly.com/example"></iframe>'],
    ['an intake form', '<form><textarea name="reason"></textarea></form>'],
    ['a questionnaire', '<form><input type="radio" name="q1"></form>']
  ]) {
    test(`${name} missed by the server check keeps the page off`, async ({ context, page }) => {
      await storeGrant(context);
      await page.route('https://calendly.com/**', route => route.fulfill({ status: 200, body: '' }));
      const requests = await openHarness(page, { healthcareMode: true, bodyHtml }, 'https://site.test/allowed/');
      await waitForDenied(page);
      expect(requests).toEqual([]);
    });
  }

  test('a page cached beyond its expiry stays off', async ({ context, page }) => {
    await storeGrant(context);
    const requests = await openHarness(page, { healthcareMode: true, validUntil: Math.floor(Date.now() / 1000) - 60 }, 'https://site.test/allowed/');
    await waitForDenied(page);
    expect(requests).toEqual([]);
  });

  test('a campaign link does not load Google in healthcare mode', async ({ context, page }) => {
    await storeGrant(context);
    const requests = await openHarness(page, { healthcareMode: true }, 'https://site.test/allowed/?utm_source=newsletter');
    await waitForDenied(page);
    expect(await page.evaluate(() => window.AskFirstAnalytics.isSuppressed())).toBe(false);
    expect(requests).toEqual([]);
  });

  test('Global Privacy Control counts as a no until the visitor chooses otherwise', async ({ context, page }) => {
    await storeGrant(context);
    await context.addInitScript(() => Object.defineProperty(navigator, 'globalPrivacyControl', { value: true }));
    const requests = await openHarness(page, { healthcareMode: true }, 'https://site.test/allowed/');
    expect(await page.evaluate(() => window.AskFirstAnalytics.getState())).toBe('denied');
    await expect(page.locator('[data-afa-component="prompt"]')).toBeHidden();
    expect(requests).toEqual([]);
    await page.getByRole('button', { name: 'Privacy choices' }).click();
    await page.getByRole('radio', { name: 'On', exact: true }).check();
    await page.getByRole('button', { name: 'Save choice' }).click();
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
  });

  test('a choice older than a year is asked again', async ({ context, page }) => {
    await context.addInitScript(value => localStorage.setItem('ask_first_analytics_consent', value),
      record('granted', 1, new Date(Date.now() - 366 * 86400000).toISOString()));
    const requests = await openHarness(page, { healthcareMode: true }, 'https://site.test/allowed/');
    await expect(page.locator('[data-afa-component="prompt"]')).toBeVisible();
    expect(requests).toEqual([]);
  });

  test('suppression API persists a hold and stops all tabs without changing saved grant', async ({ context, page }) => {
    await storeGrant(context);
    const requests = await openHarness(page, { healthcareMode: true });
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    const secondPage = await context.newPage();
    const secondRequests = await openHarness(secondPage, { healthcareMode: true });
    await secondPage.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    await page.evaluate(() => window.AskFirstAnalytics.suppress());
    await waitForDenied(page);
    await waitForDenied(secondPage);
    expect(await secondPage.evaluate(() => window.AskFirstAnalytics.isSuppressed())).toBe(true);
    expect(await secondPage.evaluate(() => window.AskFirstAnalytics.getState())).toBe('granted');
    expect(requests.filter(url => url.includes('/g/collect'))).toHaveLength(1);
    expect(secondRequests.filter(url => url.includes('/g/collect'))).toHaveLength(1);
  });

  test('withdrawal still cleans up and cannot revive when persistent writes fail', async ({ context, page }) => {
    await storeGrant(context);
    await context.addCookies([{ name: '_ga', value: 'GA1.1.123.456', domain: 'site.test', path: '/' }]);
    const requests = await openHarness(page, { healthcareMode: true });
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    await page.evaluate(() => {
      const setItem = Storage.prototype.setItem;
      Storage.prototype.setItem = function (...args) {
        if (this === localStorage) throw new DOMException('Blocked', 'SecurityError');
        return setItem.apply(this, args);
      };
    });
    await page.getByRole('button', { name: 'Privacy choices' }).click();
    await page.getByRole('radio', { name: 'Off' }).check();
    await page.getByRole('button', { name: 'Save choice' }).click();
    await waitForDenied(page);
    await expect.poll(() => page.evaluate(() => window.AskFirstAnalytics?.getState()).catch(() => null)).toBe('denied');
    // Withdrawal reloads the page, so a single read can land in the middle of that.
    await expect.poll(() => storedChoice(page).catch(() => null)).toBe('granted');
    expect((await context.cookies()).some(cookie => cookie.name === '_ga')).toBe(false);
    await page.reload();
    await waitForDenied(page);
    expect(requests.filter(url => url.includes('/g/collect'))).toHaveLength(1);
  });

  test('withdrawal cancels queued page views while the SDK response is pending', async ({ page }) => {
    const requests = await openHarness(page, { healthcareMode: true });
    let release;
    await page.route('https://www.googletagmanager.com/**', async route => {
      await new Promise(resolve => { release = resolve; });
      await route.fulfill({ status: 200, contentType: 'application/javascript', body: mockGtag }).catch(() => {});
    });
    await page.getByRole('button', { name: 'Allow analytics' }).click();
    await expect.poll(() => typeof release).toBe('function');
    await page.getByRole('button', { name: 'Privacy choices' }).click();
    await page.getByRole('radio', { name: 'Off' }).check();
    await page.getByRole('button', { name: 'Save choice' }).click();
    release();
    await waitForDenied(page);
    expect(requests.filter(url => url.includes('/g/collect'))).toEqual([]);
    await expect.poll(() => page.evaluate(() => window['ga-disable-G-TEST123']).catch(() => null)).toBe(true);
  });

  test('cross-tab withdrawal stops a previously loaded public tab', async ({ context, page }) => {
    await storeGrant(context);
    const requests = await openHarness(page, { healthcareMode: true });
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    const secondPage = await context.newPage();
    const secondRequests = await openHarness(secondPage, { healthcareMode: true });
    await secondPage.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    await page.getByRole('button', { name: 'Privacy choices' }).click();
    await page.getByRole('radio', { name: 'Off' }).check();
    await page.getByRole('button', { name: 'Save choice' }).click();
    await waitForDenied(secondPage);
    expect(requests.filter(url => url.includes('/g/collect'))).toHaveLength(1);
    expect(secondRequests.filter(url => url.includes('/g/collect'))).toHaveLength(1);
  });

  test('session storage unavailable blocks a stale grant', async ({ context, page }) => {
    await storeGrant(context);
    await context.addInitScript(() => {
      const getItem = Storage.prototype.getItem;
      Storage.prototype.getItem = function (...args) {
        if (this === sessionStorage) throw new DOMException('Blocked', 'SecurityError');
        return getItem.apply(this, args);
      };
    });
    const requests = await openHarness(page, { healthcareMode: true });
    await waitForDenied(page);
    expect(requests).toEqual([]);
  });

  test('an explicit grant can replace a never-loaded denial', async ({ page }) => {
    const requests = await openHarness(page, { healthcareMode: true });
    await page.getByRole('button', { name: 'Continue without analytics' }).click();
    await page.getByRole('button', { name: 'Privacy choices' }).click();
    await page.getByRole('radio', { name: 'On', exact: true }).check();
    await page.getByRole('button', { name: 'Save choice' }).click();
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    expect(requests.filter(url => url.includes('/g/collect'))).toHaveLength(1);
  });

  test('accessible parent-domain GA cookies are removed in a sensitive context', async ({ context, page }) => {
    await context.addCookies([{ name: '_ga_TEST123', value: 'GS1.1.123', domain: '.site.test', path: '/' }]);
    const requests = await openHarness(page, { healthcareMode: true, allowed: false, sensitiveContext: true }, 'https://sub.site.test/patient/');
    expect((await context.cookies()).some(cookie => cookie.name.startsWith('_ga'))).toBe(false);
    expect(requests).toEqual([]);
  });

  for (const [name, change] of [
    ['history route', () => history.pushState({}, '', '/appointment/PATIENT-CANARY/')],
    ['query', () => history.replaceState({}, '', '?patient=PATIENT-CANARY')]
  ]) {
    test(`${name} change stops the loaded tag on this page only`, async ({ context, page }) => {
      await storeGrant(context);
      const requests = await openHarness(page, { healthcareMode: true }, 'https://site.test/allowed/');
      await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
      await page.evaluate(change);
      await waitForDenied(page);
      expect(await page.evaluate(() => window.AskFirstAnalytics.isSuppressed())).toBe(false);
      expect(requests.join('\n')).not.toContain('PATIENT-CANARY');
      expect(requests.filter(url => url.includes('/g/collect'))).toHaveLength(1);
    });
  }

  test('jumping to a heading on the same page changes nothing', async ({ context, page }) => {
    await storeGrant(context);
    const requests = await openHarness(page, { healthcareMode: true }, 'https://site.test/allowed/');
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    await page.evaluate(() => { location.hash = 'PATIENT-CANARY'; });
    await page.waitForTimeout(100);
    expect(await page.evaluate(() => window.AskFirstAnalytics.getEffectiveState())).toBe('granted');
    expect(requests.join('\n')).not.toContain('PATIENT-CANARY');
  });

  test('a page restored by the back button notices a pause that began meanwhile', async ({ context, page }) => {
    await storeGrant(context);
    const requests = await openHarness(page, { healthcareMode: true });
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    await page.evaluate(() => {
      document.cookie = 'ask_first_analytics_consent_hold=1; path=/';
      window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
    });
    await waitForDenied(page);
    expect(requests.filter(url => url.includes('/g/collect'))).toHaveLength(1);
  });

  test('a private page in one tab stops another tab without BroadcastChannel', async ({ context, page }) => {
    await storeGrant(context);
    await context.addInitScript(() => { delete window.BroadcastChannel; });
    await openHarness(page, { healthcareMode: true }, 'https://site.test/allowed/');
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    const other = await context.newPage();
    await openHarness(other, { healthcareMode: true, analyticsAllowed: false, sensitiveContext: true }, 'https://site.test/contact/');
    await waitForDenied(page);
    expect(await page.evaluate(() => window.AskFirstAnalytics.isSuppressed())).toBe(true);
    expect(await other.evaluate(() => localStorage.getItem('ask_first_analytics_consent_hold'))).toBe(null);
  });

  test('the pause signal is enough when its cookie has not arrived yet', async ({ context, page }) => {
    await storeGrant(context);
    await context.addInitScript(() => { delete window.BroadcastChannel; });
    await openHarness(page, { healthcareMode: true });
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    await page.evaluate(() => window.dispatchEvent(new StorageEvent('storage', { key: 'ask_first_analytics_consent_hold', newValue: null })));
    expect(await page.evaluate(() => window.AskFirstAnalytics.isSuppressed())).toBe(false);
    await page.evaluate(() => window.dispatchEvent(new StorageEvent('storage', { key: 'ask_first_analytics_consent_hold', newValue: '1' })));
    await waitForDenied(page);
    expect(await page.evaluate(() => window.AskFirstAnalytics.isSuppressed())).toBe(true);
  });

  test('pageshow rechecks consent version even without a storage event', async ({ context, page }) => {
    await storeGrant(context);
    const requests = await openHarness(page, { healthcareMode: true });
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    await page.evaluate(value => {
      localStorage.setItem('ask_first_analytics_consent', value);
      window.dispatchEvent(new PageTransitionEvent('pageshow'));
    }, record('granted', 2));
    await waitForDenied(page);
    expect(requests.filter(url => url.includes('/g/collect'))).toHaveLength(1);
  });

  for (const [name, install] of [
    ['existing gtag', () => { window.gtag = function () {}; }],
    ['queued event', () => { window.dataLayer = [['event', 'unsafe', { patient: 'PATIENT-CANARY' }]]; }]
  ]) {
    test(`${name} blocks collection before consent synchronization`, async ({ context, page }) => {
      await storeGrant(context);
      await installWpConsentApi(context);
      await context.addInitScript(install);
      const requests = await openHarness(page, { healthcareMode: true, wpConsentApiActive: true });
      await waitForDenied(page);
      expect(await page.evaluate(() => window.__wpConsent.some(([, value]) => value === 'allow'))).toBe(false);
      expect(requests).toEqual([]);
    });
  }

  /** What Site Kit's consent mode prints, plus the listener it loads. */
  const siteKitConsentMode = () => {
    window.dataLayer = window.dataLayer || [];
    window.gtag = function gtag() { window.dataLayer.push(arguments); };
    window.gtag('consent', 'default', { ad_storage: 'denied', analytics_storage: 'denied', region: ['AT', 'GB'], wait_for_update: 500 });
    document.addEventListener('wp_listen_for_consent_change', event => {
      window.__siteKitUpdates = (window.__siteKitUpdates || 0) + 1;
      window.gtag('consent', 'update', { analytics_storage: event.detail.statistics === 'allow' ? 'granted' : 'denied', ad_storage: 'granted' });
    });
  };

  test('consent defaults from Site Kit neither block collection nor change what is allowed', async ({ context, page }) => {
    await installWpConsentApi(context);
    await context.addInitScript(siteKitConsentMode);
    const requests = await openHarness(page, { healthcareMode: true, wpConsentApiActive: true });
    expect(requests).toEqual([]);
    await page.getByRole('button', { name: 'Allow analytics' }).click();
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    expect(await page.evaluate(() => window.__siteKitUpdates)).toBeGreaterThan(0);
    await page.evaluate(() => document.dispatchEvent(new CustomEvent('wp_listen_for_consent_change', { detail: { statistics: 'allow' } })));
    await page.waitForTimeout(300);
    expect(await page.evaluate(() => window.AskFirstAnalytics.getEffectiveState())).toBe('granted');
    expect(requests.filter(url => url.includes('/g/collect'))).toHaveLength(1);
    const consent = await page.evaluate(() => window.dataLayer.map(entry => Array.from(entry)).filter(entry => entry[0] === 'consent'));
    expect(consent.map(entry => entry[1])).toEqual(['default', 'update']);
    expect(consent.every(entry => entry[2].ad_storage === 'denied' && !entry[2].region)).toBe(true);
  });

  test('consent defaults do not excuse a configured tag beside them', async ({ context, page }) => {
    await storeGrant(context);
    await context.addInitScript(siteKitConsentMode);
    await context.addInitScript(() => window.gtag('config', 'G-OTHER'));
    const requests = await openHarness(page, { healthcareMode: true });
    await waitForDenied(page);
    expect(requests).toEqual([]);
  });

  test('later custom gtag events are refused before their parameters enter the queue', async ({ context, page }) => {
    await storeGrant(context);
    const requests = await openHarness(page, { healthcareMode: true });
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    await page.evaluate(() => window.gtag('event', 'appointment', { patient: 'PATIENT-CANARY' }));
    await waitForDenied(page);
    expect(requests.join('\n')).not.toContain('PATIENT-CANARY');
    expect(requests.filter(url => url.includes('/g/collect'))).toHaveLength(1);
  });

  test('later independent Google tag triggers local suppression', async ({ context, page }) => {
    await storeGrant(context);
    await openHarness(page, { healthcareMode: true });
    await page.waitForFunction(() => window.__askFirstAnalyticsMockProcessed === true);
    await page.evaluate(() => {
      const script = document.createElement('script');
      script.dataset.askFirstAnalytics = 'true';
      script.src = 'https://www.googletagmanager.com/gtm.js?id=GTM-INDEPENDENT';
      document.head.appendChild(script);
    });
    await waitForDenied(page);
    expect(await page.evaluate(() => window['ga-disable-G-TEST123'])).toBe(true);
  });
});
