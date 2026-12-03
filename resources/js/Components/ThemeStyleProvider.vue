<script setup>
import { onMounted, onUnmounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useTranslations } from '@/Composables/useTranslations';
import { syncThemeGoogleFonts } from '@/Utils/themeGoogleFonts';
import { commonThemeVariables, siteMode, themeDeclarations } from '@/Utils/themeAppearance';

const props = defineProps({ publicSite: Boolean });

const page = usePage();
const { t } = useTranslations();
const fontConsent = ref(false);
const consentKey = 'featherly:external-fonts';

const generateCss = (config) => {
    if (!config || !config.globals) return '';
    
    const globals = config.globals;
    const scope = props.publicSite ? 'html[data-featherly-site]' : '[data-featherly-canvas]';
    const shared = commonThemeVariables(globals);
    const sharedCss = Object.entries(shared).map(([key, value]) => `${key}:${value};`).join('');

    const light = themeDeclarations(globals, 'light');
    const dark = themeDeclarations(globals, 'dark');
    const palette = props.publicSite ? `
        html[data-featherly-site="light"] { ${light} }
        html[data-featherly-site="dark"] { ${dark} }
        @media (prefers-color-scheme: light) { html[data-featherly-site="system"] { ${light} } }
        @media (prefers-color-scheme: dark) { html[data-featherly-site="system"] { ${dark} } }
    ` : `
        [data-featherly-canvas][data-theme="light"] { ${light} }
        [data-featherly-canvas][data-theme="dark"] { ${dark} }
    `;
    return `
        ${scope} { ${sharedCss} }
        ${palette}
        ${props.publicSite ? `${scope} body` : scope} { font-family: var(--font-sans); }
        ${shared['--featherly-container-max'] ? `${scope} .featherly-boxed { max-width: var(--featherly-container-max); }` : ''}
        ${shared['--leading-none'] ? `${scope} .leading-none { --tw-leading: var(--leading-none); line-height: var(--leading-none); }` : ''}
        ${shared['--leading-loose'] ? `${scope} .leading-loose { --tw-leading: var(--leading-loose); line-height: var(--leading-loose); }` : ''}
    `;
};

const loadGoogleFonts = (config) => {
    syncThemeGoogleFonts(document, config?.globals?.fonts, !props.publicSite || fontConsent.value);
};

const updateStyles = (config) => {
    let styleEl = document.getElementById('theme-styles');
    if (!styleEl) {
        styleEl = document.createElement('style');
        styleEl.id = 'theme-styles';
        document.head.appendChild(styleEl);
    }
    styleEl.textContent = generateCss(config);
    if (props.publicSite) {
        const mode = siteMode(config?.globals?.appearance?.mode);
        document.documentElement.dataset.featherlySite = mode;
        if (mode === 'system') document.documentElement.removeAttribute('data-theme');
        else document.documentElement.dataset.theme = mode;
    }
    loadGoogleFonts(config);
};

function toggleFonts() {
    fontConsent.value = !fontConsent.value;
    try {
        if (fontConsent.value) sessionStorage.setItem(consentKey, '1');
        else sessionStorage.removeItem(consentKey);
    } catch { /* Do not persist a preference when storage is unavailable. */ }
    loadGoogleFonts(page.props.theme_config);
}

onMounted(() => {
    if (props.publicSite) {
        try { fontConsent.value = sessionStorage.getItem(consentKey) === '1'; } catch { /* Storage may be unavailable. */ }
    }
    updateStyles(page.props.theme_config);
});

onUnmounted(() => {
    if (props.publicSite) {
        syncThemeGoogleFonts(document, null, false);
        delete document.documentElement.dataset.featherlySite;
    }
});

watch(() => page.props.theme_config, (newConfig) => {
    updateStyles(newConfig);
}, { deep: true });

</script>

<template>
    <button v-if="publicSite && page.props.theme_config?.globals?.fonts" type="button"
        class="btn btn-xs btn-ghost fixed bottom-2 right-2 z-30" :aria-pressed="fontConsent" @click="toggleFonts">
        {{ fontConsent ? t({ pl: 'Wyłącz zewnętrzne fonty', en: 'Turn off external fonts' }) : t({ pl: 'Wczytaj fonty z Google', en: 'Load fonts from Google' }) }}
    </button>
</template>
