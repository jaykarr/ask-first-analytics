import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { test, expect } from 'playwright/test';
import AxeBuilder from '@axe-core/playwright';

const pluginDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const execute = promisify(execFile);
const screenshotsDir = path.join(pluginDir, 'artifacts/admin-ux');

async function render(parameters) {
  const { stdout, stderr } = await execute('php', [
    path.join(pluginDir, 'tests/admin-render-fixture.php'),
    new URLSearchParams(parameters).toString(),
  ], { cwd: pluginDir, maxBuffer: 2 * 1024 * 1024 });
  expect(stderr, 'The real admin renderer must not produce PHP diagnostics').toBe('');
  expect(stdout).not.toMatch(/(?:Warning|Fatal error|Deprecated):/);
  return stdout;
}

async function openAdmin(page, { state = 'first', tab = 'overview', ...parameters } = {}) {
  const submissions = [];
  await page.route('https://admin.test/**', async route => {
    const request = route.request();
    if ('POST' === request.method()) {
      submissions.push({ url: request.url(), body: request.postData() });
      await route.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="en"><title>Fixture submission</title><body>Submission captured</body></html>' });
      return;
    }
    const query = Object.fromEntries(new URL(request.url()).searchParams);
    await route.fulfill({ contentType: 'text/html', body: await render({ state, tab, ...parameters, ...query }) });
  });
  await page.goto('https://admin.test/wp-admin/options-general.php?' + new URLSearchParams({ state, tab, ...parameters }));
  return submissions;
}

