<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { PhMapPin } from '@phosphor-icons/vue';
import { mapLocation } from '../utils/mapLocation';

const props = defineProps({ content: Object, locale: String, preview: Boolean, pageUrl: String });
const map = computed(() => mapLocation(props.content));
const provider = computed(() => props.content?.provider === 'osm' ? 'OpenStreetMap' : 'Google Maps');
const active = ref(false);
const display = ref(null);
const control = ref(null);
const label = (pl, en, de, fr) => ({ pl, en, de, fr }[props.locale] || en);
const frameTitle = computed(() => [provider.value, map.value.label].filter(Boolean).join(' — '));
watch(() => [map.value.source, props.pageUrl], () => { active.value = false; });

async function toggle() {
    if (props.preview || !map.value.source) return;
    active.value = !active.value;
    await nextTick();
    (active.value ? display.value : control.value)?.focus({ preventScroll: true });
}
</script>

<template>
    <figure v-if="map.label || map.route || map.source || preview" class="rounded-box border border-base-300 bg-base-100 text-base-content overflow-hidden">
        <iframe v-if="active && !preview && map.source" ref="display" :src="map.source"
            :title="frameTitle" :style="{ height: `${map.size}px` }" class="block w-full border-0"
            referrerpolicy="no-referrer" sandbox="allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox" />
        <div v-else-if="map.source || (preview && !map.route)" class="flex flex-col items-center justify-center gap-2 bg-base-200 p-4 text-center"
            :style="{ minHeight: `${map.size}px` }">
            <PhMapPin class="size-8 text-primary" aria-hidden="true" />
            <span class="font-semibold">{{ map.source ? provider : label('Mapa', 'Map', 'Karte', 'Carte') }}</span>
            <p v-if="preview" class="text-sm">{{ map.source
                ? label('Podgląd bez połączenia z dostawcą.', 'Preview without connecting to the provider.', 'Vorschau ohne Verbindung zum Anbieter.', 'Aperçu sans connexion au fournisseur.')
                : label('Ustaw lokalizację w zakładce Treść.', 'Set the location in the Content tab.', 'Standort im Tab „Inhalt“ festlegen.', 'Définissez le lieu dans l’onglet Contenu.') }}</p>
            <p v-else class="text-sm">{{ label('Mapa po włączeniu połączy się z zewnętrznym dostawcą.', 'Loading the map connects to an external provider.', 'Beim Laden wird eine Verbindung zum externen Anbieter hergestellt.', 'Le chargement de la carte contacte un fournisseur externe.') }}</p>
        </div>
        <figcaption v-if="map.label || map.route || (map.source && !preview)" class="flex flex-wrap items-center gap-3 p-4">
            <span v-if="map.label" class="break-words">{{ map.label }}</span>
            <a v-if="map.route && !preview" :href="map.route" class="link link-primary" target="_blank" rel="noopener noreferrer">
                {{ content?.provider === 'osm' && map.source
                    ? label('Otwórz w OpenStreetMap', 'Open in OpenStreetMap', 'In OpenStreetMap öffnen', 'Ouvrir dans OpenStreetMap')
                    : label('Wyznacz trasę (Google Maps)', 'Get directions (Google Maps)', 'Route planen (Google Maps)', 'Itinéraire (Google Maps)') }}
            </a>
            <span v-else-if="map.route && preview" class="text-sm text-base-content/70">
                {{ label('Link do mapy', 'Map link', 'Kartenlink', 'Lien vers la carte') }}
            </span>
            <button v-if="map.source && !preview" ref="control" class="btn btn-sm btn-outline" type="button"
                :aria-expanded="active" @click="toggle">{{ active
                    ? label('Wyłącz osadzoną mapę', 'Unload embedded map', 'Karte deaktivieren', 'Désactiver la carte')
                    : label('Wczytaj mapę', 'Load map', 'Karte laden', 'Charger la carte') }}</button>
        </figcaption>
    </figure>
</template>
