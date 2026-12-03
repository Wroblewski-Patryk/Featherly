export const colorGroups = [
    { keys: ['base-100', 'base-200', 'base-300', 'base-content'], label: { pl: 'Tła i tekst', en: 'Surfaces and text' } },
    { keys: ['primary', 'secondary', 'accent', 'neutral'], label: { pl: 'Kolory marki', en: 'Brand colors' } },
    { keys: ['info', 'success', 'warning', 'error'], label: { pl: 'Komunikaty', en: 'Feedback' } },
];

export const colorTokens = colorGroups.flatMap(({ keys }, index) => index ? keys.flatMap(key => [key, `${key}-content`]) : keys);
export const hexColor = value => typeof value === 'string' && /^#(?:[\da-f]{3}|[\da-f]{6})$/i.test(value);
export const siteModes = ['light', 'dark', 'system'];
export const siteMode = value => siteModes.includes(value) ? value : 'light';

export const componentTokens = [
    { key: 'radius-box', min: 0, max: 48, unit: 'px', label: { pl: 'Zaokrąglenie kart i okien', en: 'Card and dialog radius' } },
    { key: 'radius-field', min: 0, max: 48, unit: 'px', label: { pl: 'Zaokrąglenie przycisków i pól', en: 'Button and field radius' } },
    { key: 'radius-selector', min: 0, max: 48, unit: 'px', label: { pl: 'Zaokrąglenie przełączników i etykiet', en: 'Selector and badge radius' } },
    { key: 'size-field', min: 1, max: 16, unit: 'px', label: { pl: 'Skala rozmiaru pól', en: 'Field size scale' } },
    { key: 'size-selector', min: 1, max: 16, unit: 'px', label: { pl: 'Skala rozmiaru przełączników', en: 'Selector size scale' } },
    { key: 'border', min: 0, max: 4, unit: 'px', label: { pl: 'Grubość obramowania', en: 'Border width' } },
    { key: 'depth', min: 0, max: 1, label: { pl: 'Głębia', en: 'Depth' } },
    { key: 'noise', min: 0, max: 1, label: { pl: 'Ziarnistość', en: 'Noise' } },
];

export const variablesForTheme = (globals = {}, variant = 'light') => {
    const dark = variant === 'dark';
    const palette = (dark ? globals.appearance?.darkColors : globals.colors) || {};
    const components = globals.appearance?.[dark ? 'darkComponents' : 'lightComponents'] || {};
    const vars = {};
    for (const key of colorTokens) {
        if (hexColor(palette[key])) vars[`--color-${key}`] = palette[key];
    }
    for (const { key, min, max, unit } of componentTokens) {
        const raw = components[key];
        if ((typeof raw !== 'number' && (typeof raw !== 'string' || !/^\d+(?:\.\d+)?$/.test(raw))) || raw === '') continue;
        const value = Number(raw);
        if (value < min || value > max || !Number.isFinite(value) || (!unit && !Number.isInteger(value))) continue;
        vars[`--${key}`] = `${value}${unit || ''}`;
    }
    return vars;
};

export const themeDeclarations = (globals, mode) => Object.entries(variablesForTheme(globals, mode))
    .map(([key, value]) => `${key}:${value};`).join('');

const fontFallbacks = {
    sans: 'ui-sans-serif, system-ui, sans-serif',
    serif: 'ui-serif, Georgia, serif',
    mono: 'ui-monospace, monospace',
};
const advancedToken = /^(?:spacing|text-(?:xs|sm|base|lg|xl|[2-7]xl)|font-weight-(?:thin|extralight|light|normal|medium|semibold|bold|extrabold|black)|(?:leading|line-height)-(?:none|tight|snug|normal|relaxed|loose)|tracking-(?:tighter|tight|normal|wide|wider|widest)|shadow-(?:xs|sm|md|lg|xl|2xl|inner)|blur(?:-(?:xs|sm|md|lg|xl|2xl|3xl))?)$/;
const safeCssValue = value => {
    if (typeof value !== 'string' && typeof value !== 'number') return '';
    const text = String(value).trim();
    if (/[;{}<>\\@\x00-\x1f]|\/\*/.test(text) || text.length > 500) return '';
    if ([...text.matchAll(/([\w-]+)\s*\(/g)].some(([, name]) => !/^(?:calc|var|min|max|clamp|rgb|rgba|hsl|hsla|oklch)$/i.test(name))) return '';
    return text;
};

export function commonThemeVariables(globals = {}) {
    const vars = {};
    const advanced = globals.advanced ?? {};
    for (const [key, raw] of Object.entries(advanced)) {
        if (!advancedToken.test(key)) continue;
        const value = safeCssValue(raw);
        const name = key.replace(/^line-height-/, 'leading-');
        if (!value || value.includes(`var(--${name})`) || (name !== key && Object.hasOwn(advanced, name))) continue;
        vars[`--${name}`] = value;
        if (key.startsWith('shadow-')) vars[`--featherly-${key}`] = key === 'shadow-inner' && !/\binset\b/.test(value)
            ? `inset ${value}` : value;
        if (name === 'leading-relaxed') vars['--featherly-paragraph-leading'] = value;
        if (key === 'shadow-inner') vars['--inset-shadow-sm'] = value.replace(/\binset\b/g, '').trim();
    }
    for (const [role, standard] of Object.entries(fontFallbacks)) {
        const fallback = safeCssValue(advanced[`font-${role}`]);
        const safeStack = fallback.includes(`--font-${role}`) ? standard : fallback || standard;
        const name = globals.fonts?.[role];
        vars[`--font-${role}`] = typeof name === 'string' && /^[\p{L}\p{N} .-]{1,100}$/u.test(name)
            ? `"${name}", ${safeStack}` : safeStack;
    }
    vars['--default-font-family'] = 'var(--font-sans)';
    vars['--default-mono-font-family'] = 'var(--font-mono)';
    for (const [old, current] of Object.entries({ box: 'box', btn: 'field', badge: 'selector' })) {
        const value = safeCssValue(globals.borderRadius?.[old]);
        if (value) vars[`--radius-${current}`] = value;
    }
    const max = safeCssValue(globals.layout?.maxWidth);
    if (max) vars['--featherly-container-max'] = max;
    return vars;
}
