<script setup>
import { computed } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { PhChartBar, PhHouse } from '@phosphor-icons/vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ModuleHeader from '@/features/admin/shared/components/ModuleHeader.vue';
import { useTranslations } from '@/Composables/useTranslations';

const props = defineProps({ enabled: Boolean, filters: Object, report: Object, contentLanguages: Array, today: String });
const page = usePage();
const { t } = useTranslations();
const txt = (pl, en, de, fr) => t({ en, pl, de, fr });
const title = computed(() => txt('Statystyki witryny', 'Site statistics', 'Website-Statistiken', 'Statistiques du site'));
const settings = useForm({ enabled: props.enabled });
const filters = useForm({ ...props.filters, content_locale: props.filters?.content_locale || '' });
const numbers = computed(() => new Intl.NumberFormat(page.props.locale || 'en'));
const days = computed(() => props.report.days ?? []);
const axis = computed(() => Math.max(1, ...days.value.map(day => day.views)));
const series = computed(() => days.value.map((day, index) => {
    const x = days.value.length === 1 ? 320 : 12 + (index / (days.value.length - 1)) * 616;
    return [x, 132 - (day.views / axis.value) * 112];
}));
const dateLabel = date => new Intl.DateTimeFormat(page.props.locale || 'en', {
    day: 'numeric', month: 'short', timeZone: 'UTC',
}).format(new Date(date + 'T00:00:00Z'));
const sourceLabel = id => ({
    direct: txt('Brak informacji o źródle', 'No referrer', 'Keine Herkunftsinformation', 'Aucune source détectée'),
    internal: txt('Nawigacja w witrynie', 'Navigation within site', 'Navigation innerhalb der Website', 'Navigation interne'),
    search: txt('Wyszukiwarki', 'Search engines', 'Suchmaschinen', 'Moteurs de recherche'),
    social: txt('Media społecznościowe', 'Social media', 'Soziale Medien', 'Réseaux sociaux'),
    other: txt('Inne strony', 'Other sites', 'Andere Websites', 'Autres sites'),
})[id] ?? id;

function applyFilters() {
    filters.get(route('admin.statistics.index'), { preserveScroll: true, preserveState: true, replace: true });
}

function preset(length) {
    const end = new Date(props.today + 'T00:00:00Z');
    end.setUTCDate(end.getUTCDate() - length + 1);
    filters.from = end.toISOString().slice(0, 10);
    filters.to = props.today;
    applyFilters();
}
</script>

