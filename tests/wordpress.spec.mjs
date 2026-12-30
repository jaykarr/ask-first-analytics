/**
 * Owner and visitor journeys on a real WordPress. Create the site first with
 * tests/wordpress/install.sh, start it, then set AFA_WP_DIR and AFA_WP_URL.
 */
import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect } from 'playwright/test';
import AxeBuilder from '@axe-core/playwright';

const directory = process.env.AFA_WP_DIR || '';
const base = (process.env.AFA_WP_URL || 'http://localhost:8099').replace(/\/$/, '');
const shots = process.env.AFA_SCREENSHOTS || '';
const here = path.dirname(fileURLToPath(import.meta.url));
const admin = (tab = '', extra = '') => `${base}/wp-admin/options-general.php?page=ask-first-analytics${tab ? `&tab=${tab}` : ''}${extra}`;

test.skip(!directory, 'Set AFA_WP_DIR to a site made by tests/wordpress/install.sh.');
test.describe.configure({ mode: 'default' });

/** Runs PHP inside the site. The current user is the administrator. */
function wp(code) {
  const output = execFileSync('php', ['-d', 'display_errors=stderr', path.join(here, 'wordpress/run.php'), directory],
    { input: code, encoding: 'utf8', stdio: ['pipe', 'pipe', 'inherit'] });
  return JSON.parse(output.slice(output.lastIndexOf('\n') + 1));
}

const debugLog = path.join(directory || '', 'wp-content/debug.log');
const readLog = () => fs.readFile(debugLog, 'utf8').catch(() => '');
let logBefore = '';
test.beforeAll(async () => { logBefore ||= await readLog(); });

const ids = directory ? wp('return $ids;') : {};
let cookies = [];

function reset() {
  wp(`global $wpdb;
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ask_first_analytics%' OR option_name IN ('afa_test_head', 'afa_test_footer', 'afa_test_mail', 'afa_test_delay') OR option_name LIKE '%_transient_%afa_%' OR option_name LIKE '%_transient_%ask_first%'");
    $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '_ask_first_analytics%'");
    wp_clear_scheduled_hook('ask_first_analytics_daily_check'); wp_clear_scheduled_hook('ask_first_analytics_check_step');
    return true;`);
}

/** A site that finished setup, without clicking through it again. */
function configure(settings = {}, pages = ['home', 'about', 'couples', 'approach', 'fees', 'privacy']) {
  reset();
  return wp(`$settings = json_decode('${JSON.stringify({ measurement_id: 'G-TEST12345', appearance: 'neutral', ...settings })}', true);
    update_option('ask_first_analytics_settings', Ask_First_Analytics_Settings::sanitize($settings));
    Ask_First_Analytics_Site_Check::run_now();
    foreach (json_decode('${JSON.stringify(pages)}') as $slug) {
      $item = Ask_First_Analytics_Content_Inventory::item(get_post($ids[$slug]), Ask_First_Analytics_Settings::get_stored_settings());
      Ask_First_Analytics_Healthcare::approve_post($ids[$slug], $item['seen']);
    }
    Ask_First_Analytics_Site_Check::run_now();
    $effective = Ask_First_Analytics_Settings::get_effective_settings();
    Ask_First_Analytics_Site_Check::update_status(['owner_check' => ['passed' => true, 'generation' => 1, 'checked_at' => time(),
      'context' => Ask_First_Analytics_Site_Check::context($effective), 'results' => []]]);
    update_option('ask_first_analytics_settings', Ask_First_Analytics_Settings::sanitize(['enabled' => '1']));
    return Ask_First_Analytics_Diagnostics::configuration_report()['blockers'];`);
}

/** Serves a stand-in for Google that reports what it was asked to record. */
async function mockGoogle(context, { block = false, surrogate = false, events = [], advertising = false } = {}) {
  const hits = [];
  const other = [];
  await context.route(url => url.hostname !== new URL(base).hostname, async route => {
    const url = new URL(route.request().url());
    if (/^(www|region1)\.google-analytics\.com$/.test(url.hostname)) {
      hits.push(Object.fromEntries(url.searchParams));
      return route.fulfill({ status: 204, body: '' });
    }
    if (url.hostname === 'www.googletagmanager.com' && surrogate) {
      return route.fulfill({ contentType: 'text/javascript', body: '' });
    }
    if (url.hostname === 'www.googletagmanager.com' && !block) {
      return route.fulfill({
        contentType: 'text/javascript',
        body: `(() => {
          if (window['ga-disable-' + ${JSON.stringify(url.searchParams.get('id'))}]) return;
          const send = (name, page) => fetch('https://www.google-analytics.com/g/collect?' + new URLSearchParams({
            v: '2', tid: ${JSON.stringify(url.searchParams.get('id'))}, en: name, dl: page.page_location, dt: page.page_title, dr: page.page_referrer
          }), { method: 'POST', mode: 'no-cors', keepalive: true });
          for (const entry of dataLayer.map(item => Array.from(item))) if (entry[0] === 'event') {
            send(entry[1], entry[2]);
            for (const extra of ${JSON.stringify(events)}) send(extra, entry[2]);
          }
          document.cookie = '_ga=GA1.1.1; path=/';
          ${advertising ? "new Image().src = 'https://googleads.g.doubleclick.net/pagead/viewthroughconversion/1';" : ''}
        })();`
      });
    }
    other.push(url.hostname);
    return route.abort();
  });
  return { hits, other };
}

async function signIn(context) {
  if (cookies.length === 0) {
    const page = await context.newPage();
    await page.goto(`${base}/wp-login.php`);
    // The login page moves the focus shortly after loading, which can disturb the fields.
    await page.waitForTimeout(400);
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'admin');
    await Promise.all([page.waitForURL(/wp-admin/, { waitUntil: 'commit' }), page.click('#wp-submit')]);
    cookies = await context.cookies();
    await page.close();
  }
  await context.addCookies(cookies);
}

async function shot(page, name) {
  if (shots) {
    await fs.mkdir(shots, { recursive: true });
    await page.screenshot({ path: path.join(shots, `${name}.png`), fullPage: true });
  }
}

