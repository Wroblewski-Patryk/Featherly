import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mapLocation } from '../../resources/js/features/admin/block-builder/utils/mapLocation.js';

test('link mode never embeds and properly encodes the destination', () => {
    const map = mapLocation({ provider: 'link', address: '  Warszawa, plac A & B  ', embed: 'https://www.google.com/maps/embed?pb=!test' });
    assert.equal(map.source, '');
    assert.equal(new URL(map.route).searchParams.get('destination'), 'Warszawa, plac A & B');
    assert.equal(map.size, 360);
    assert.equal(mapLocation().route, '');
});

test('Google embedding extracts only the official URL, keeping a link fallback', () => {
    const official = 'https://www.google.com/maps/embed?pb=!1m2!3d52.23';
    const snippet = `<iframe src="${official}" onload="do-not-copy"></iframe>`;
    const map = mapLocation({ provider: 'google', address: 'Warszawa', embed: snippet, height: 120 });
    const url = new URL(map.source);
    assert.equal(url.origin, 'https://www.google.com');
    assert.equal(url.pathname, '/maps/embed');
    assert.deepEqual([...url.searchParams], [['pb', '!1m2!3d52.23']]);
    assert.equal(map.size, 240);
    for (const value of ['https://example.com/maps/embed?pb=!x', 'https://www.google.com.example.com/maps/embed?pb=!x',
        'https://www.google.com/url?pb=!x', 'http://www.google.com/maps/embed?pb=!x', 'https://name@www.google.com/maps/embed?pb=!x',
        'https://www.google.com:8080/maps/embed?pb=!x', 'javascript:void(0)']) {
        const invalid = mapLocation({ provider: 'google', address: 'Warszawa', embed: value });
        assert.equal(invalid.source, '');
        assert.ok(invalid.route);
    }
});

test('OpenStreetMap encodes a marker and a bounded viewport, including zero coordinates', () => {
    const map = mapLocation({ provider: 'osm', latitude: '0', longitude: 180, zoom: 23, height: 5000 });
    const url = new URL(map.source);
    assert.equal(url.href.split('?')[0], 'https://www.openstreetmap.org/export/embed.html');
    assert.equal(url.searchParams.get('marker'), '0,180');
    const [west, south, east, north] = url.searchParams.get('bbox').split(',').map(Number);
    assert.ok(west < east && east === 180 && south < 0 && north > 0);
    assert.match(map.route, /#map=19\/0\/180$/);
    assert.equal(map.size, 720);
    for (const latitude of ['', '0x10', null, 86, 'Infinity']) {
        assert.equal(mapLocation({ provider: 'osm', latitude, longitude: 20 }).source, '');
    }
});