test.describe('WordPress admin task journeys', () => {
  for (const [state, task, action, destination] of [
    ['first', 'config', 'Add analytics details', 'overview'],
    ['configured', 'pages', 'Choose public pages', 'content'],
    ['pages', 'checks', 'Run site checks', 'diagnostics'],
    ['checks', 'review', 'Complete site review', 'verification'],
    ['ready', 'enable', 'Turn on analytics', 'overview'],
    ['stale', 'review', 'Complete site review', 'verification'],
  ]) {
    test(`${state} setup points to the next unfinished task`, async ({ page }) => {
      await openAdmin(page, { state });
      const next = page.locator(`[data-afa-next-task="${task}"]`).getByRole('link', { name: action, exact: true });
      await expect(next).toBeVisible();
      await expect(next).toHaveText(action);
      await expect(next).toHaveAttribute('href', new RegExp(`tab=${destination}`));
      const steps = await page.locator('[data-afa-setup-step]').evaluateAll(nodes => nodes.map(node => node.dataset.afaSetupStep));
      expect(steps).toEqual(['config', 'pages', 'checks', 'review', 'enable']);
    });
  }

  for (const [state, label, checked] of [
    ['first', 'Analytics off', false],
    ['ready', 'Analytics ready', false],
    ['active', 'Analytics enabled', true],
    ['stale', 'Analytics paused', true],
    ['blocked', 'Analytics paused', true],
    ['qualification', 'Test collection enabled', true],
  ]) {
    test(`${state} distinguishes collection status from the saved enable setting`, async ({ page }) => {
      await openAdmin(page, { state });
      await expect(page.locator('.afa-mode-badge')).toHaveText(label);
      const toggle = page.locator('input[type="checkbox"][name$="[enabled]"]');
      if (checked) { await expect(toggle).toBeChecked(); } else { await expect(toggle).not.toBeChecked(); }
      if (state === 'stale' || state === 'blocked') { await expect(toggle).toBeEnabled(); }
      if (state === 'qualification') {
        await expect(page.locator('[data-afa-setup-step="review"]')).toHaveClass(/--current|--pending/);
        await expect(page.getByText(/production.*review|review.*production/i).first()).toBeVisible();
      }
    });
  }

  test('general-site setup omits healthcare-only tasks and preserves its explicit mode', async ({ page }) => {
    await openAdmin(page, { state: 'general' });
    await expect(page.locator('[data-afa-setup-step="pages"]')).toHaveCount(0);
    await expect(page.locator('[data-afa-setup-step="review"]')).toHaveCount(0);
    await expect(page.locator('input[type="checkbox"][name$="[healthcare_mode]"]')).not.toBeChecked();
  });

  test('approved pages excluded by the current policy do not make setup ready', async ({ page }) => {
    await openAdmin(page, { state: 'excluded_approved' });
    await expect(page.locator('[data-afa-next-task="pages"]')).toBeVisible();
    await expect(page.locator('.afa-mode-badge')).toHaveText('Analytics off');
    await expect(page.locator('input[type="checkbox"][name$="[enabled]"]')).toBeDisabled();
  });

  test('Pages starts with ordinary public pages and visible review filters', async ({ page }) => {
    await openAdmin(page, { tab: 'content' });
    await expect(page.getByRole('combobox', { name: 'Show', exact: true })).toHaveValue('all');
    await expect(page.getByRole('link', { name: 'About us', exact: true })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Patient intake', exact: true })).toBeVisible();
    const views = await page.getByRole('combobox', { name: 'Show', exact: true }).locator('option').allTextContents();
    expect(views).toEqual(expect.arrayContaining(['All pages', 'Needs review', 'Approved public pages', 'Review again', 'Excluded pages']));
    await expect(page.locator('.afa-inventory')).toContainText(/Not reviewed|Needs review|Unreviewed/);
  });

  for (const [view, expectedTitle] of [
    ['unreviewed', 'About us'], ['approved', 'Accessibility'], ['stale', 'Practice news'], ['blocked', 'Patient intake'],
  ]) {
    test(`${view} page filter shows the relevant review state`, async ({ page }) => {
      await openAdmin(page, { state: 'ready', tab: 'content', inventory_view: view });
      await expect(page.locator('[data-afa-row-checkbox]')).toHaveCount(1);
      await expect(page.getByRole('link', { name: expectedTitle, exact: true })).toBeVisible();
    });
  }

  test('legacy page filters show the normalized active selection', async ({ page }) => {
    for (const [state, legacy, normalized] of [
      ['ready', 'excluded', 'blocked'], ['ready', 'allowed', 'approved'], ['general', 'allowed', 'all'],
    ]) {
      await page.unroute('https://admin.test/**');
      await openAdmin(page, { state, tab: 'content', inventory_view: legacy });
      await expect(page.getByRole('combobox', { name: 'Show', exact: true })).toHaveValue(normalized);
    }
  });

  test('bulk actions communicate selected count and synchronize select-all', async ({ page }) => {
    await openAdmin(page, { state: 'ready', tab: 'content' });
    const form = page.locator('form[data-afa-inventory-form]');
    const submit = form.locator('[data-afa-bulk-submit]');
    const status = form.locator('[data-afa-selection-status]');
    const all = form.locator('[data-afa-select-all]');
    const rows = form.locator('[data-afa-row-checkbox]:not(:disabled)');
    await expect(submit).toBeDisabled();
    await form.getByRole('combobox', { name: 'Bulk action' }).selectOption('exclude');
    await expect(submit).toBeDisabled();
    await rows.first().check();
    await expect(status).toContainText('1');
    await expect(submit).toBeEnabled();
    expect(await all.evaluate(node => node.indeterminate)).toBe(true);
    await all.check();
    const count = await rows.count();
    await expect(status).toContainText(String(count));
    for (const row of await rows.all()) { await expect(row).toBeChecked(); }
    await rows.first().uncheck();
    expect(await all.evaluate(node => node.indeterminate)).toBe(true);
    await all.check();
    await all.uncheck();
    await expect(submit).toBeDisabled();
    await expect(status).toContainText('0');
  });

  test('bulk feedback reports saved and rejected pages separately', async ({ page }) => {
    await openAdmin(page, { state: 'bulk_error', tab: 'content', afa_bulk: 'complete' });
    const notice = page.locator('.notice').first();
    await expect(notice).toContainText(/2/);
    await expect(notice).toContainText(/1/);
    await expect(notice).toContainText('Form content must stay excluded');
    await expect(notice).not.toHaveClass(/notice-success/);
  });

  test('at 320px, select-all is visible and works from the keyboard', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await openAdmin(page, { state: 'ready', tab: 'content' });
    const all = page.locator('[data-afa-select-all]');
    await expect(all).toBeVisible();
    await expect(page.getByText('Select shown pages', { exact: true })).toBeVisible();
    await all.focus();
    await expect(all).toBeFocused();
    const box = await all.boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(320);
    await page.keyboard.press('Space');
    for (const row of await page.locator('[data-afa-row-checkbox]:not(:disabled)').all()) {
      await expect(row).toBeChecked();
    }
    await expect(page.locator('[data-afa-selection-status]')).toContainText('4');
  });

  test('Site review groups the work and provides native labels and a receipt file import', async ({ page }) => {
    await openAdmin(page, { state: 'checks', tab: 'verification' });
    for (const title of ['Google destination', 'Technical evidence', 'Privacy and risk review', 'Record the completed review']) {
      await expect(page.getByRole('heading', { name: new RegExp(title) }).or(page.getByRole('group', { name: new RegExp(title) })).first()).toBeVisible();
    }
    for (const label of ['GA property ID', 'GA web-stream ID', 'Technical evidence reference', 'Legal / risk review reference', 'Acceptance receipt JSON']) {
      await expect(page.getByLabel(label, { exact: true })).toBeVisible();
    }
    await expect(page.getByLabel('Choose acceptance receipt', { exact: true })).toBeVisible();
    await expect(page.getByText(/does not.*certify HIPAA|does not.*HIPAA compliance/i).first()).toBeVisible();
  });

  test('receipt import preserves the file text and explains that saving validates it', async ({ page }) => {
    await openAdmin(page, { state: 'checks', tab: 'verification' });
    const text = '{\n  "schema": "afa-site-acceptance-v1",\n  "status": "passed"\n}\n';
    await page.locator('[data-afa-receipt-file]').setInputFiles({ name: 'receipt.json', mimeType: 'application/json', buffer: Buffer.from(text) });
    await expect(page.getByLabel('Acceptance receipt JSON', { exact: true })).toHaveValue(text);
    await expect(page.locator('[data-afa-receipt-feedback]')).toContainText(/Save|Record/);
  });

  for (const [name, contents] of [
    ['invalid JSON', '{broken'], ['array JSON', '[]'], ['null JSON', 'null'], ['string JSON', '"passed"'],
    ['oversized JSON', JSON.stringify({ filler: 'x'.repeat(65536) })],
  ]) {
    test(`${name} leaves the existing receipt intact with an actionable error`, async ({ page }) => {
      await openAdmin(page, { state: 'checks', tab: 'verification' });
      const target = page.getByLabel('Acceptance receipt JSON', { exact: true });
      await target.fill('{"keep":"existing receipt"}');
      await page.locator('[data-afa-receipt-file]').setInputFiles({ name: 'receipt.json', mimeType: 'application/json', buffer: Buffer.from(contents) });
      await expect(page.locator('[data-afa-receipt-feedback]')).toContainText(/kept|64 KiB/);
      await expect(target).toHaveValue('{"keep":"existing receipt"}');
      await expect(page.locator('[data-afa-receipt-file]')).toHaveAttribute('aria-invalid', 'true');
    });
  }

  test('unreadable receipt leaves prior input intact', async ({ page }) => {
    await openAdmin(page, { state: 'checks', tab: 'verification' });
    await page.getByLabel('Acceptance receipt JSON', { exact: true }).fill('{"keep":"prior"}');
    await page.evaluate(() => { File.prototype.text = async () => { throw new Error('Synthetic read failure'); }; });
    await page.locator('[data-afa-receipt-file]').setInputFiles({ name: 'receipt.json', mimeType: 'application/json', buffer: Buffer.from('{}') });
    await expect(page.locator('[data-afa-receipt-feedback]')).toContainText(/could not be read|paste/i);
    await expect(page.getByLabel('Acceptance receipt JSON', { exact: true })).toHaveValue('{"keep":"prior"}');
  });

  test('an earlier slow file cannot overwrite a newer import', async ({ page }) => {
    await openAdmin(page, { state: 'checks', tab: 'verification' });
    await page.evaluate(() => {
      const original = File.prototype.text;
      File.prototype.text = function () {
        if (this.name === 'first.json') {
          return new Promise(resolve => { window.finishFirstReceipt = () => resolve('{"source":"first"}'); });
        }
        return original.call(this);
      };
    });
    const input = page.locator('[data-afa-receipt-file]');
    await input.setInputFiles({ name: 'first.json', mimeType: 'application/json', buffer: Buffer.from('{}') });
    await input.setInputFiles({ name: 'second.json', mimeType: 'application/json', buffer: Buffer.from('{"source":"second"}') });
    await expect(page.getByLabel('Acceptance receipt JSON', { exact: true })).toHaveValue('{"source":"second"}');
    await page.evaluate(() => window.finishFirstReceipt());
    await expect(page.getByLabel('Acceptance receipt JSON', { exact: true })).toHaveValue('{"source":"second"}');
  });

  test('a rejected review retains entered fields and identifies the invalid receipt', async ({ page }) => {
    await openAdmin(page, { state: 'review_error', tab: 'verification' });
    const error = page.locator('#afa-review-errors');
    await expect(error).toHaveAttribute('role', 'alert');
    await expect(error).toBeFocused();
    await expect(error).toContainText('does not match this site');
    await expect(page.getByLabel('GA property ID', { exact: true })).toHaveValue('123456789');
    await expect(page.getByLabel('Technical evidence reference', { exact: true })).toHaveValue('Evidence entered before validation');
    await expect(page.getByLabel('Acceptance receipt JSON', { exact: true })).toHaveValue('{"status":"draft"}');
    await expect(page.getByLabel('Acceptance receipt JSON', { exact: true })).toHaveAttribute('aria-invalid', 'true');
    await expect(page.getByLabel('Acceptance receipt JSON', { exact: true })).toHaveAttribute('aria-describedby', /afa-error-network_receipt/);
  });

  test('missing review confirmations associate checkbox errors and keep checked entries', async ({ page }) => {
    await openAdmin(page, { state: 'checks_error', tab: 'verification' });
    await expect(page.locator('#afa-review-errors')).toBeFocused();
    const missing = page.locator('input[name="checks[enhanced_measurement_off]"]');
    await expect(missing).toHaveAttribute('aria-invalid', 'true');
    await expect(missing).toHaveAttribute('aria-describedby', /afa-error-checks/);
    const checked = page.locator('input[name="checks[signals_off]"]');
    await expect(checked).toBeChecked();
    await expect(checked).not.toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#afa-error-checks')).toContainText('Enhanced measurement review is missing');
  });

  test('expired failed-review feedback shows recovery instructions beside the current record', async ({ page }) => {
    await openAdmin(page, { state: 'review_expired', tab: 'verification', afa_review: 'failed' });
    const summary = page.locator('#afa-review-errors');
    await expect(summary.getByRole('heading', { name: 'Review was not saved', exact: true })).toBeVisible();
    await expect(summary).toContainText(/expired|unavailable/i);
    await expect(summary).toContainText(/import|enter.*again/i);
    await expect(page.locator('.afa-page-summary').first()).toContainText(/Current/);
  });

  test('failed invalidation identifies that action without presenting a failed save', async ({ page }) => {
    await openAdmin(page, { state: 'clear_error', tab: 'verification', afa_review: 'failed' });
    const summary = page.locator('#afa-review-errors');
    await expect(summary.getByRole('heading', { name: 'Review could not be invalidated', exact: true })).toBeVisible();
    await expect(summary).toContainText('The stored review could not be removed');
    await expect(summary).not.toContainText('Review was not saved');
    await expect(page.locator('.afa-page-summary').first()).toContainText(/Current/);
  });

  test('consent preview updates as plain text and restores defaults for blank overrides', async ({ page }) => {
    await openAdmin(page, { state: 'checks', tab: 'experience' });
    const preview = page.locator('[data-afa-prompt-preview]');
    await page.getByLabel('Site name', { exact: true }).fill('Practice $&');
    await expect(preview.locator('[data-afa-preview-description]')).toContainText('Practice $&');
    await page.getByLabel('Prompt description (optional)', { exact: true }).fill('<img src=x onerror=alert(1)>Optional analytics');
    await expect(preview.locator('[data-afa-preview-description]')).toHaveText('<img src=x onerror=alert(1)>Optional analytics');
    await expect(preview.locator('img')).toHaveCount(0);
    await page.getByLabel('Accept button text', { exact: true }).fill('Yes, allow');
    await page.getByLabel('Decline button text', { exact: true }).fill('No thanks');
    await expect(preview.locator('[data-afa-preview-grant]')).toHaveText('Yes, allow');
    await expect(preview.locator('[data-afa-preview-deny]')).toHaveText('No thanks');
    await page.getByLabel('Prompt description (optional)', { exact: true }).fill('   ');
    await page.getByLabel('Site name', { exact: true }).fill('');
    await page.getByLabel('Accept button text', { exact: true }).fill('');
    await page.getByLabel('Decline button text', { exact: true }).fill('');
    await expect(preview.locator('[data-afa-preview-description]')).toContainText('Example Practice uses optional Google Analytics');
    await expect(preview.locator('[data-afa-preview-grant]')).toHaveText('Allow analytics');
    await expect(preview.locator('[data-afa-preview-deny]')).toHaveText('Continue without analytics');
  });

  test('tabs and the next task are reachable by keyboard', async ({ page }) => {
    await openAdmin(page);
    const setup = page.getByRole('link', { name: 'Setup', exact: true });
    await setup.focus();
    await expect(setup).toBeFocused();
    for (const label of ['Pages', 'Consent prompt', 'Site checks', 'Site review']) {
      await page.keyboard.press('Tab');
      await expect(page.getByRole('link', { name: label, exact: true })).toBeFocused();
    }
    const next = page.locator('[data-afa-next-task="config"]').getByRole('link', { name: 'Add analytics details', exact: true });
    await next.focus();
    await expect(next).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/tab=overview/);
  });
});