const settle = page => page.waitForTimeout(700);
const allow = page => page.getByRole('button', { name: 'Allow analytics' }).click();
const effective = page => page.evaluate(() => window.AskFirstAnalytics.getEffectiveState());

test.describe('Owner', () => {
  test.beforeEach(async ({ context, page }) => {
    await signIn(context);
    page.on('dialog', dialog => dialog.accept());
  });

  test('guided setup goes from a new installation to counting visits', async ({ context, page }) => {
    test.setTimeout(150000);
    reset();
    const google = await mockGoogle(context);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));

    await page.goto(admin());
    await shot(page, 'setup-1-connect');
    await page.getByLabel('Measurement ID').fill('g-test12345');
    await page.getByRole('button', { name: 'Save and continue' }).click();

    await expect(page.locator('[aria-current="step"]')).toContainText('Match your site');
    await expect(page.locator('[data-afa-contrast]')).toContainText('enough contrast', { timeout: 20000 });
    await settle(page);
    await shot(page, 'setup-2-match');
    await page.getByRole('button', { name: 'Save and continue' }).click();

    await expect(page.locator('[data-afa-group="ready"]')).toBeVisible({ timeout: 60000 });
    await shot(page, 'setup-3-pages');
    const group = name => page.locator(`[data-afa-group="${name}"]`);
    await expect(group('ready')).toContainText('Our Approach to Accountability');
    await expect(group('ready')).toContainText('Couples Therapy');
    await expect(group('look')).toContainText('The page links to SimplePractice.');
    await expect(group('look')).toContainText('ADHD Assessment');
    await expect(group('off')).toContainText('Free Consultation');
    await expect(group('off')).toContainText('has a form that asks for personal details');
    await group('ready').getByLabel('Select all').check();
    await group('ready').getByRole('button', { name: 'Include the pages I reviewed' }).click();
    await expect(page.locator('.notice-success')).toContainText('selected pages updated');
    await expect(group('included')).toContainText(`“Public page ${ids.about}” in Google Analytics.`);
    await page.getByRole('link', { name: 'Continue', exact: true }).click();

    await expect(page.getByRole('button', { name: 'Turn on' })).toBeDisabled();
    await page.getByRole('button', { name: 'Run the browser check' }).click();
    await expect(page.locator('.afa-results')).toBeVisible({ timeout: 90000 });
    await shot(page, 'setup-4-check');
    expect(await page.locator('.afa-results__fail').allTextContents()).toEqual([]);
    await expect(page.locator('.afa-results__pass')).toHaveCount(6);
    await page.getByRole('button', { name: 'Turn on' }).click();

    await expect(page.locator('.afa-admin__header .afa-pill')).toHaveText('On');
    await shot(page, 'status-on');
    expect(errors).toEqual([]);
    expect(google.hits.length).toBeGreaterThan(0);
    for (const hit of google.hits) {
      expect(hit.dl).toMatch(/\/analytics\/page-\d+\/$/);
      expect(hit.dt).toMatch(/^Public page \d+$/);
      expect(hit.dr).toBe('');
    }
    expect(await page.evaluate(() => Object.keys(localStorage).filter(key => key.startsWith('ask_first')))).toEqual([]);
  });

  for (const [name, options, message] of [
    ['a blocked Google tag', { block: true }, 'Google Analytics did not load'],
    ['a tag replaced by an ad blocker', { surrogate: true }, 'loaded, but no visit was seen'],
    ['Enhanced measurement left on', { events: ['scroll'] }, 'Turn off Enhanced measurement'],
    ['advertising features left on', { advertising: true }, 'Google Ads was also contacted']
  ]) {
    test(`the browser check reports ${name}`, async ({ context, page }) => {
      configure();
      await mockGoogle(context, options);
      await page.goto(admin('status'));
      await page.getByRole('button', { name: 'Run it again' }).click();
      await expect(page.locator('.afa-results__fail').first()).toBeVisible({ timeout: 90000 });
      await expect(page.locator('.afa-results')).toContainText(message);
      await expect(page.locator('.afa-admin__header .afa-pill')).toHaveText('Paused');
    });
  }

  for (const [name, setup, message] of [
    ['a script delayed by a speed plugin', `update_option('afa_test_delay', '1');`, 'The banner did not start on your page.'],
    ['a form added after loading', `update_option('afa_test_footer', '<script>setTimeout(() => document.body.insertAdjacentHTML("beforeend", "<form><textarea></textarea></form>"), 300)</script>');`, 'a form, booking tool or portal appeared'],
    ['an event from another script', `update_option('afa_test_footer', '<script>setInterval(() => window.gtag && window.gtag("event", "x"), 200)</script>');`, 'tried to send its own event']
  ]) {
    test(`the browser check names ${name}`, async ({ context, page }) => {
      configure();
      await mockGoogle(context);
      wp(`${setup} return true;`);
      await page.goto(admin('status'));
      await page.getByRole('button', { name: 'Run it again' }).click();
      await expect(page.locator('.afa-results__fail').first()).toContainText(message, { timeout: 90000 });
      await expect(page.locator('.afa-results')).not.toContainText('ad blocker');
    });
  }

  test('the way back after an update from an older version is one numbered path', async ({ context, page }) => {
    test.setTimeout(120000);
    await mockGoogle(context);
    // Switched on in an older version: no included pages and no checks.
    reset();
    wp(`$settings = Ask_First_Analytics_Settings::sanitize(['measurement_id' => 'G-TEST12345', 'appearance' => 'neutral']);
      update_option('ask_first_analytics_settings', ['enabled' => true, 'setup_finished' => true] + $settings); return true;`);
    const step = page.locator('.afa-path__step.is-current');
    await page.goto(admin('status'));
    await expect(page.locator('.afa-path__step')).toHaveCount(4);
    await expect(step).toContainText('Include the pages you have reviewed', { timeout: 60000 });
    await expect(page.locator('.afa-path__step.is-done')).toHaveCount(2);
    await shot(page, 'path-pages');

    await page.goto(`${base}/wp-admin/index.php`);
    const notice = page.locator('.notice-warning', { hasText: 'Ask First Analytics' });
    await expect(notice).toContainText('Step 3 of 4: Include the pages you have reviewed.');
    await notice.getByRole('link', { name: 'Do this now' }).click();
    await expect(page.locator('.afa-path-reminder')).toContainText('tick the ones you reviewed');
    await page.locator('[data-afa-group="ready"]').getByLabel('Select all').check();
    await page.locator('[data-afa-group="ready"]').getByRole('button', { name: 'Include the pages I reviewed' }).click();
    await expect(page.locator('.afa-path-reminder')).toContainText('Step 4 of 4: Run the browser check.');
    await shot(page, 'path-reminder');

    await page.goto(`${base}/wp-admin/index.php`);
    await expect(notice).toContainText('Step 4 of 4: Run the browser check.');
    await notice.getByRole('link', { name: 'Do this now' }).click();
    await expect(step).toContainText('turn off any ad blocker');
    await expect(page.locator('[data-afa-browser-check]')).toHaveCount(1);
    await shot(page, 'path-browser');
    await step.getByRole('button', { name: 'Run the browser check' }).click();
    await expect(page.locator('.afa-admin__header .afa-pill')).toHaveText('On', { timeout: 90000 });
    await expect(page.locator('.afa-path')).toHaveCount(0);
  });

  test('a problem found later reopens its own step', async ({ page }) => {
    configure();
    wp(`update_option('afa_test_head', '<script>!function(){}();fbq("init","123");</script>'); Ask_First_Analytics_Site_Check::run_now(); return true;`);
    await page.goto(admin('status'));
    const step = page.locator('.afa-path__step.is-current');
    await expect(step).toContainText('Meta Pixel code was found');
    await expect(step.getByRole('button', { name: 'Check my pages now' })).toBeVisible();
    await expect(page.locator('[data-afa-page-check]')).toHaveCount(1);
    await expect(page.locator('.afa-path__step.is-done')).toHaveCount(3);
    await shot(page, 'path-problem');
  });

  test('a tracker added elsewhere pauses analytics, explains itself and recovers', async ({ context, page }) => {
    expect(configure()).toEqual([]);
    wp(`update_option('afa_test_head', '<script>!function(){}();fbq("init","123");</script>');
      do_action('activated_plugin', 'x/x.php', false); return true;`);
    expect(wp('return Ask_First_Analytics_Site_Check::status()["pending_since"] > 0 && (bool) wp_next_scheduled("ask_first_analytics_check_step");')).toBe(true);
    wp('do_action("ask_first_analytics_check_step"); return true;');
    await page.goto(admin('status'));
    await expect(page.locator('.afa-admin__header .afa-pill')).toHaveText('Paused');
    await expect(page.locator('.afa-admin')).toContainText('Meta Pixel code was found');
    await shot(page, 'status-paused');
    await page.goto(`${base}/wp-admin/index.php`);
    await expect(page.locator('.notice-warning')).toContainText('Analytics is paused.');
    const mail = wp('return get_option("afa_test_mail");');
    expect(mail).toHaveLength(1);
    expect(mail[0][0]).toBe('[River Oak Therapy] Analytics is paused');
    wp(`do_action('ask_first_analytics_daily_check'); return true;`);
    expect(wp('return count(get_option("afa_test_mail"));')).toBe(1);

    wp(`delete_option('afa_test_head'); Ask_First_Analytics_Site_Check::run_now(); return true;`);
    await page.goto(admin('status'));
    await expect(page.locator('.afa-admin__header .afa-pill')).toHaveText('On');
  });

  test('Site Kit consent mode is accepted, and a real Site Kit tag is named with its fix', async ({ page }) => {
    const consent = `<script id="google_gtagjs-js-consent-mode-data-layer">window.dataLayer = window.dataLayer || [];function gtag(){dataLayer.push(arguments);}
      gtag('consent', 'default', {"analytics_storage":"denied","region":["AT","GB"],"wait_for_update":500});</script>`;
    const head = html => wp(`update_option('afa_test_head', base64_decode('${Buffer.from(html).toString('base64')}')); Ask_First_Analytics_Site_Check::run_now(); return true;`);
    expect(configure()).toEqual([]);
    head(consent);
    await page.goto(admin('status'));
    await expect(page.locator('.afa-admin__header .afa-pill')).toHaveText('On');

    head(`${consent}<!-- Google Analytics snippet added by Site Kit --><script async src="https://www.googletagmanager.com/gtag/js?id=G-OTHER1"></script>`);
    await page.goto(admin('status'));
    await expect(page.locator('.afa-admin__header .afa-pill')).toHaveText('Paused');
    await expect(page.locator('.afa-admin')).toContainText('The code starts with “https://www.googletagmanager.com/gtag/js?id=G-OTHER1”.');
    await expect(page.locator('.afa-admin')).toContainText('turn off “Place Google Analytics code”');
    await shot(page, 'status-named-source');

    head('<script>gtag("config", "G-OTHER2")</script>');
    await page.goto(admin('status'));
    await expect(page.locator('.afa-admin')).toContainText('It is on every page');
  });

  test('something on every page is answered once', async ({ page }) => {
    reset();
    wp(`update_option('afa_test_footer', '<a href="https://example.clientsecure.me/">Client portal</a>');
      update_option('ask_first_analytics_settings', Ask_First_Analytics_Settings::sanitize(['measurement_id' => 'G-TEST12345', 'appearance' => 'neutral']));
      Ask_First_Analytics_Site_Check::run_now(); return true;`);
    await page.goto(admin('pages'));
    await expect(page.locator('.afa-callout')).toContainText('The page links to SimplePractice.');
    await shot(page, 'pages-site-wide');
    await page.getByRole('button', { name: 'I looked: this is fine on every page' }).click();
    await expect(page.locator('.afa-callout')).toHaveCount(0);
    const about = page.locator('[data-afa-group="ready"] li', { hasText: 'About' }).first();
    await about.getByRole('checkbox').check();
    await page.locator('[data-afa-group="ready"]').getByRole('button', { name: 'Include the pages I reviewed' }).click();
    await expect(page.locator('[data-afa-group="included"]')).toContainText('About');
  });

  test('an edited page is flagged, and one that gains a form says it stopped', async ({ page }) => {
    configure();
    wp(`wp_update_post(['ID' => $ids['about'], 'post_content' => '<!-- wp:paragraph --><p>New words ${Date.now()}.</p><!-- /wp:paragraph -->']); return true;`);
    await page.goto(`${base}/wp-admin/index.php`);
    const notice = page.locator('.notice', { hasText: 'Ask First Analytics:' });
    await expect(notice).toContainText('1 page changed since you included it: About. It still counts visits');
    await shot(page, 'dashboard-flag');
    await page.goto(admin('status'));
    await expect(page.locator('.afa-admin')).toContainText('1 of them changed. It still counts visits');
    await page.goto(admin('pages'));
    const changed = page.locator('[data-afa-group="changed"]');
    await expect(changed).toContainText('About');
    await expect(changed).toContainText('The page was edited.');
    await shot(page, 'pages');
    await changed.getByRole('checkbox', { name: 'About' }).check();
    await changed.getByRole('button', { name: 'I looked: these are fine' }).click();
    await expect(changed).toHaveCount(0);
    await expect(page.locator('[data-afa-group="included"]')).toContainText('About');

    wp(`kses_remove_filters(); wp_update_post(['ID' => $ids['about'], 'post_content' => '<!-- wp:html --><form><textarea name="m"></textarea></form><!-- /wp:html -->']); return true;`);
    await page.goto(`${base}/wp-admin/index.php`);
    await expect(notice).toContainText('1 page stopped counting visits because of something found on it, such as a form: About.');
    await page.goto(admin('pages'));
    await expect(page.locator('[data-afa-group="off"]')).toContainText('The page has a form that asks for personal details.');
    wp(`wp_update_post(['ID' => $ids['about'], 'post_content' => '<!-- wp:paragraph --><p>Our approach.</p><!-- /wp:paragraph --><!-- wp:heading --><h2 id="team">Team</h2><!-- /wp:heading -->']); return true;`);
  });

  test('the conservative switch leaves out service pages and can be corrected per page', async ({ page }) => {
    configure();
    await page.goto(admin('pages'));
    const toggle = page.getByRole('switch', { name: 'Leave out service and condition pages' });
    await expect(toggle).not.toBeChecked();
    await Promise.all([page.waitForURL(/settings-updated/), toggle.check()]);
    await expect(toggle).toBeChecked();
    const off = page.locator('[data-afa-group="off"]');
    const included = page.locator('[data-afa-group="included"]');
    await expect(off).toContainText('Couples Therapy');
    await expect(included).toContainText('Fees and Insurance');
    await expect(included).toContainText('Home');
    await shot(page, 'pages-conservative');
    await off.getByRole('checkbox', { name: 'Couples Therapy' }).check();
    await off.getByRole('button', { name: 'This is not about a service' }).click();
    await expect(included).toContainText('Couples Therapy');
    await included.getByRole('checkbox', { name: 'Fees and Insurance' }).check();
    await included.getByRole('button', { name: 'This is about a service' }).click();
    await expect(off).toContainText('Fees and Insurance');
  });

  test('neutral names from Google Analytics lead back to the real page', async ({ page }) => {
    configure();
    wp(`wp_update_post(['ID' => $ids['assessment'], 'post_title' => '=HYPERLINK("x")']); return true;`);
    await page.goto(admin('pages'));
    await page.getByLabel('Search pages').fill(`Public page ${ids.couples}`);
    await page.getByRole('button', { name: 'Filter' }).click();
    await expect(page.locator('.afa-list__row')).toHaveCount(1);
    await expect(page.locator('.afa-list__row')).toContainText('Couples Therapy');
    await page.goto(admin('pages'));
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: /CSV/ }).click()]);
    const csv = await fs.readFile(await download.path(), 'utf8');
    expect(csv).toContain(`"Public page ${ids.couples}","Couples Therapy",${base}/couples/,Yes`);
    expect(csv).toContain(`"'=HYPERLINK`);
    expect(csv).toContain(`"Public page ${ids.contact}",Contact,${base}/contact/,No`);
    wp(`wp_update_post(['ID' => $ids['assessment'], 'post_title' => 'ADHD Assessment']); return true;`);
  });

  test('the banner preview follows the owner’s choices and saves readable colors', async ({ page }) => {
    configure();
    await page.goto(admin('appearance'));
    const prompt = page.frameLocator('.afa-preview__stage iframe').locator('.ask-first-analytics-prompt');
    await expect(prompt).toBeVisible({ timeout: 20000 });
    await expect(page.frameLocator('.afa-preview__stage iframe').locator('#wpadminbar')).toHaveCount(0);
    await page.getByRole('radio', { name: 'Custom' }).check();
    await page.locator('[data-afa-color="surface"]').fill('#203040');
    await expect(prompt).toHaveCSS('background-color', 'rgb(32, 48, 64)');
    await page.getByText('Edit wording').click();
    await page.getByLabel('Message').fill('<img src=x onerror=alert(1)>Optional');
    await expect(prompt.locator('[data-afa-part="description"]')).toHaveText('<img src=x onerror=alert(1)>Optional');
    await expect(prompt.locator('img')).toHaveCount(0);
    await page.getByRole('button', { name: 'Phone' }).click();
    await settle(page);
    await shot(page, 'appearance-phone');
    await page.getByLabel('Message').fill('');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.waitForURL(/settings-updated/);
    expect(wp(`$t = Ask_First_Analytics_Settings::get_stored_settings()['appearance_tokens'];
      return min(Ask_First_Analytics_Appearance::contrast($t['text'], $t['surface']), Ask_First_Analytics_Appearance::contrast($t['link'], $t['surface']));`)).toBeGreaterThanOrEqual(4.5);
  });

  test('fonts, corners, dark mode, pop-up, icon and motion look the same saved as in the preview', async ({ page, browser }) => {
    test.setTimeout(90000);
    configure({ appearance: 'match' });
    const look = target => target.evaluate(node => {
      const button = getComputedStyle(node.querySelector('[data-afa-action="grant"]'));
      const style = getComputedStyle(node);
      const title = getComputedStyle(node.querySelector('[data-afa-part="title"]'));
      const link = getComputedStyle(node.querySelector('[data-afa-part="policy"]'));
      return [style.color, style.backgroundColor, style.borderColor, style.borderRadius, style.boxShadow, style.fontFamily, style.fontSize, style.colorScheme, style.width,
        title.fontFamily, title.fontSize, link.color, button.color, button.backgroundColor, button.borderRadius, button.fontSize, node.querySelectorAll('[data-afa-part="media"]').length];
    });
    const frame = page.frameLocator('.afa-preview__stage iframe');
    const preview = frame.locator('.ask-first-analytics-prompt');
    const visit = async colorScheme => {
      const visitor = await browser.newContext({ viewport: { width: 1280, height: 860 }, colorScheme });
      await mockGoogle(visitor);
      const visited = await visitor.newPage();
      await visited.goto(`${base}/about/`);
      const prompt = visited.locator('.ask-first-analytics-prompt');
      await expect(prompt).toBeVisible();
      const result = await look(prompt);
      const tag = await prompt.evaluate(node => node.tagName);
      await visited.goto(`${base}/contact/`);
      const elsewhere = await prompt.evaluate(node => node.tagName);
      await visitor.close();
      return { result, tag, elsewhere };
    };
    const save = async () => {
      await page.getByRole('button', { name: 'Save', exact: true }).click();
      await page.waitForURL(/settings-updated/);
      await expect(preview).toBeVisible({ timeout: 20000 });
    };

    await page.goto(admin('appearance'));
    await expect(preview).toBeVisible({ timeout: 20000 });
    await expect(page.locator('[data-afa-value="text-size"]')).toContainText('From my site');
    await save();
    expect((await visit('light')).result).toEqual(await look(preview));

    await page.getByRole('radio', { name: 'Centered pop-up' }).check();
    await page.getByRole('radio', { name: 'Follow the visitor’s device' }).check();
    await page.getByRole('radio', { name: 'Shield' }).check();
    await page.getByRole('radio', { name: 'Slide in' }).check();
    await page.getByLabel('Font', { exact: true }).selectOption('system');
    await page.getByLabel('Shadow', { exact: true }).selectOption('strong');
    await page.getByLabel('Banner size').selectOption('large');
    await page.getByLabel('Panel corners', { exact: true }).fill('12');
    await page.getByLabel('Text size', { exact: true }).fill('17');
    await save();
    await expect(page.locator('[data-afa-value="text-size"]')).toHaveText('17 px');
    expect((await visit('light')).result).toEqual(await look(preview));
    await page.locator('[data-afa-night="1"]').click();
    const night = await visit('dark');
    expect(night.result).toEqual(await look(preview));
    // A pop-up never stands in front of a page where analytics is always off.
    expect([night.tag, night.elsewhere]).toEqual(['DIALOG', 'SECTION']);
    await shot(page, 'appearance-popup');

    await page.getByRole('button', { name: 'Text size: use my site’s' }).click();
    await expect(page.locator('[data-afa-value="text-size"]')).toContainText('From my site');
    await page.getByRole('radio', { name: 'Neutral' }).check();
    await page.getByRole('radio', { name: 'Dark', exact: true }).check();
    await save();
    expect((await visit('light')).result).toEqual(await look(preview));
  });

  test('analytics cannot be switched on before its requirements are met', async ({ page }) => {
    reset();
    wp(`update_option('ask_first_analytics_settings', Ask_First_Analytics_Settings::sanitize(['measurement_id' => 'G-TEST12345', 'appearance' => 'neutral', 'enabled' => '1'])); return true;`);
    expect(wp('return Ask_First_Analytics_Settings::get_stored_settings()["enabled"];')).toBe(false);
    await page.goto(admin('status'));
    await expect(page.locator('.afa-admin__header .afa-pill')).toHaveText('Off');
  });

  test('checks and page decisions refuse visitors, forged requests and other roles', async ({ context, page, browser }) => {
    configure();
    const visitor = await browser.newContext();
    for (const action of ['check_step', 'owner_check_start', 'owner_check_save']) {
      const anonymous = await visitor.request.post(`${base}/wp-admin/admin-ajax.php`, { form: { action: `ask_first_analytics_${action}` } });
      expect(await anonymous.text()).toBe('0');
      const forged = await context.request.post(`${base}/wp-admin/admin-ajax.php`, { form: { action: `ask_first_analytics_${action}`, _ajax_nonce: 'wrong' } });
      expect(forged.status()).toBe(403);
    }
    for (const action of ['bulk_content', 'confirm_site_wide', 'page_key', 'record_verification', 'export_verification', 'clear_verification', 'reset_consent']) {
      const forged = await context.request.post(`${base}/wp-admin/admin-post.php`, { form: { action: `ask_first_analytics_${action}` } });
      expect(forged.status(), action).toBe(403);
    }
    wp(`if (! get_user_by('login', 'editor')) { wp_create_user('editor', 'editor', 'editor@example.test'); get_user_by('login', 'editor')->set_role('editor'); } return true;`);
    const editorPage = await visitor.newPage();
    await editorPage.goto(`${base}/wp-login.php`);
    // The login page moves the focus shortly after loading, which can disturb the fields.
    await editorPage.waitForTimeout(400);
    await editorPage.fill('#user_login', 'editor');
    await editorPage.fill('#user_pass', 'editor');
    await Promise.all([editorPage.waitForURL(/wp-admin/, { waitUntil: 'commit' }), editorPage.click('#wp-submit')]);
    expect((await editorPage.goto(admin('pages'))).status()).toBe(403);
    await visitor.close();
  });

  test('receipt import keeps existing text when a file is not usable', async ({ page }) => {
    configure();
    await page.goto(admin('advanced'));
    await page.getByText(/^Record:/).click();
    const target = page.getByLabel('Acceptance receipt JSON', { exact: true });
    const input = page.locator('[data-afa-receipt-file]');
    const json = (name, text) => ({ name, mimeType: 'application/json', buffer: Buffer.from(text) });
    await input.setInputFiles(json('receipt.json', '{"status":"passed"}'));
    await expect(target).toHaveValue('{"status":"passed"}');
    await target.fill('{"keep":true}');
    for (const text of ['{broken', '[]', `{"a":"${'x'.repeat(65536)}"}`]) {
      await input.setInputFiles(json('receipt.json', text));
      await expect(input).toHaveAttribute('aria-invalid', 'true');
      await expect(target).toHaveValue('{"keep":true}');
    }
    await page.evaluate(() => {
      const original = File.prototype.text;
      File.prototype.text = function () {
        return this.name === 'first.json' ? new Promise(resolve => { window.finishFirst = () => resolve('{"source":"first"}'); }) : original.call(this);
      };
    });
    await input.setInputFiles(json('first.json', '{}'));
    await input.setInputFiles(json('second.json', '{"source":"second"}'));
    await expect(target).toHaveValue('{"source":"second"}');
    await page.evaluate(() => window.finishFirst());
    await expect(target).toHaveValue('{"source":"second"}');
  });

  test('a rejected developer record keeps its entries and points at the problem', async ({ page }) => {
    configure();
    await page.goto(admin('advanced'));
    await page.getByText(/^Record:/).click();
    await page.getByLabel('GA property ID', { exact: true }).fill('123456789');
    await page.getByLabel('GA web-stream ID', { exact: true }).fill('987654321');
    await page.getByLabel('Technical evidence reference', { exact: true }).fill('Evidence folder');
    await page.getByLabel('Legal / risk review reference', { exact: true }).fill('Risk review');
    await page.getByLabel('Acceptance receipt JSON', { exact: true }).fill('{"status":"passed"}');
    for (const box of await page.locator('input[name^="checks["]').all()) { await box.check(); }
    await page.getByRole('button', { name: 'Save the record' }).click();
    const error = page.locator('#afa-review-errors');
    await expect(error).toBeFocused();
    await expect(error).toContainText('must match this plugin version');
    await expect(page.getByLabel('GA property ID', { exact: true })).toHaveValue('123456789');
    await expect(page.getByLabel('Acceptance receipt JSON', { exact: true })).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('.afa-admin__header .afa-pill')).toHaveText('On');
  });

  test('page decisions work without JavaScript', async ({ browser }) => {
    configure();
    const context = await browser.newContext({ javaScriptEnabled: false, reducedMotion: 'reduce' });
    await context.addCookies(cookies);
    const page = await context.newPage();
    await page.goto(admin('pages'));
    const included = page.locator('[data-afa-group="included"]');
    await included.getByRole('checkbox', { name: 'About' }).check();
    await included.getByRole('button', { name: 'Stop including' }).click();
    await expect(page.locator('.notice-success')).toContainText('1 of 1');
    await page.getByRole('switch').check();
    await page.locator('.afa-scope').getByRole('button', { name: 'Save' }).click();
    await expect(page.getByRole('switch')).toBeChecked();
    await context.close();
  });

  for (const width of [320, 768, 1280]) {
    test(`every screen works at ${width}px without serious accessibility problems`, async ({ page }) => {
      test.setTimeout(90000);
      configure();
      wp(`wp_update_post(['ID' => $ids['about'], 'post_content' => 'Changed at ${width}']); Ask_First_Analytics_Site_Check::run_now(); return true;`);
      await page.setViewportSize({ width, height: 900 });
      for (const [tab, extra] of [['status', ''], ['pages', ''], ['appearance', ''], ['advanced', ''], ['setup', '&step=connect'], ['setup', '&step=check']]) {
        await page.goto(admin(tab, extra));
        if (tab === 'advanced') {
          await page.getByText(/^Record:/).click();
        }
        expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth), `${tab} overflows`).toBeLessThanOrEqual(1);
        const audit = await new AxeBuilder({ page }).include('.afa-admin').exclude('iframe').analyze();
        expect(audit.violations.filter(item => ['serious', 'critical'].includes(item.impact)).map(item => [tab, item.id, item.nodes[0].html])).toEqual([]);
        if (width === 320) {
          await shot(page, `phone-${tab}${extra.replace(/\W+/g, '-')}`);
        }
      }
    });
  }
});

