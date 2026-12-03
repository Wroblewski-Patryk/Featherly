const google = 'https://www.google.com';
const osm = 'https://www.openstreetmap.org';

function coordinate(value, limit) {
    if (!['number', 'string'].includes(typeof value) || !/^[+-]?(?:\d+(?:\.\d+)?|\.\d+)$/.test(String(value).trim())) return null;
    const number = Number(value);
    return Number.isFinite(number) && Math.abs(number) <= limit ? number : null;
}

function googleEmbed(value) {
    if (typeof value !== 'string' || value.length > 10000) return '';
    const input = value.trim();
    // Read only the src of an official sharing snippet. Never render its markup.
    const source = /^<iframe\s/i.test(input) ? input.match(/\ssrc\s*=\s*(["'])([^"']+)\1/i)?.[2] : input;
    try {
        const url = new URL(source);
        const pb = url.searchParams.get('pb');
        if (url.origin === google && !url.username && !url.password && url.pathname === '/maps/embed'
            && pb && /^![\x20-\x7e]{1,8000}$/.test(pb)) {
            return `${google}/maps/embed?${new URLSearchParams({ pb })}`;
        }
    } catch { /* Missing or invalid source. The directions link still works. */ }
    return '';
}

export function mapLocation({ provider, address, latitude, longitude, zoom, height, embed } = {}) {
    const label = typeof address === 'string' ? address.trim().slice(0, 300) : '';
    const lat = coordinate(latitude, 85);
    const lon = coordinate(longitude, 180);
    const valid = lat !== null && lon !== null;
    const size = Math.round(Math.max(240, Math.min(720, Number(height) || 360)));
    const destination = valid && provider === 'osm' ? `${lat},${lon}` : label || (valid ? `${lat},${lon}` : '');
    const route = destination ? `${google}/maps/dir/?${new URLSearchParams({ api: '1', destination })}` : '';
    if (provider === 'google') return { label, route, size, source: googleEmbed(embed) };
    if (provider === 'osm' && valid) {
        const level = Math.round(Math.max(3, Math.min(19, Number(zoom) || 15)));
        const dy = 90 / 2 ** level;
        const dx = dy * 1.6;
        const round = value => Number(value.toFixed(7));
        const bounds = [Math.max(-180, lon - dx), Math.max(-85, lat - dy), Math.min(180, lon + dx), Math.min(85, lat + dy)].map(round);
        const params = new URLSearchParams({ bbox: bounds.join(','), layer: 'mapnik', marker: `${lat},${lon}` });
        const osmUrl = `${osm}/?mlat=${lat}&mlon=${lon}#map=${level}/${lat}/${lon}`;
        return { label, route: osmUrl, size, source: `${osm}/export/embed.html?${params}` };
    }
    return { label, route, size, source: '' };
}
