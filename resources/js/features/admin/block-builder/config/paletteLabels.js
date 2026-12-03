import blocks from './blockLabelsPl.json' with { type: 'json' };
import fallback from './paletteFallbackLabels.json' with { type: 'json' };

export function paletteLabel(kind, id, fallbackLabel, locale, translate) {
    const language = locale?.split(/[-_]/)[0].toLowerCase();
    const localized = kind === 'category' ? fallback.categories[language]?.[id]
        : (language === 'pl' ? blocks : fallback.blocks[language])?.[id];
    return translate(`admin.builder.palette_${kind}.${id}`, localized || fallbackLabel);
}