// The real plugins from WordPress.org, installed with AFA_WITH_PLUGINS="google-site-kit wp-consent-api litespeed-cache".
test.describe('Next to the real Site Kit', () => {
  test.skip(!directory || !['google-site-kit', 'wp-consent-api'].every(slug => existsSync(path.join(directory, 'wp-content/plugins', slug))),
    'Install the test site with AFA_WITH_PLUGINS.');
  const files = `['google-site-kit/google-site-kit.php', 'wp-consent-api/wp-consent-api.php']`;

  /** Site Kit with Analytics connected, as its own settings screens save it. */
  const siteKit = ({ consentMode = true, snippet = false }) => wp(`
    update_option('googlesitekit_active_modules', ['analytics-4']);
    update_option('googlesitekit_consent_mode', ['enabled' => ${consentMode}, 'regions' => ['AT', 'GB']]);
    update_option('googlesitekit_analytics-4_settings', ['accountID' => '1', 'propertyID' => '2', 'webDataStreamID' => '3', 'measurementID' => 'G-TEST12345', 'useSnippet' => ${snippet}]);
    return true;`);
  const pageCheck = () => wp('Ask_First_Analytics_Site_Check::run_now(); return true;');
  const html = async page => (await page.request.get(`${base}/about/`)).text();

  test.beforeAll(() => {
    expect(wp(`$result = activate_plugins(${files}); return is_wp_error($result) ? $result->get_error_message() : $result;`)).toBe(true);
  });
  test.afterAll(() => {
    wp(`deactivate_plugins(${files}); foreach (['active_modules', 'consent_mode', 'analytics-4_settings'] as $name) { delete_option("googlesitekit_$name"); } return true;`);
  });

  for (const consentMode of [true, false]) {
    test(`both checks pass with consent mode ${consentMode ? 'on' : 'off'}, and one Allow is one neutral visit`, async ({ context, page, browser }) => {
      test.setTimeout(120000);
      siteKit({ consentMode });
      expect(configure()).toEqual([]);
      expect((await html(page)).includes('google_gtagjs-js-consent-mode-data-layer')).toBe(consentMode);
      await signIn(context);
      await mockGoogle(context);
      await page.goto(admin('status'));
      await page.getByRole('button', { name: 'Run it again' }).click();
      await expect(page.locator('.afa-results')).toBeVisible({ timeout: 90000 });
      expect(await page.locator('.afa-results__fail').allTextContents()).toEqual([]);
      await expect(page.locator('.afa-admin__header .afa-pill')).toHaveText('On');

      const visitor = await browser.newContext();
      const google = await mockGoogle(visitor);
      const visit = await visitor.newPage();
      await visit.goto(`${base}/couples/`);
      await settle(visit);
      expect([google.hits, google.other]).toEqual([[], []]);
      await allow(visit);
      await expect.poll(() => google.hits.length).toBe(1);
      // Another plugin announcing a choice makes Site Kit send a consent update.
      await visit.evaluate(() => window.wp_set_consent('statistics', 'allow'));
      await settle(visit);
      expect(google.hits.map(hit => [hit.en, hit.dt, hit.dl, hit.dr])).toEqual([
        ['page_view', `Public page ${ids.couples}`, `${base}/analytics/page-${ids.couples}/`, '']]);
      await visit.goto(`${base}/about/`);
      await expect.poll(() => google.hits.length).toBe(2);

      await visit.evaluate(() => window.AskFirstAnalytics.openPreferences());
      await visit.getByRole('radio', { name: 'Off', exact: true }).check();
      await visit.getByRole('button', { name: 'Save choice' }).click();
      await settle(visit);
      await visit.goto(`${base}/couples/`);
      await settle(visit);
      expect(google.hits).toHaveLength(2);
      expect(google.other).toEqual([]);
      expect((await visitor.cookies()).filter(cookie => cookie.name.startsWith('_ga'))).toEqual([]);
      await visitor.close();
    });
  }

  test('its own Analytics code pauses this plugin, is named with its fix, and clears once turned off', async ({ context, page }) => {
    siteKit({ consentMode: true });
    expect(configure()).toEqual([]);
    siteKit({ consentMode: true, snippet: true });
    pageCheck();
    await signIn(context);
    await page.goto(admin('status'));
    await expect(page.locator('.afa-admin__header .afa-pill')).toHaveText('Paused');
    await expect(page.locator('.afa-path__step.is-current')).toContainText('Site Kit');
    await expect(page.locator('.afa-path__step.is-current')).toContainText('turn off “Place Google Analytics code”');
    await shot(page, 'site-kit-own-code');
    siteKit({ consentMode: true });
    pageCheck();
    await page.goto(admin('status'));
    await expect(page.locator('.afa-admin__header .afa-pill')).toHaveText('On');
  });
});

