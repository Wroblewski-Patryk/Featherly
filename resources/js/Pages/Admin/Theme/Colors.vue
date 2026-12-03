<script setup>
import { markRaw, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import ConfiguratorLayout from './ConfiguratorLayout.vue';
import { PhHouse, PhMoon, PhSun } from '@phosphor-icons/vue';
import { useTranslations } from '@/Composables/useTranslations';
import { colorGroups, colorTokens, commonThemeVariables, componentTokens, variablesForTheme } from '@/Utils/themeAppearance';
import ColorInput from '@/features/admin/theme/components/ColorInput.vue';

const { t } = useTranslations();
const selected = ref('light');
const systemDark = ref(false);
const baselineSwatch = ref(null);
const fallbackColors = ref({});
let query;
const readSystem = () => { systemDark.value = query.matches; };
onMounted(() => {
    query = window.matchMedia('(prefers-color-scheme: dark)');
    readSystem();
    query.addEventListener('change', readSystem);
});
onUnmounted(() => query?.removeEventListener('change', readSystem));
const breadcrumbs = [
    { label: t('admin.dashboard.title', 'Dashboard'), url: route('admin.dashboard.index'), icon: markRaw(PhHouse) },
    { label: t('admin.menu.theme', 'Theme') },
    { label: t('admin.menu.colors', 'Colors') },
];
const modes = {
    light: { pl: 'Jasny', en: 'Light' },
    dark: { pl: 'Ciemny', en: 'Dark' },
    system: { pl: 'Według systemu', en: 'Follow system' },
};
const tokenLabels = {
    'base-100': { pl: 'Tło główne', en: 'Main background' },
    'base-200': { pl: 'Tło pomocnicze', en: 'Secondary background' },
    'base-300': { pl: 'Tło mocniejsze', en: 'Emphasized background' },
    'base-content': { pl: 'Tekst na tłach', en: 'Text on backgrounds' },
    primary: { pl: 'Główny', en: 'Primary' }, secondary: { pl: 'Uzupełniający', en: 'Secondary' },
    accent: { pl: 'Akcent', en: 'Accent' }, neutral: { pl: 'Neutralny', en: 'Neutral' },
    info: { pl: 'Informacja', en: 'Info' }, success: { pl: 'Sukces', en: 'Success' },
    warning: { pl: 'Ostrzeżenie', en: 'Warning' }, error: { pl: 'Błąd', en: 'Error' },
};
const colorLabel = key => tokenLabels[key] ? t(tokenLabels[key]) : t({ pl: 'Tekst na kolorze', en: 'Text on color' });
const variant = () => selected.value === 'system' ? (systemDark.value ? 'dark' : 'light') : selected.value;
const palette = globals => variant() === 'dark' ? globals.appearance.darkColors : globals.colors;
const components = globals => variant() === 'dark' ? globals.appearance.darkComponents : globals.appearance.lightComponents;
const errorPath = () => variant() === 'dark' ? 'globals.appearance.darkColors' : 'globals.colors';
const componentPath = () => 'globals.appearance.' + (variant() === 'dark' ? 'darkComponents' : 'lightComponents');
watch(() => [baselineSwatch.value, variant()], async () => {
    await nextTick();
    if (!baselineSwatch.value) return;
    const style = getComputedStyle(baselineSwatch.value);
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 1;
    const context = canvas.getContext('2d', { willReadFrequently: true });
    if (!context) return;
    fallbackColors.value = Object.fromEntries(colorTokens.map(key => {
        context.fillStyle = '#808080';
        context.fillStyle = style.getPropertyValue(`--color-${key}`).trim();
        context.fillRect(0, 0, 1, 1);
        const rgb = [...context.getImageData(0, 0, 1, 1).data].slice(0, 3);
        return [key, '#' + rgb.map(channel => channel.toString(16).padStart(2, '0')).join('')];
    }));
}, { flush: 'post' });
const cssColor = key => ({ backgroundColor: `var(--color-${key})`, color: `var(--color-${key}-content)` });
</script>

<template>
    <ConfiguratorLayout colors-page
        :title="t({pl:'Kolory i warianty motywu',en:'Theme colors and variants'})"
        :description="t({pl:'Skonfiguruj wygląd witryny. Motyw panelu administracyjnego pozostaje niezależny.',en:'Configure the public site. The admin theme stays independent.'})"
        :breadcrumbs="breadcrumbs">
        <template #default="{ form }">
            <section class="flex flex-wrap items-end justify-between gap-4 rounded-box border border-base-content/10 bg-base-100 p-4 md:p-6">
                <div class="space-y-2">
                    <h2 class="text-sm font-semibold">{{ t({pl:'Wariant do edycji i podglądu',en:'Edit and preview variant'}) }}</h2>
                    <div class="join flex-wrap" role="group" :aria-label="t({pl:'Wariant podglądu',en:'Preview variant'})">
                        <button v-for="mode in ['light','dark','system']" :key="mode" type="button"
                            class="btn btn-sm join-item" :class="selected === mode ? 'btn-primary' : 'btn-ghost'"
                            :aria-pressed="selected === mode" @click="selected = mode">
                            <PhSun v-if="mode === 'light'" aria-hidden="true" />
                            <PhMoon v-if="mode === 'dark'" aria-hidden="true" />
                            {{ t(modes[mode]) }}
                        </button>
                    </div>
                    <p v-if="selected === 'system'" class="text-sm text-base-content/70">{{ t({pl:'Podgląd systemowy jest tylko do odczytu. Aby zmienić wartości, wybierz jasny lub ciemny.',en:'System preview is read-only. Select light or dark to edit its values.'}) }}</p>
                </div>
                <label class="grid gap-1 text-sm font-semibold">
                    {{ t({pl:'Tryb na publicznej stronie',en:'Mode on the public site'}) }}
                    <select v-model="form.globals.appearance.mode" class="select select-bordered select-sm w-full">
                        <option v-for="(label, key) in modes" :key="key" :value="key">{{ t(label) }}</option>
                    </select>
                </label>
            </section>

            <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(20rem,0.8fr)]">
                <fieldset :disabled="selected === 'system'" class="min-w-0 space-y-4">
                    <details v-for="(group, index) in colorGroups" :key="index" :open="index === 0"
                        class="rounded-box border border-base-content/10 bg-base-100 p-4 md:p-5">
                        <summary class="cursor-pointer font-semibold">{{ t(group.label) }}</summary>
                        <div class="mt-4 grid gap-3 sm:grid-cols-2">
                            <template v-for="key in (index === 0 ? group.keys : group.keys.flatMap(key => [key, key + '-content']))" :key="key">
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between gap-2 text-xs">
                                        <label :for="'theme-color-' + key" class="font-medium">{{ colorLabel(key) }}</label>
                                        <code class="text-base-content/65">{{ key }}</code>
                                    </div>
                                    <ColorInput :key="variant() + key" :input-id="'theme-color-' + key" opaque
                                        :model-value="palette(form.globals)[key] ?? ''"
                                        @update:model-value="palette(form.globals)[key] = $event.trim()"
                                        :fallback="fallbackColors[key]" :disabled="selected === 'system'"
                                        :picker-label="`${t({pl:'Wybierz kolor',en:'Choose color'})}: ${colorLabel(key)} (${key})`"
                                        :invalid="Boolean(form.errors[errorPath() + '.' + key])"
                                        :placeholder="t({pl:'Domyślny',en:'Default'})" />
                                    <p v-if="form.errors[errorPath() + '.' + key]" class="text-sm text-error">{{ form.errors[errorPath() + '.' + key] }}</p>
                                </div>
                            </template>
                        </div>
                    </details>
                    <details class="rounded-box border border-base-content/10 bg-base-100 p-4 md:p-5">
                        <summary class="cursor-pointer font-semibold">{{ t({pl:'Rozmiary, obramowania i efekty',en:'Sizes, borders and effects'}) }}</summary>
                        <div class="mt-4 grid gap-3 sm:grid-cols-2">
                            <label v-for="{ key, label, min, max, unit } in componentTokens" :key="key" class="grid gap-1 text-xs font-medium">
                                <span>{{ t(label) }}{{ unit ? ' (' + unit + ')' : '' }}</span>
                                <input v-if="unit" v-model.number="components(form.globals)[key]" type="number" :min="min" :max="max"
                                    :step="key === 'border' ? 0.5 : 1" class="input input-sm input-bordered w-full"
                                    :placeholder="t({pl:'Domyślne',en:'Default'})">
                                <select v-else v-model="components(form.globals)[key]" class="select select-sm select-bordered w-full">
                                    <option :value="undefined">{{ t({pl:'Domyślne',en:'Default'}) }}</option>
                                    <option :value="0">{{ t({pl:'Wyłączone',en:'Off'}) }}</option>
                                    <option :value="1">{{ t({pl:'Włączone',en:'On'}) }}</option>
                                </select>
                                <span v-if="form.errors[componentPath() + '.' + key]" class="text-error">{{ form.errors[componentPath() + '.' + key] }}</span>
                            </label>
                        </div>
                    </details>
                    <p class="text-sm text-base-content/75">{{ t({pl:'Puste pole zostawia domyślną wartość daisyUI dla tego wariantu. Zmiany trafiają na witrynę dopiero po zapisie.',en:'Empty fields use the daisyUI default for the variant. Changes reach the site only after saving.'}) }}</p>
                </fieldset>

                <section class="min-w-0 rounded-box border border-base-content/10 bg-base-100 p-4 xl:sticky xl:top-4">
                    <span ref="baselineSwatch" :data-theme="variant()" hidden aria-hidden="true"></span>
                    <h2 class="mb-3 text-sm font-semibold">{{ t({pl:'Podgląd na żywo',en:'Live preview'}) }} · {{ t(modes[variant()]) }}</h2>
                    <div :data-theme="variant()" data-theme-sample :style="{ ...commonThemeVariables(form.globals), ...variablesForTheme(form.globals, variant()) }"
                        class="space-y-4 rounded-box border border-base-300 bg-base-100 p-4 font-sans text-base-content">
                        <article class="card bg-base-200">
                            <div class="card-body gap-3 p-4">
                                <div class="badge badge-accent">{{ t({pl:'Przykład',en:'Example'}) }}</div>
                                <h3 class="card-title">{{ t({pl:'Nagłówek i treść',en:'Heading and content'}) }}</h3>
                                <p>{{ t({pl:'Tak kolory, tekst i odstępy współgrają w gotowych komponentach.',en:'See how color, type and spacing work together in components.'}) }}</p>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-primary">{{ t(tokenLabels.primary) }}</button>
                                    <button type="button" class="btn btn-sm btn-secondary">{{ t(tokenLabels.secondary) }}</button>
                                    <button type="button" class="btn btn-sm btn-neutral">{{ t(tokenLabels.neutral) }}</button>
                                </div>
                            </div>
                        </article>
                        <label class="grid gap-1 text-sm">{{ t({pl:'Pole formularza',en:'Form field'}) }}
                            <input class="input input-bordered w-full" :placeholder="t({pl:'Przykładowy tekst',en:'Sample text'})">
                        </label>
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="toggle toggle-primary" checked>
                            {{ t({pl:'Przełącznik',en:'Toggle'}) }}
                        </label>
                        <div class="grid grid-cols-2 gap-2 text-center text-xs">
                            <span v-for="key in colorGroups[2].keys" :key="key" class="rounded-field p-2" :style="cssColor(key)">{{ t(tokenLabels[key]) }}</span>
                        </div>
                    </div>
                </section>
            </div>
        </template>
    </ConfiguratorLayout>
</template>