test.describe('Admin progressive enhancement', () => {
  test.use({ javaScriptEnabled: false });

  test('without JavaScript, Pages retains native server forms and submit controls', async ({ page }) => {
    const submissions = await openAdmin(page, { tab: 'content' });
    const form = page.locator('form[data-afa-inventory-form]');
    await expect(form.locator('[data-afa-select-all]')).not.toBeVisible();
    await form.getByRole('combobox', { name: 'Bulk action' }).selectOption('exclude');
    await form.locator('[data-afa-row-checkbox]').first().check();
    await expect(form.locator('[data-afa-bulk-submit]')).toBeEnabled();
    await form.locator('[data-afa-bulk-submit]').click();
    await expect(page.getByText('Submission captured')).toBeVisible();
    expect(submissions[0].body).toContain('bulk_operation=exclude');
    expect(submissions[0].body).toContain('content_ids%5B%5D=7');
  });

  test('without JavaScript, Site review has a visible JSON fallback and working native validation', async ({ page }) => {
    const submissions = await openAdmin(page, { state: 'checks', tab: 'verification' });
    await expect(page.getByLabel('Acceptance receipt JSON', { exact: true })).toBeVisible();
    await expect(page.locator('[data-afa-receipt-file]')).not.toBeVisible();
    const submit = page.getByRole('button', { name: 'Record completed site review', exact: true });
    await submit.click();
    expect(submissions).toHaveLength(0);
    await page.getByLabel('GA property ID', { exact: true }).fill('123456789');
    await page.getByLabel('GA web-stream ID', { exact: true }).fill('987654321');
    await page.getByLabel('Technical evidence reference', { exact: true }).fill('Evidence folder');
    await page.getByLabel('Legal / risk review reference', { exact: true }).fill('Risk review');
    await page.getByLabel('Acceptance receipt JSON', { exact: true }).fill('{"status":"passed"}');
    const form = submit.locator('xpath=ancestor::form');
    for (const checkbox of await form.getByRole('checkbox').all()) { await checkbox.check(); }
    await submit.click();
    await expect(page.getByText('Submission captured')).toBeVisible();
    expect(submissions[0].body).toContain('network_receipt=');
  });
});