test.describe('Behind the real LiteSpeed Cache', () => {
  test.skip(!directory || !existsSync(path.join(directory, 'wp-content/plugins/litespeed-cache')), 'Install the test site with AFA_WITH_PLUGINS.');
  const file = 'litespeed-cache/litespeed-cache.php';
  const optimize = (combine, defer) => wp(`foreach (['optm-js_min' => 1, 'optm-js_comb' => ${combine}, 'optm-js_comb_ext_inl' => ${combine}, 'optm-js_defer' => ${defer}] as $name => $value) { update_option("litespeed.conf.$name", $value); } return true;`);
  const runCheck = async page => {
    await page.goto(admin('status'));
    await page.getByRole('button', { name: 'Run it again' }).click();
    await expect(page.locator('.afa-results')).toBeVisible({ timeout: 90000 });
  };

  test.beforeAll(() => { expect(wp(`return activate_plugin('${file}') === null;`)).toBe(true); });
  test.afterAll(() => { optimize(0, 0); wp(`deactivate_plugins('${file}'); return true;`); });

  test('combined and deferred scripts still pass the check and count one visit', async ({ context, page, browser }) => {
    test.setTimeout(120000);
    optimize(1, 1);
    expect(configure()).toEqual([]);
    expect(await (await page.request.get(`${base}/about/`)).text()).toContain('data-optimized="1"');
    await signIn(context);
    await mockGoogle(context);
    await runCheck(page);
    expect(await page.locator('.afa-results__fail').allTextContents()).toEqual([]);
    const visitor = await browser.newContext();
    const google = await mockGoogle(visitor);
    const visit = await visitor.newPage();
    await visit.goto(`${base}/couples/`);
    await settle(visit);
    expect(google.hits).toEqual([]);
    await allow(visit);
    await expect.poll(() => google.hits.map(hit => hit.dt)).toEqual([`Public page ${ids.couples}`]);
    await visitor.close();
  });

  test('delayed scripts are named by the check', async ({ context, page }) => {
    optimize(0, 2);
    configure();
    await signIn(context);
    await mockGoogle(context);
    await runCheck(page);
    await expect(page.locator('.afa-results__fail').first()).toContainText('The banner did not start on your page.');
    await shot(page, 'litespeed-delayed');
  });
});

