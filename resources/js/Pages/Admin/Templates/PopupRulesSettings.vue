<script setup>
import { ref, watch } from 'vue';
import { useTranslations } from '@/Composables/useTranslations';

const props = defineProps({ rules: Object, id: Number, errors: Object });
const enabled = defineModel('enabled', { type: Boolean });
const { t } = useTranslations();
const paths = ref((props.rules.paths || []).join('\n'));
const lines = value => value.split(/\r?\n/).map(line => line.trim()).filter(Boolean);
watch(() => props.rules.paths, value => {
    if (JSON.stringify(value || []) !== JSON.stringify(lines(paths.value))) paths.value = (value || []).join('\n');
});
</script>

<template>
    <fieldset class="space-y-4 border-t border-base-content/10 pt-4">
        <div>
            <h3 class="text-sm font-semibold">{{ t({pl:'Wyświetlanie popupu',en:'Popup display'}) }}</h3>
            <p class="mt-1 text-xs text-base-content/70">{{ t({pl:'Treść ustawiasz na płótnie. Tutaj wybierasz, gdzie i kiedy ma się otworzyć.',en:'Build the content on the canvas. Choose where and when it opens here.'}) }}</p>
        </div>
        <label class="flex items-start gap-2 text-sm">
            <input v-model="enabled" class="checkbox checkbox-sm checkbox-primary" type="checkbox">
            {{ t({pl:'Aktywny po zapisaniu',en:'Active after saving'}) }}
        </label>
        <label class="grid gap-1 text-xs font-medium">
            {{ t({pl:'Gdzie wyświetlać?',en:'Where to show?'}) }}
            <select v-model="rules.scope" class="select select-bordered select-sm w-full">
                <option value="all">{{ t({pl:'Cała witryna',en:'Entire site'}) }}</option>
                <option value="home">{{ t({pl:'Tylko strona główna',en:'Homepage only'}) }}</option>
                <option value="paths">{{ t({pl:'Wybrane adresy',en:'Selected paths'}) }}</option>
            </select>
        </label>
        <label v-if="rules.scope === 'paths'" class="grid gap-1 text-xs font-medium">
            {{ t({pl:'Adresy, po jednym w wierszu',en:'Paths, one per line'}) }}
            <textarea v-model="paths" class="textarea textarea-bordered w-full font-mono" rows="3"
                placeholder="/kontakt" @input="rules.paths = lines($event.target.value)"></textarea>
            <span class="font-normal text-base-content/70">{{ t({pl:'Wpisz ścieżkę bez domeny. Z kodem języka, np. /pl/kontakt, ograniczysz ją do tej wersji.',en:'Enter paths without the domain. Include the locale, such as /en/contact, to limit it to that version.'}) }}</span>
        </label>
        <label class="grid gap-1 text-xs font-medium">
            {{ t({pl:'Kiedy otwierać?',en:'When to open?'}) }}
            <select v-model="rules.trigger" class="select select-bordered select-sm w-full">
                <option value="manual">{{ t({pl:'Tylko po kliknięciu linku lub przycisku',en:'Only from a link or button'}) }}</option>
                <option value="delay">{{ t({pl:'Po czasie od wejścia',en:'After a delay'}) }}</option>
                <option value="scroll">{{ t({pl:'Po przewinięciu strony',en:'After scrolling'}) }}</option>
            </select>
        </label>
        <label v-if="rules.trigger === 'delay'" class="grid gap-1 text-xs font-medium">
            {{ t({pl:'Opóźnienie (s)',en:'Delay (s)'}) }}
            <input v-model.number="rules.delay" type="number" min="1" max="120" class="input input-bordered input-sm w-full">
        </label>
        <label v-if="rules.trigger === 'scroll'" class="grid gap-1 text-xs font-medium">
            {{ t({pl:'Przewinięcie strony (%)',en:'Page scroll (%)'}) }}
            <input v-model.number="rules.scroll" type="number" min="10" max="100" class="input input-bordered input-sm w-full">
        </label>
        <label v-if="rules.trigger !== 'manual'" class="grid gap-1 text-xs font-medium">
            {{ t({pl:'Limit automatycznych wyświetleń',en:'Automatic display limit'}) }}
            <select v-model="rules.frequency" class="select select-bordered select-sm w-full">
                <option value="session">{{ t({pl:'Raz w karcie przeglądarki',en:'Once per browser tab'}) }}</option>
                <option value="page">{{ t({pl:'Raz przy każdym wejściu na stronę',en:'Once on each page visit'}) }}</option>
            </select>
        </label>
        <p v-if="id" class="rounded-box bg-base-200 p-2 text-xs">
            {{ t({pl:'Adres linku otwierającego:',en:'Opening link:'}) }} <code>#popup-{{ id }}</code><br>
            {{ t({pl:'Adres przycisku zamykającego w treści:',en:'Closing button link in popup content:'}) }} <code>#popup-close</code>
        </p>
        <p v-else class="text-xs text-base-content/70">{{ t({pl:'Zapisz popup, żeby otrzymać adres linku otwierającego.',en:'Save the popup to get its opening link.'}) }}</p>
        <p v-for="[key, message] in Object.entries(errors || {}).filter(([key]) => key.startsWith('popup_rules'))"
            :key="key" role="alert" class="text-xs text-error">{{ message }}</p>
    </fieldset>
</template>
