<script setup>
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { PhChartBar, PhHouse } from '@phosphor-icons/vue';
import axios from 'axios';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ModuleHeader from '@/features/admin/shared/components/ModuleHeader.vue';
import { useTranslations } from '@/Composables/useTranslations';

const props = defineProps({ connection: Object, defaultRange: Object });
const page = usePage();
const { t } = useTranslations();
const txt = (pl, en, de, fr) => t({ en, pl, de, fr });
const title = computed(() => txt('Raporty GA4', 'GA4 reports', 'GA4-Berichte', 'Rapports GA4'));
const base = computed(() => txt('Statystyki witryny', 'Site statistics', 'Website-Statistiken', 'Statistiques du site'));
const property = ref(props.connection.property || '');
const savedProperty = ref(props.connection.property || '');
const connected = ref(props.connection.configured);
const range = ref({ ...props.defaultRange });
const activeRange = ref(null);
const busy = ref(false);
const reporting = ref(false);
const report = ref(null);
const error = ref('');
const status = ref('');
const file = ref(null);
let credentialFile;
const count = new Intl.NumberFormat(page.props.locale || 'en');
const metrics = computed(() => [
    ['views', txt('Odsłony', 'Views', 'Aufrufe', 'Vues')],
    ['activeUsers', txt('Aktywni użytkownicy', 'Active users', 'Aktive Nutzer', 'Utilisateurs actifs')],
    ['sessions', txt('Sesje', 'Sessions', 'Sitzungen', 'Sessions')],
]);
const maxViews = computed(() => Math.max(1, ...(report.value?.days ?? []).map(item => item.count)));
const errors = id => ({
    property: txt('Podaj numeryczny identyfikator właściwości GA4, nie identyfikator G-…', 'Enter the numeric GA4 property ID, not the G-… measurement ID.'),
    configuration: txt('Wybierz poprawny plik JSON konta usługi (do 16 KB).', 'Choose a valid service account JSON file (up to 16 KB).'),
    credentials: txt('Google nie zaakceptował poświadczeń. Sprawdź, czy klucz konta usługi jest aktywny.', 'Google did not accept the credentials. Check whether the service account key is active.'),
    permission: txt('Sprawdź identyfikator, dostęp konta usługi do właściwości oraz czy Data API jest włączone.', 'Check the property ID, service account permission, and whether the Data API is enabled.'),
    quota: txt('Google zwrócił limit zapytań. Spróbuj ponownie później.', 'Google returned a quota limit. Try again later.'),
    network: txt('Nie udało się połączyć z Google. Spróbuj ponownie.', 'Could not reach Google. Try again.'),
    range: txt('Wybierz poprawny zakres dat, maksymalnie 366 dni.', 'Choose a valid date range of up to 366 days.'),
})[id] ?? txt('Nie udało się wykonać operacji dla GA4. Spróbuj ponownie.', 'The GA4 action failed. Try again.');

async function save() {
    busy.value = true;
    error.value = '';
    status.value = '';
    try {
        if (credentialFile?.size > 16384) {
            error.value = errors('configuration');
            return;
        }
        const { data } = await axios.patch(route('admin.statistics.ga4.store'), {
            property_id: property.value,
            ga4_credentials: credentialFile ? await credentialFile.text() : null,
        }, { headers: { Accept: 'application/json' } });
        property.value = data.property;
        savedProperty.value = data.property;
        connected.value = data.configured;
        report.value = null;
        status.value = txt('Zapisano połączenie. Pobierz raport, żeby je sprawdzić.', 'Connection saved. Load a report to verify it.');
    } catch (exception) {
        error.value = errors(exception.response?.data?.code);
    } finally {
        credentialFile = undefined;
        if (file.value) file.value.value = '';
        busy.value = false;
    }
}

async function clearConnection() {
    if (!window.confirm(txt('Usunąć poświadczenia GA4 z tej instalacji?', 'Remove the GA4 credentials from this installation?'))) return;
    busy.value = true;
    error.value = '';
    status.value = '';
    try {
        await axios.delete(route('admin.statistics.ga4.destroy'), { headers: { Accept: 'application/json' } });
        connected.value = false;
        property.value = '';
        savedProperty.value = '';
        report.value = null;
        status.value = txt('Odłączono raporty GA4.', 'GA4 reporting disconnected.');
    } catch (exception) {
        error.value = errors(exception.response?.data?.code);
    } finally {
        busy.value = false;
    }
}

async function loadReport() {
    reporting.value = true;
    error.value = '';
    report.value = null;
    const query = { ...range.value };
    try {
        const { data } = await axios.get(route('admin.statistics.ga4.report'), {
            params: query, headers: { Accept: 'application/json' },
        });
        report.value = data;
        activeRange.value = query;
    } catch (exception) {
        error.value = errors(exception.response?.data?.code);
    } finally {
        reporting.value = false;
    }
}
</script>