test.describe('Visitor', () => {
  let google;

  test.beforeEach(async ({ context }) => {
    google = await mockGoogle(context);
  });

  test('nothing leaves the browser until Allow, then only neutral page names', async ({ context, page }) => {
    expect(configure()).toEqual([]);
    const response = await page.goto(`${base}/couples/`);
    expect(response.headers()['referrer-policy']).toBe('strict-origin-when-cross-origin');
    expect(response.headers()['cache-control'] || '').not.toContain('no-store');
    await settle(page);
    expect(google.hits).toEqual([]);
    expect(await context.cookies()).toEqual([]);
    await allow(page);
    await expect.poll(() => google.hits.length).toBe(1);
    await page.goto(`${base}/about/`);
    await expect.poll(() => google.hits.length).toBe(2);
    expect(google.hits.map(hit => [hit.dt, hit.dl, hit.dr])).toEqual([
      [`Public page ${ids.couples}`, `${base}/analytics/page-${ids.couples}/`, ''],
      [`Public page ${ids.about}`, `${base}/analytics/page-${ids.about}/`, '']
    ]);
    expect((await context.cookies()).filter(cookie => cookie.name.startsWith('_ga')).every(cookie => cookie.expires === -1)).toBe(true);
  });

  test('an edited page keeps counting before and after the next page check, until it gains a form', async ({ page }) => {
    configure();
    await page.goto(`${base}/about/`);
    await allow(page);
    await expect.poll(() => google.hits.length).toBe(1);
    wp(`wp_update_post(['ID' => $ids['about'], 'post_content' => 'Edited.']); return true;`);
    await page.reload();
    await expect.poll(() => google.hits.length).toBe(2);
    wp('Ask_First_Analytics_Site_Check::run_now(); return true;');
    await page.reload();
    await expect.poll(() => google.hits.length).toBe(3);
    wp(`kses_remove_filters(); wp_update_post(['ID' => $ids['about'], 'post_content' => '<form><textarea name="m"></textarea></form>']); return true;`);
    await page.reload();
    await settle(page);
    expect(google.hits).toHaveLength(3);
    wp(`wp_update_post(['ID' => $ids['about'], 'post_content' => '<!-- wp:paragraph --><p>Our approach.</p><!-- /wp:paragraph --><!-- wp:heading --><h2 id="team">Team</h2><!-- /wp:heading -->']); return true;`);
  });

  test('a contact page pauses analytics until the browser closes', async ({ context, page, browser }) => {
    configure();
    await page.goto(`${base}/about/`);
    await allow(page);
    await expect.poll(() => google.hits.length).toBe(1);
    await page.goto(`${base}/contact/`);
    await settle(page);
    const secondTab = await context.newPage();
    await secondTab.goto(`${base}/couples/`);
    await settle(secondTab);
    expect(await effective(secondTab)).toBe('denied');
    expect(google.hits).toHaveLength(1);

    const { origins } = await context.storageState();
    const later = await browser.newContext({ storageState: { cookies: [], origins } });
    const laterGoogle = await mockGoogle(later);
    await (await later.newPage()).goto(`${base}/about/`);
    await expect.poll(() => laterGoogle.hits.length).toBe(1);
    await later.close();
  });

  test('allowing on a contact page explains when analytics starts', async ({ page }) => {
    configure();
    await page.goto(`${base}/contact/`);
    await allow(page);
    await expect(page.locator('[data-afa-part="status"]')).toContainText('until you close your browser');
    expect(google.hits).toEqual([]);
  });

  test('a page nobody reviewed, a campaign link and a search stay off without a pause', async ({ page }) => {
    configure();
    await page.goto(`${base}/about/`);
    await allow(page);
    await expect.poll(() => google.hits.length).toBe(1);
    for (const address of ['/living-with-anxiety/', '/about/?utm_source=newsletter', '/?s=anxiety', '/missing-page/']) {
      await page.goto(base + address);
      await settle(page);
      expect(await effective(page), address).toBe('denied');
    }
    expect(google.hits).toHaveLength(1);
    await page.goto(`${base}/about/#team`);
    await expect.poll(() => google.hits.length).toBe(2);
  });

  test('a form added by the site around the page keeps every page off', async ({ page }) => {
    configure();
    wp(`update_option('afa_test_footer', '<form><input type="tel" name="phone"></form>'); return true;`);
    await page.goto(`${base}/about/`);
    await allow(page);
    await settle(page);
    expect(google.hits).toEqual([]);
  });

  test('signed-in staff are never counted', async ({ context, page }) => {
    configure();
    await signIn(context);
    await page.goto(`${base}/about/`);
    await allow(page);
    await settle(page);
    expect(google.hits).toEqual([]);
  });

  test('general sites report real pages, honor exclusions in any letter case and never report searches', async ({ page }) => {
    expect(configure({ healthcare_mode: '', excluded_path_prefixes: '/Contact' }, [])).toEqual([]);
    await page.goto(`${base}/about/?utm_source=x&email=a@example.test`);
    await allow(page);
    await expect.poll(() => google.hits.length).toBe(1);
    expect(google.hits[0].dl).toBe(`${base}/about/`);
    expect(google.hits[0].dt).toContain('About');
    for (const address of ['/contact/', '/?s=private+words']) {
      await page.goto(base + address);
      await settle(page);
    }
    expect(google.hits).toHaveLength(1);
  });
});

