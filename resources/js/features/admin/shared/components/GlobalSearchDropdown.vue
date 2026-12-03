<script setup>
import { onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { PhMagnifyingGlass } from '@phosphor-icons/vue';
import { useTranslations } from '@/Composables/useTranslations';
import { topbarFieldClass } from './topbarAppearance';

const { t } = useTranslations();

const query = ref('');
const results = ref([]);
const isOpen = ref(false);
const isLoading = ref(false);
const hasError = ref(false);
const activeIndex = ref(-1);
const searchInput = ref(null);
const searchRoot = ref(null);
const resultsId = `admin-search-results-${useId()}`;
let debounceId = null;
let request = null;

defineExpose({ focus: () => searchInput.value?.focus() });

const typeBadgeClass = (type) => {
    if (type === 'page') return 'badge-info';
    if (type === 'post') return 'badge-success';
    if (type === 'project') return 'badge-warning';
    return 'badge-ghost';
};

const typeLabels = {
    page: { pl: 'Strona', en: 'Page', de: 'Seite', fr: 'Page' },
    post: { pl: 'Wpis', en: 'Post', de: 'Beitrag', fr: 'Article' },
    project: { pl: 'Projekt', en: 'Project', de: 'Projekt', fr: 'Projet' },
    form: { pl: 'Formularz', en: 'Form', de: 'Formular', fr: 'Formulaire' },
    media: { pl: 'Plik', en: 'Media', de: 'Datei', fr: 'Média' },
};
const statusLabels = {
    draft: { pl: 'Szkic', en: 'Draft', de: 'Entwurf', fr: 'Brouillon' },
    published: { pl: 'Opublikowano', en: 'Published', de: 'Veröffentlicht', fr: 'Publié' },
    planned: { pl: 'Zaplanowano', en: 'Scheduled', de: 'Geplant', fr: 'Planifié' },
    archived: { pl: 'Archiwum', en: 'Archived', de: 'Archiviert', fr: 'Archivé' },
};
function displaySubtitle(subtitle) {
    const [status, slug] = (subtitle || '').split(' · ', 2);
    return statusLabels[status] ? [t(statusLabels[status]), slug].filter(Boolean).join(' · ') : subtitle;
}

const closeDropdown = () => {
    isOpen.value = false;
    activeIndex.value = -1;
};

const openDropdown = () => {
    if (Array.from(query.value.trim()).length < 2) return;
    isOpen.value = true;
};

const search = async (term) => {
    const controller = new AbortController();
    request = controller;

    try {
        const searchUrl = `${route('admin.search.index')}?query=${encodeURIComponent(term)}&limit=8`;
        const response = await fetch(searchUrl, {
            signal: controller.signal,
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`Search failed with status ${response.status}`);
        }

        const payload = await response.json();
        if (controller.signal.aborted) return;
        results.value = payload?.data?.results ?? payload?.results ?? [];
        activeIndex.value = results.value.length > 0 ? 0 : -1;
    } catch {
        if (controller.signal.aborted) return;
        results.value = [];
        hasError.value = true;
    } finally {
        if (request === controller) {
            request = null;
            isLoading.value = false;
        }
    }
};

const navigateToResult = (result) => {
    if (!result?.url) return;
    window.location.assign(result.url);
};

const onKeyDown = (event) => {
    if (!isOpen.value) {
        if (event.key === 'ArrowDown' && results.value.length > 0) {
            isOpen.value = true;
            activeIndex.value = 0;
            event.preventDefault();
        }
        return;
    }

    if (event.key === 'Escape') {
        closeDropdown();
        return;
    }

    if (event.key === 'ArrowDown') {
        if (results.value.length > 0) {
            activeIndex.value = (activeIndex.value + 1) % results.value.length;
        }
        event.preventDefault();
        return;
    }

    if (event.key === 'ArrowUp') {
        if (results.value.length > 0) {
            activeIndex.value = (activeIndex.value - 1 + results.value.length) % results.value.length;
        }
        event.preventDefault();
        return;
    }

    if (event.key === 'Enter') {
        if (activeIndex.value >= 0 && results.value[activeIndex.value]) {
            navigateToResult(results.value[activeIndex.value]);
            event.preventDefault();
        }
    }
};

const onClickOutside = (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    if (searchRoot.value?.contains(target)) return;
    closeDropdown();
};

function stopSearch() {
    clearTimeout(debounceId);
    request?.abort();
    request = null;
}

watch(query, (value) => {
    stopSearch();
    const term = value.trim();
    results.value = [];
    activeIndex.value = -1;
    hasError.value = false;
    isLoading.value = Array.from(term).length >= 2;
    if (!isLoading.value) {
        closeDropdown();
        return;
    }
    openDropdown();
    debounceId = setTimeout(() => {
        search(term);
    }, 250);
});

onMounted(() => {
    window.addEventListener('pointerdown', onClickOutside);
});

onBeforeUnmount(() => {
    window.removeEventListener('pointerdown', onClickOutside);
    stopSearch();
});
</script>

<template>
    <div ref="searchRoot" class="relative w-full max-w-xl" data-global-search
         @focusout="!searchRoot?.contains($event.relatedTarget) && closeDropdown()">
        <label :class="[topbarFieldClass, 'flex w-full items-center gap-2']">
            <PhMagnifyingGlass aria-hidden="true" class="size-4 text-base-content/65" />
            <input
                ref="searchInput"
                v-model="query"
                type="search"
                role="combobox"
                autocomplete="off"
                aria-autocomplete="list"
                maxlength="120"
                class="min-w-0 grow"
                :aria-expanded="isOpen"
                :aria-controls="isOpen ? resultsId : undefined"
                :aria-activedescendant="isOpen && activeIndex >= 0 ? `${resultsId}-${activeIndex}` : undefined"
                :aria-label="t('admin.search.open', 'Search in admin')"
                :placeholder="t({ pl: 'Szukaj w panelu…', en: 'Search admin…', de: 'Im Adminbereich suchen…', fr: 'Rechercher dans le panneau…' })"
                @focus="openDropdown"
                @keydown="onKeyDown"
            />
            <span v-if="isLoading" aria-hidden="true" class="loading loading-spinner loading-xs"></span>
        </label>

        <div v-if="isOpen" class="absolute z-[60] mt-2 max-h-[60dvh] w-full overflow-y-auto rounded-box border border-base-300 bg-base-100 shadow-xl">
            <div v-if="hasError" role="status" class="p-3 text-sm text-error">
                {{ t('admin.search.error', 'Search is temporarily unavailable.') }}
            </div>
            <div v-else-if="isLoading" role="status" class="p-3 text-sm opacity-70">
                {{ t('admin.search.loading', 'Searching...') }}
            </div>
            <div v-else-if="results.length === 0" role="status" class="p-3 text-sm opacity-70">
                {{ t('admin.search.empty', 'No matching results.') }}
            </div>
            <ul :id="resultsId" role="listbox" :aria-label="t({ pl: 'Wyniki wyszukiwania', en: 'Search results', de: 'Suchergebnisse', fr: 'Résultats de recherche' })"
                class="p-1" :class="{ 'sr-only': !results.length }">
                <li
                    v-for="(result, index) in results"
                    :key="`${result.type}-${result.id}`"
                    :id="`${resultsId}-${index}`"
                    role="option"
                    :aria-selected="index === activeIndex"
                    class="flex cursor-pointer items-center justify-between gap-3 rounded-field px-3 py-2"
                    :class="{ 'bg-base-200': index === activeIndex }"
                    @mousedown.prevent
                    @mouseenter="activeIndex = index"
                    @click="navigateToResult(result)"
                >
                        <div class="min-w-0 text-left">
                            <div class="font-medium truncate">{{ result.title }}</div>
                            <div class="text-xs opacity-70 truncate">{{ displaySubtitle(result.subtitle) }}</div>
                        </div>
                        <span class="badge badge-sm shrink-0" :class="typeBadgeClass(result.type)">
                            {{ t(typeLabels[result.type] || result.type) }}
                        </span>
                </li>
            </ul>
        </div>
    </div>
</template>