<template>
    <AdminLayout>
        <div class="space-y-6">
            <ModuleHeader card :title="title" :icon="PhChartBar"
                :breadcrumbs="[{ label: t('admin.dashboard.title', 'Dashboard'), url: route('admin.dashboard.index'), icon: PhHouse }, { label: base, url: route('admin.statistics.index') }, { label: title }]">
                <template #actions>
                    <Link :href="route('admin.statistics.index')" class="btn btn-sm btn-outline">{{ base }}</Link>
                </template>
            </ModuleHeader>
            <section class="space-y-4 rounded-box border border-base-300 bg-base-100 p-4 sm:p-6">
                <h2 class="font-semibold">{{ txt('Połączenie tylko do odczytu', 'Read-only connection', 'Schreibgeschützte Verbindung', 'Connexion en lecture seule') }}</h2>
                <p class="text-sm opacity-75">{{ txt('Włącz w projekcie Google Analytics Data API i nadaj kontu usługi rolę przeglądającego w wybranej właściwości GA4. To nie zmienia zbierania danych ani zgód.', 'Enable the Google Analytics Data API and grant the service account the Viewer role on the selected GA4 property. This does not change tracking or consent.') }}</p>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
                    <label class="grid gap-2 text-sm">{{ txt('Identyfikator właściwości GA4', 'GA4 property ID') }}
                        <input v-model.trim="property" required inputmode="numeric" pattern="[1-9][0-9]{2,19}" maxlength="20" class="input w-full" />
                    </label>
                    <label class="grid gap-2 text-sm">{{ txt('Plik JSON konta usługi', 'Service account JSON file') }}
                        <input ref="file" type="file" accept=".json,application/json" :required="!connected" class="file-input w-full" @change="credentialFile = $event.target.files[0]" />
                        <span v-if="connected" class="text-xs opacity-70">{{ txt('Klucz jest zapisany. Wybierz plik tylko, jeśli chcesz go wymienić.', 'A key is saved. Select a file only to replace it.') }}</span>
                    </label>
                    <div class="flex flex-wrap gap-2 sm:col-span-2">
                        <button class="btn btn-sm btn-primary" :disabled="busy || reporting">{{ t('admin.settings.save_changes', 'Save Changes') }}</button>
                        <button v-if="savedProperty || connected" type="button" class="btn btn-sm btn-outline" :disabled="busy || reporting" @click="clearConnection">{{ txt('Odłącz GA4', 'Disconnect GA4') }}</button>
                    </div>
                </form>
                <p v-if="status" role="status" class="text-sm text-success">{{ status }}</p>
                <p v-if="error" role="alert" class="text-sm text-error">{{ error }}</p>
            </section>
            <form v-if="connected" class="flex flex-wrap items-end gap-3 rounded-box border border-base-300 bg-base-100 p-4" @submit.prevent="loadReport">
                <label class="grid gap-2 text-sm">{{ txt('Od', 'From', 'Von', 'Du') }}<input v-model="range.from" type="date" required :max="defaultRange.to" class="input input-sm" /></label>
                <label class="grid gap-2 text-sm">{{ txt('Do', 'To', 'Bis', 'Au') }}<input v-model="range.to" type="date" required :min="range.from" :max="defaultRange.to" class="input input-sm" /></label>
                <button class="btn btn-sm btn-primary" :disabled="busy || reporting || property !== savedProperty">{{ txt('Pobierz raport', 'Load report') }}</button>
                <span v-if="reporting" role="status" class="text-sm">{{ txt('Pobieranie danych z Google…', 'Loading data from Google…') }}</span>
            </form>
            <template v-if="report">
                <p class="text-sm opacity-70">{{ activeRange.from }} – {{ activeRange.to }} · {{ report.timezone || 'GA4' }}</p>
                <p v-if="report.sampled || report.thresholded" role="status" class="alert alert-warning text-sm">
                    {{ txt('Google oznaczył ten raport jako próbkowany lub objęty progami prywatności. Wyniki mogą być niepełne.', 'Google marked this report as sampled or subject to privacy thresholds. Results may be incomplete.') }}
                </p>
                <div class="grid gap-4 sm:grid-cols-3">
                    <div v-for="[key, label] in metrics" :key="key" class="rounded-box border border-base-300 bg-base-100 p-4">
                        <p class="text-sm opacity-70">{{ label }}</p>
                        <p class="text-2xl font-semibold tabular-nums">{{ report.totals[key] === null ? '—' : count.format(report.totals[key]) }}</p>
                    </div>
                </div>
                <section class="space-y-3 rounded-box border border-base-300 bg-base-100 p-4">
                    <h2 class="font-semibold">{{ txt('Odsłony dziennie', 'Daily views') }}</h2>
                    <p v-if="!report.days.length" class="text-sm opacity-70">{{ txt('Google nie zwrócił danych dla tego okresu.', 'Google returned no data for this range.') }}</p>
                    <div v-else class="grid max-h-64 grid-cols-[auto_1fr_auto] items-center gap-x-3 gap-y-2 overflow-y-auto text-sm">
                        <template v-for="day in report.days" :key="day.label">
                            <span>{{ day.label }}</span><progress class="progress progress-primary w-full" :aria-label="day.label" :value="day.count" :max="maxViews"></progress><span class="tabular-nums">{{ count.format(day.count) }}</span>
                        </template>
                    </div>
                </section>
                <div class="grid gap-4 lg:grid-cols-2">
                    <section v-for="[key, label] in [['pages', txt('Najczęściej oglądane strony · odsłony', 'Top pages · views')], ['channels', txt('Kanały pozyskania · sesje', 'Acquisition channels · sessions')]]"
                        :key="key" class="min-w-0 space-y-3 rounded-box border border-base-300 bg-base-100 p-4">
                        <h2 class="font-semibold">{{ label }}</h2>
                        <dl class="grid grid-cols-[minmax(0,1fr)_auto] gap-2 text-sm">
                            <template v-for="(row, index) in report[key]" :key="index">
                                <dt class="break-all">{{ row.label }}</dt><dd class="tabular-nums">{{ count.format(row.count) }}</dd>
                            </template>
                        </dl>
                    </section>
                </div>
            </template>
        </div>
    </AdminLayout>
</template>
