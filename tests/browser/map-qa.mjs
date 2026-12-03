// Local, disposable fixture with OSM, Google and link-only map blocks.
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { chromium, devices } = require(process.env.FEATHERLY_PLAYWRIGHT_MODULE || 'playwright');
const slug = process.env.FEATHERLY_MAP_QA_SLUG;
assert.match(slug || '', /^fe-map-qa-[a-z0-9-]+$/);
const base = new URL(process.env.FEATHERLY_QA_URL || 'https://featherly.test');
assert.ok(['featherly.test', 'localhost', '127.0.0.1'].includes(base.hostname), 'Run only on a local instance');
const browser = await chromium.launch({
    executablePath: process.env.FEATHERLY_QA_CHROMIUM_PATH || undefined,
    args: ['--host-resolver-rules=MAP featherly.test 127.0.0.1'],
});

async function verify(mobile) {
    const context = await browser.newContext({
        ...(mobile ? devices['Pixel 7'] : { viewport: { width: 1280, height: 800 } }),
        ignoreHTTPSErrors: true,
    });
    try {
        const path = new URL(`/pl/${slug}`, base).href;
        const loads = [];
        const fontLoads = [];
        await context.route('https://fonts.googleapis.com/**', route => {
            fontLoads.push(route.request().url());
            return route.fulfill({ contentType: 'text/css', body: '' });
        });
        await context.route(/https:\/\/www\.(google\.com\/maps\/embed|openstreetmap\.org\/export\/embed\.html)\?/, route => {
            loads.push(new URL(route.request().url()).pathname);
            return route.fulfill({ contentType: 'text/html', body: '<p>map provider fixture</p>' });
        });
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        await page.emulateMedia({ colorScheme: 'light' });
        const response = await page.goto(path);
        assert.equal(response.status(), 200);
        await page.waitForFunction(() => document.querySelector('#theme-styles'));
        assert.equal(await page.locator('html').getAttribute('data-featherly-site'), 'system');
        const token = key => page.locator('html').evaluate((node, key) => getComputedStyle(node).getPropertyValue(key).trim(), key);
        assert.equal(await token('--color-primary'), '#123456');
        assert.equal(await token('--radius-field'), '5px');
        await page.emulateMedia({ colorScheme: 'dark' });
        assert.equal(await token('--color-primary'), '#abc123');
        assert.equal(await token('--radius-field'), '10px');
        assert.deepEqual(fontLoads, []);
        const fontRequest = page.waitForResponse('https://fonts.googleapis.com/**');
        await page.getByRole('button', { name: 'Wczytaj fonty z Google' }).click();
        await fontRequest;
        assert.equal(fontLoads.length, 1);
        await page.getByRole('button', { name: 'Wyłącz zewnętrzne fonty' }).click();
        assert.equal(await page.locator('#theme-google-fonts').count(), 0);
        assert.match(response.headers()['content-security-policy'],
            /frame-src 'self' https:\/\/www\.google\.com\/maps\/embed https:\/\/www\.openstreetmap\.org\/export\/embed\.html;/);
        const consent = page.locator('section[aria-labelledby="consent-title"]');
        if (await consent.isVisible()) await consent.getByRole('button', { name: 'Tylko niezbędne' }).click();
        const osm = page.locator('figure').filter({ hasText: 'Berno QA OSM' });
        const google = page.locator('figure').filter({ hasText: 'Berno QA Google' });
        const link = page.locator('figure').filter({ hasText: 'Berno QA trasa' });
        const activate = locator => mobile ? locator.tap() : locator.click();
        await osm.getByRole('button', { name: 'Wczytaj mapę' }).waitFor();
        assert.deepEqual(loads, []);
        assert.equal(await page.locator('iframe[title*="Berno QA"]').count(), 0);
        assert.match(await osm.getByRole('link').getAttribute('href'), /^https:\/\/www\.openstreetmap\.org\//);
        assert.match(await link.getByRole('link').getAttribute('href'), /^https:\/\/www\.google\.com\/maps\/dir\//);
        assert.equal(await link.getByRole('button').count(), 0);

        for (const [figure, expected] of [[osm, '/export/embed.html'], [google, '/maps/embed']]) {
            const load = figure.getByRole('button', { name: 'Wczytaj mapę' });
            const unload = figure.getByRole('button', { name: 'Wyłącz osadzoną mapę' });
            await activate(load);
            await figure.frameLocator('iframe').getByText('map provider fixture').waitFor();
            assert.equal(loads.at(-1), expected);
            assert.equal(await unload.getAttribute('aria-expanded'), 'true');
            await activate(unload);
            assert.equal(await figure.locator('iframe').count(), 0);
            assert.ok(await load.evaluate(element => document.activeElement === element));
        }
        assert.equal(loads.length, 2);
        await page.reload();
        assert.equal(await page.locator('iframe[title*="Berno QA"]').count(), 0);
        assert.equal(loads.length, 2);
        const english = await page.goto(new URL(`/en/${slug}`, base).href);
        assert.equal(english.status(), 200);
        await page.getByText('Bern QA OSM', { exact: true }).waitFor();
        console.log(`PASS: ${mobile ? 'mobile' : 'desktop'} — localized captions, link, CSP, both provider frames, opt-in, unload and reload`);
    } finally {
        await context.close();
    }
}

try {
    await verify(false);
    await verify(true);
} finally {
    await browser.close();
}
