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

function record(analytics, version = 1) {
  return JSON.stringify({
    version,
    analytics,
    updated: '2026-07-26T12:00:00.000Z'
  });
}

function harness({
  allowed = true,
  available = true,
  version = 1,
  promptVariant = 'banner',
  themeCss = ''
} = {}) {
  const config = JSON.stringify({
    storageKey: 'ask_first_analytics_consent',
    consentVersion: version,
    measurementId: 'G-TEST123',
    analyticsAllowed: allowed,
    serviceAvailable: available,
    promptVariant,
    privacyPolicyUrl: 'https://site.test/privacy/',
    storageErrorNotice: 'Storage error',
    savedNotice: 'Choice saved',
    withdrawnNotice: 'Analytics off',
    sensitiveNotice: 'Saved; sensitive page',
    unavailableNotice: 'Analytics unavailable'
  }).replaceAll('<', '\\u003c');

  return `<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Test page</title>
  <style>${themeCss}\n${consentCss}</style>
</head>
<body>
  <main style="min-height:120vh;padding:2rem">
    <h1>Consent test</h1>
    <form><label>Email <input type="email" name="email"></label><button type="submit">Primary page action</button></form>
  </main>
  <button class="ask-first-analytics-launcher" type="button" data-afa-component="launcher" data-afa-action="open-preferences">Privacy choices</button>
  <div id="ask-first-analytics" class="ask-first-analytics-root ask-first-analytics-root--prompt-${promptVariant}" data-analytics-allowed="${allowed}" data-prompt-variant="${promptVariant}">
    <script id="ask-first-analytics-config" type="application/json">${config}</script>
    <section class="ask-first-analytics-panel ask-first-analytics-prompt" data-afa-component="prompt" aria-labelledby="afa-title" hidden>
      <div class="ask-first-analytics-panel__content">
        <h2 id="afa-title" class="ask-first-analytics-panel__title" data-afa-part="title">Your privacy choices</h2>
        <p class="ask-first-analytics-panel__description" data-afa-part="description">Optional analytics helps improve this site.</p>
        <a class="ask-first-analytics-policy-link" data-afa-part="policy" href="/privacy/">Learn about website privacy</a>
        <div class="ask-first-analytics-panel__actions" data-afa-part="actions">
          <button class="ask-first-analytics-button ask-first-analytics-button--decision" type="button" data-afa-action="deny">Continue without analytics</button>
          <button class="ask-first-analytics-button ask-first-analytics-button--decision" type="button" data-afa-action="grant">Allow analytics</button>
        </div>
      </div>
    </section>
    <section class="ask-first-analytics-panel ask-first-analytics-preferences" data-afa-component="preferences" role="dialog" aria-modal="false" aria-labelledby="afa-preferences-title" hidden>
      <form class="ask-first-analytics-panel__content" data-afa-preferences>
        <h2 id="afa-preferences-title" class="ask-first-analytics-panel__title">Privacy choices</h2>
        <fieldset class="ask-first-analytics-choice">
          <legend>Optional analytics</legend>
          <label class="ask-first-analytics-choice__option"><input type="radio" name="analytics" value="granted"><span>On</span></label>
          <label class="ask-first-analytics-choice__option"><input type="radio" name="analytics" value="denied"><span>Off</span></label>
        </fieldset>
        <p data-afa-unavailable hidden>Analytics unavailable</p>
        <div class="ask-first-analytics-panel__actions">
          <button class="ask-first-analytics-button" type="submit" data-afa-action="save">Save choice</button>
          <button class="ask-first-analytics-button ask-first-analytics-button--secondary" type="button" data-afa-action="cancel">Cancel</button>
        </div>
        <a class="ask-first-analytics-policy-link" href="/privacy/">Website Privacy Policy</a>
      </form>
    </section>
    <p class="ask-first-analytics-status" data-afa-part="status" aria-live="polite" aria-atomic="true"></p>
  </div>
  <script>${consentJs}</script>
</body>
</html>`;
}

async function openHarness(page, options = {}) {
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

  await page.route('https://site.test/**', route => {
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

  await page.goto('https://site.test/allowed/?private=secret#fragment');
  return requests;
}

test.describe('Ask First Analytics', () => {
  test('component CSS is layered with only deliberate safeguards armored', async () => {
    expect(consentCss).toContain('@layer ask-first-analytics');
    expect(consentCss).toContain('--afa-control-height');
    expect(consentCss).toContain('--afa-launcher-height');
    expect(consentCss.match(/!important/g) || []).toHaveLength(15);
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
    expect(await page.evaluate(() => JSON.parse(
      localStorage.getItem('ask_first_analytics_consent')
    ).analytics)).toBe('denied');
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