<template>
    <AdminLayout>
        <div class="space-y-6">
            <ModuleHeader card :title="title" :icon="PhChartBar"
                :breadcrumbs="[{ label: t('admin.dashboard.title', 'Dashboard'), url: route('admin.dashboard.index'), icon: PhHouse }, { label: title }]"
                :description="txt('Lokalne dane, niezależne od Google Analytics.', 'Local data, independent of Google Analytics.', 'Lokale Daten, unabhängig von Google Analytics.', 'Données locales, indépendantes de Google Analytics.')">
                <template #actions>
                    <Link :href="route('admin.statistics.ga4')" class="btn btn-sm btn-outline">{{ txt('Raporty GA4', 'GA4 reports', 'GA4-Berichte', 'Rapports GA4') }}</Link>
                </template>
            </ModuleHeader>

            <form class="flex flex-wrap items-center gap-3 rounded-box border border-base-300 bg-base-100 p-4"
                @submit.prevent="settings.patch(route('admin.statistics.store'), { preserveScroll: true })">
                <div class="flex-1 space-y-2">
                    <label class="flex w-fit items-center gap-2 font-medium">
                        <input v-model="settings.enabled" type="checkbox" class="toggle toggle-sm toggle-primary" />
                        {{ txt('Zliczaj lokalne odsłony', 'Count local page views', 'Lokale Seitenaufrufe zählen', 'Compter les vues locales') }}
                    </label>
                    <p class="text-sm text-base-content/70">
                        {{ txt('Featherly zapisuje sumy bez nowych ciasteczek, adresów IP i identyfikatorów odwiedzających.', 'Featherly stores totals without adding cookies or recording IP addresses or visitor identifiers.', 'Featherly speichert Summen ohne neue Cookies, IP-Adressen oder Besucher-IDs.', 'Featherly enregistre des totaux sans nouveaux cookies, adresses IP ni identifiants de visiteur.') }}
                    </p>
                    <p v-if="settings.recentlySuccessful" role="status" class="text-sm text-success">{{ txt('Zapisano ustawienie.', 'Setting saved.', 'Einstellung gespeichert.', 'Paramètre enregistré.') }}</p>
                    <p v-if="settings.errors.enabled" role="alert" class="text-sm text-error">{{ settings.errors.enabled }}</p>
                </div>
                <button class="btn btn-sm btn-primary" :disabled="settings.processing || !settings.isDirty">{{ t('admin.settings.save_changes', 'Save Changes') }}</button>
            </form>

            <form class="flex flex-wrap items-end gap-3 rounded-box border border-base-300 bg-base-100 p-4" @submit.prevent="applyFilters">
                <label class="grid gap-1 text-sm">{{ txt('Od (UTC)', 'From (UTC)', 'Von (UTC)', 'Du (UTC)') }}
                    <input v-model="filters.from" type="date" :max="today" required class="input input-sm" />
                </label>
                <label class="grid gap-1 text-sm">{{ txt('Do (UTC)', 'To (UTC)', 'Bis (UTC)', 'Au (UTC)') }}
                    <input v-model="filters.to" type="date" :max="today" :min="filters.from" required class="input input-sm" />
                </label>
                <label class="grid gap-1 text-sm">{{ txt('Język treści', 'Content language', 'Inhaltssprache', 'Langue du contenu') }}
                    <select v-model="filters.content_locale" class="select select-sm">
                        <option value="">{{ txt('Wszystkie języki', 'All languages', 'Alle Sprachen', 'Toutes les langues') }}</option>
                        <option v-for="language in contentLanguages" :key="language.code" :value="language.code">{{ language.name }}</option>
                    </select>
                </label>
                <button class="btn btn-sm btn-primary" :disabled="filters.processing">{{ txt('Pokaż', 'Apply', 'Anwenden', 'Appliquer') }}</button>
                <div class="flex flex-wrap gap-1">
                    <button v-for="length in [7, 30, 90]" :key="length" type="button" class="btn btn-sm btn-ghost" :disabled="filters.processing" @click="preset(length)">
                        {{ length }} {{ txt('dni', 'days', 'Tage', 'jours') }}
                    </button>
                    <button type="button" class="btn btn-sm btn-ghost" :disabled="filters.processing" @click="router.reload()">{{ txt('Odśwież', 'Refresh', 'Aktualisieren', 'Actualiser') }}</button>
                </div>
                <p v-if="filters.hasErrors" class="w-full text-sm text-error" role="alert">{{ Object.values(filters.errors).join(' ') }}</p>
            </form>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="rounded-box border border-base-300 bg-base-100 p-5">
                    <p class="text-sm text-base-content/70">{{ txt('Odsłony', 'Page views', 'Seitenaufrufe', 'Pages vues') }}</p>
                    <p class="mt-1 text-3xl font-semibold tabular-nums">{{ numbers.format(report.views) }}</p>
                    <p class="mt-1 text-xs text-base-content/65">{{ txt('To liczba odsłon, nie osób.', 'Counts views, not people.', 'Zählt Aufrufe, nicht Besucher.', 'Compte les vues, pas les visiteurs.') }}</p>
                </div>
                <div class="rounded-box border border-base-300 bg-base-100 p-5">
                    <p class="text-sm text-base-content/70">{{ txt('Ścieżki z odsłonami', 'Paths with views', 'Pfade mit Aufrufen', 'Chemins consultés') }}</p>
                    <p class="mt-1 text-3xl font-semibold tabular-nums">{{ numbers.format(report.paths) }}</p>
                </div>
            </div>
            <section class="space-y-4 rounded-box border border-base-300 bg-base-100 p-5">
                <h2 class="font-semibold">{{ txt('Odsłony według dnia', 'Daily page views', 'Tägliche Seitenaufrufe', 'Pages vues par jour') }}</h2>
                <div v-if="report.views" aria-hidden="true">
                    <svg viewBox="0 0 640 140" class="w-full text-primary" preserveAspectRatio="none">
                        <path d="M12 132 H628" class="stroke-base-300" fill="none" />
                        <polyline v-if="series.length > 1" :points="series.map(point => point.join(',')).join(' ')"
                            stroke="currentColor" fill="none" stroke-width="2.5" vector-effect="non-scaling-stroke" />
                        <circle v-else-if="series.length" :cx="series[0][0]" :cy="series[0][1]" r="4" fill="currentColor" />
                    </svg>
                    <div class="flex justify-between text-xs text-base-content/65"><span>{{ dateLabel(days[0].date) }}</span><span>{{ dateLabel(days.at(-1).date) }}</span></div>
                </div>
                <p v-else class="text-sm text-base-content/70">{{ txt('Brak odsłon w tym zakresie. Nie uzupełniamy danych wstecz.', 'No views in this range. Historical data is not backfilled.', 'Keine Aufrufe im Zeitraum. Daten werden nicht nachgetragen.', 'Aucune vue sur cette période. Pas de données rétroactives.') }}</p>
                <details v-if="report.views">
                    <summary class="cursor-pointer text-sm">{{ txt('Pokaż dane wykresu', 'Show chart data', 'Diagrammdaten anzeigen', 'Afficher les données du graphique') }}</summary>
                    <dl class="mt-3 grid max-h-64 grid-cols-[1fr_auto] gap-2 overflow-y-auto text-sm">
                        <template v-for="day in days" :key="day.date"><dt>{{ day.date }}</dt><dd class="tabular-nums">{{ numbers.format(day.views) }}</dd></template>
                    </dl>
                </details>
            </section>

            <div class="grid gap-4 lg:grid-cols-[2fr_1fr]">
                <section class="min-w-0 overflow-hidden rounded-box border border-base-300 bg-base-100">
                    <h2 class="p-4 font-semibold">{{ txt('Najczęściej odwiedzane strony', 'Most viewed pages', 'Meistbesuchte Seiten', 'Pages les plus consultées') }}</h2>
                    <table v-if="report.top.length" class="table table-sm">
                        <thead><tr><th>{{ txt('Ścieżka', 'Path', 'Pfad', 'Chemin') }}</th><th class="text-right">{{ txt('Odsłony', 'Views', 'Aufrufe', 'Vues') }}</th></tr></thead>
                        <tbody><tr v-for="row in report.top" :key="row.path"><td class="break-all font-mono">{{ row.path }}</td><td class="text-right tabular-nums">{{ numbers.format(row.views) }}</td></tr></tbody>
                    </table>
                    <p v-else class="px-4 pb-4 text-sm text-base-content/70">{{ txt('Nie ma danych dla wybranych filtrów.', 'No data for the selected filters.', 'Keine Daten für die gewählten Filter.', 'Aucune donnée pour ces filtres.') }}</p>
                </section>
                <section class="min-w-0 rounded-box border border-base-300 bg-base-100 p-4">
                    <h2 class="font-semibold">{{ txt('Źródła odsłon', 'View sources', 'Herkunft der Aufrufe', 'Sources des vues') }}</h2>
                    <dl v-if="report.sources.length" class="mt-3 grid grid-cols-[1fr_auto] gap-3 text-sm">
                        <template v-for="row in report.sources" :key="row.source">
                            <dt>{{ sourceLabel(row.source) }}</dt><dd class="text-right tabular-nums">{{ numbers.format(row.views) }}</dd>
                        </template>
                    </dl>
                    <p v-else class="mt-3 text-sm text-base-content/70">{{ txt('Brak danych o źródłach.', 'No source data.', 'Keine Herkunftsdaten.', 'Aucune source enregistrée.') }}</p>
                </section>
            </div>
        </div>
    </AdminLayout>
</template>