test('uninstalling removes everything the plugin stored', async () => {
  configure();
  const left = wp(`define('WP_UNINSTALL_PLUGIN', 'ask-first-analytics/ask-first-analytics.php');
    require WP_PLUGIN_DIR . '/ask-first-analytics/uninstall.php';
    global $wpdb;
    return [$wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'ask_first_analytics%'"),
      (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '_ask_first_analytics%'"),
      wp_next_scheduled('ask_first_analytics_daily_check'), wp_next_scheduled('ask_first_analytics_check_step')];`);
  expect(left).toEqual([[], 0, false, false]);
});

test('a cached page stops counting when the page check behind it expires', async () => {
  configure();
  const left = wp(`$now = time();
    Ask_First_Analytics_Site_Check::update_status(['checked_at' => $now - 6 * DAY_IN_SECONDS, 'pending_since' => 0]);
    $old = Ask_First_Analytics_Site_Check::valid_until() - $now;
    Ask_First_Analytics_Site_Check::update_status(['checked_at' => $now, 'pending_since' => $now - HOUR_IN_SECONDS]);
    return [$old, Ask_First_Analytics_Site_Check::valid_until() - $now];`);
  expect(left).toEqual([86400, 23 * 3600]);
});

test('no PHP warning came from the plugin', async () => {
  const log = (await readLog()).slice(logBefore.length);
  expect(log.split('\n').filter(line => /ask-first-analytics/i.test(line))).toEqual([]);
});