for (const width of [320, 768, 1280]) {
  for (const tab of ['overview', 'content', 'experience', 'diagnostics', 'verification']) {
    test(`${tab} is usable at ${width}px with no serious accessibility errors`, async ({ page }) => {
      await page.setViewportSize({ width, height: 900 });
      await openAdmin(page, { state: tab === 'overview' ? 'first' : 'checks', tab });
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'The page must not overflow horizontally').toBe(true);
      const audit = await new AxeBuilder({ page }).include('.afa-admin').analyze();
      expect(audit.violations.filter(item => ['serious', 'critical'].includes(item.impact))).toEqual([]);
    });
  }
}

test('save screenshots from the real PHP renderer for visual review', async ({ page }) => {
  await fs.mkdir(screenshotsDir, { recursive: true });
  for (const [name, width, tab, state] of [
    ['setup-first-1280', 1280, 'overview', 'first'],
    ['setup-ready-1280', 1280, 'overview', 'ready'],
    ['pages-first-1280', 1280, 'content', 'first'],
    ['pages-first-390', 390, 'content', 'first'],
    ['site-review-1280', 1280, 'verification', 'checks'],
    ['site-review-768', 768, 'verification', 'checks'],
  ]) {
    await page.setViewportSize({ width, height: 960 });
    await page.unroute('https://admin.test/**');
    await openAdmin(page, { tab, state });
    await page.screenshot({ path: path.join(screenshotsDir, `${name}.png`), fullPage: true });
  }
});
