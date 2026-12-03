// Run on the local three-page QA fixture with FEATHERLY_POPUP_QA_SLUG set to its shared slug prefix.
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { chromium, devices } = require(process.env.FEATHERLY_PLAYWRIGHT_MODULE || 'playwright');
const prefix = process.env.FEATHERLY_POPUP_QA_SLUG;
assert.match(prefix || '', /^[a-z0-9-]+$/);
const base = new URL(process.env.FEATHERLY_QA_URL || 'https://featherly.test');
assert.ok(['featherly.test', 'localhost', '127.0.0.1'].includes(base.hostname), 'Run only on a local instance');
const browser = await chromium.launch({
    executablePath: process.env.FEATHERLY_QA_CHROMIUM_PATH || undefined,
    args: ['--host-resolver-rules=MAP featherly.test 127.0.0.1'],
});
const address = (trigger) => new URL(`/pl/${prefix}-${trigger}`, base).href;
const title = (trigger) => `${prefix}-${trigger}`;

async function verify(mobile) {
    const context = await browser.newContext({
        ...(mobile ? devices['Pixel 7'] : { viewport: { width: 1280, height: 800 } }),
        reducedMotion: mobile ? 'reduce' : 'no-preference',
        ignoreHTTPSErrors: base.hostname === 'featherly.test',
    });
    try {
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const go = async trigger => assert.equal((await page.goto(address(trigger)))?.status(), 200);
        const active = trigger => page.getByRole('dialog', { name: title(trigger), exact: true });
        const open = page.getByRole('link', { name: 'Otwórz popup QA', exact: true });
        const activate = item => mobile ? item.tap() : item.click();

        await go('manual');
        assert.equal(await active('manual').count(), 0);
        await activate(open);
        await active('manual').waitFor({ state: 'visible' });
        assert.ok(await active('manual').getByText('Testowy komunikat popupu').isVisible());
        assert.equal(new URL(page.url()).hash, '');
        assert.ok(await page.evaluate(() => Boolean(document.activeElement?.closest('dialog[open]'))));
        await page.keyboard.press('Escape');
        await active('manual').waitFor({ state: 'hidden' });
        assert.ok(await open.evaluate(element => element === document.activeElement));
        await activate(open);
        await activate(active('manual').getByRole('link', { name: 'Zamknij z treści' }));
        await active('manual').waitFor({ state: 'hidden' });

        await go('delay');
        assert.equal(await active('delay').count(), 0);
        const consent = page.locator('section[aria-labelledby="consent-title"]');
        if (await consent.isVisible()) {
            await assert.rejects(active('delay').waitFor({ state: 'visible', timeout: 2300 }), { name: 'TimeoutError' });
            await activate(consent.getByRole('button', { name: 'Tylko niezbędne' }));
            await consent.waitFor({ state: 'hidden' });
        }
        await active('delay').waitFor({ state: 'visible' });
        await activate(active('delay').getByRole('button', { name: 'Zamknij popup' }));
        await page.reload();
        // This fixture uses a 2s delay. Wait beyond the trigger to prove the cap.
        await assert.rejects(active('delay').waitFor({ state: 'visible', timeout: 2600 }), { name: 'TimeoutError' });

        await go('scroll');
        assert.equal(await active('scroll').count(), 0);
        await page.evaluate(() => window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' }));
        await active('scroll').waitFor({ state: 'visible' });
        await activate(active('scroll').getByRole('button', { name: 'Zamknij popup' }));
        await active('scroll').waitFor({ state: 'hidden' });
        await page.goto(new URL('/pl', base).href);
        assert.deepEqual(await page.getByRole('dialog', { name: new RegExp(prefix) }).allTextContents(), []);
        assert.deepEqual(errors, []);
        console.log(`PASS: ${mobile ? 'mobile, reduced motion' : 'desktop'} — click, Escape, focus, delay, session limit, scroll and page scope`);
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
