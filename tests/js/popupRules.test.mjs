import test from 'node:test';
import assert from 'node:assert/strict';
import { popupIdFromHref, pageScrollPercent } from '../../resources/js/Utils/popupRules.js';

test('only an exact, local popup fragment opens a popup', () => {
    assert.equal(popupIdFromHref('#popup-12'), 12);
    for (const href of ['#kontakt', '#popup-close', '#popup-0', '#popup-01', '#popup-1?x', '/other#popup-1', '#popup-9999999999999999', null]) {
        assert.equal(popupIdFromHref(href), null);
    }
});

test('scroll triggers use document progress, not the visible percentage of a single block', () => {
    assert.equal(pageScrollPercent(0, 600, 900), 0);
    assert.equal(pageScrollPercent(400, 1600, 800), 50);
    assert.equal(pageScrollPercent(-5, 1600, 800), 0);
    assert.equal(pageScrollPercent(900, 1600, 800), 100);
});
