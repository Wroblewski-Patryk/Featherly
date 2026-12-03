<script setup>
import { computed } from 'vue';
import { useTranslations } from '@/Composables/useTranslations';
import { mapLocation } from '../../utils/mapLocation';

const props = defineProps({ modelValue: Object, sharedMediaContent: Object });
const { t } = useTranslations();
const ui = (pl, en) => t({ pl, en });
const shared = computed(() => props.sharedMediaContent || props.modelValue);
const map = computed(() => mapLocation({
    provider: shared.value.provider, latitude: shared.value.latitude, longitude: shared.value.longitude,
    address: props.modelValue.address, embed: shared.value.embed,
}));
</script>

<template>
    <fieldset class="grid gap-3">
        <legend class="mb-3 text-xs font-semibold">{{ ui('Lokalizacja', 'Location') }}</legend>
        <label class="grid gap-1 text-xs">
            {{ ui('Sposób wyświetlania', 'Display mode') }}
            <select :value="shared.provider || 'link'" class="select select-sm select-bordered w-full" @change="shared.provider = $event.target.value">
                <option value="link">{{ ui('Tylko link do trasy', 'Directions link only') }}</option>
                <option value="google">Google Maps</option>
                <option value="osm">OpenStreetMap</option>
            </select>
        </label>
        <label class="grid gap-1 text-xs">
            {{ ui('Adres lub nazwa miejsca', 'Address or place name') }}
            <input v-model="modelValue.address" type="text" maxlength="300" class="input input-sm input-bordered w-full" />
        </label>
        <template v-if="shared.provider === 'osm'">
            <div class="grid grid-cols-2 gap-2">
                <label class="grid gap-1 text-xs">{{ ui('Szerokość geogr.', 'Latitude') }}
                    <input v-model.number="shared.latitude" type="number" step="any" min="-85" max="85" class="input input-sm input-bordered w-full" />
                </label>
                <label class="grid gap-1 text-xs">{{ ui('Długość geogr.', 'Longitude') }}
                    <input v-model.number="shared.longitude" type="number" step="any" min="-180" max="180" class="input input-sm input-bordered w-full" />
                </label>
            </div>
            <p v-if="!map.source" class="text-xs">{{ ui('Wpisz współrzędne w stopniach dziesiętnych.', 'Enter coordinates in decimal degrees.') }}</p>
        </template>
        <template v-else-if="shared.provider === 'google'">
            <label class="grid gap-1 text-xs">{{ ui('Adres lub kod osadzenia Google Maps', 'Google Maps embed URL or snippet') }}
                <textarea v-model="shared.embed" maxlength="10000" rows="3" spellcheck="false" class="textarea textarea-bordered w-full"
                    placeholder="https://www.google.com/maps/embed?pb=…" />
            </label>
            <p class="text-xs">{{ ui('W Google Maps: Udostępnij → Umieść mapę → Kopiuj HTML. Featherly użyje tylko adresu mapy.', 'In Google Maps: Share → Embed a map → Copy HTML. Featherly uses only the map URL.') }}</p>
            <p v-if="shared.embed && !map.source" class="text-xs text-error">{{ ui('Nie rozpoznano adresu osadzenia. Na stronie pozostanie link do trasy, jeśli jest ustawiony adres.', 'Embed URL not recognized. The directions link remains available if an address is set.') }}</p>
        </template>
    </fieldset>
    <fieldset v-if="shared.provider && shared.provider !== 'link'" class="mt-5 grid gap-3">
        <legend class="mb-3 text-xs font-semibold">{{ ui('Widok mapy', 'Map view') }}</legend>
        <label class="grid gap-1 text-xs">{{ ui('Wysokość (px)', 'Height (px)') }}
            <input v-model.number="shared.height" class="input input-sm input-bordered w-full" type="number" min="240" max="720" step="1" />
        </label>
        <label v-if="shared.provider === 'osm'" class="grid gap-1 text-xs">{{ ui('Przybliżenie', 'Zoom') }} ({{ shared.zoom || 15 }})
            <input v-model.number="shared.zoom" type="range" min="3" max="19" step="1" class="range range-sm range-primary w-full" />
        </label>
    </fieldset>
</template>
