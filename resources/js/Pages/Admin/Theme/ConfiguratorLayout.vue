<script setup>
import { ref, markRaw } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ModuleHeader from '@/features/admin/shared/components/ModuleHeader.vue';
import { PhCheckCircle, PhFloppyDisk, PhPaintRoller } from '@phosphor-icons/vue';
import { useTranslations } from '@/Composables/useTranslations';

const props = defineProps({
    title: String,
    description: String,
    breadcrumbs: Array,
    colorsPage: Boolean,
    section: String,
});

const { t } = useTranslations();
const page = usePage();

// We initialize the form with global data so it can be saved from any tab
const initialConfig = page.props.themeConfig || page.props.theme_config || {
    globals: {
        colors: {},
        fonts: {},
        borderRadius: {},
        layout: {}
    },
    block_defaults: {}
};

const appearance = initialConfig.globals?.appearance || {};
const form = useForm({
    globals: {
        ...initialConfig.globals,
        colors: { ...initialConfig.globals?.colors },
        appearance: {
            mode: appearance.mode || 'light',
            darkColors: { ...appearance.darkColors },
            lightComponents: { ...appearance.lightComponents },
            darkComponents: { ...appearance.darkComponents },
        },
    },
    block_defaults: initialConfig.block_defaults || {}
});

const isSaving = ref(false);
const savedMessage = ref(false);
const byKey = (data, pattern) => Object.fromEntries(Object.entries(data || {}).filter(([key]) => pattern.test(key)));

const sectionPayload = (data) => {
    const { globals } = data;
    const advanced = globals.advanced;
    if (props.colorsPage) return { apply_palette: true, globals: { colors: globals.colors, appearance: globals.appearance } };
    const sections = {
        fonts: { fonts: globals.fonts, advanced: byKey(advanced, /^font-(sans|serif|mono)$/) },
        typography: { advanced: byKey(advanced, /^(text-|font-weight-|leading-|tracking-)/) },
        sizes: { layout: globals.layout, borderRadius: globals.borderRadius, advanced: byKey(advanced, /^spacing$/) },
        effects: { advanced: byKey(advanced, /^(shadow-|blur)/) },
        forms: { forms: globals.forms },
    };
    return props.section && sections[props.section]
        ? { section: props.section, globals: sections[props.section] }
        : data;
};

const saveConfig = () => {
    isSaving.value = true;
    form.transform(sectionPayload).post(route('admin.theme.store'), {
        preserveScroll: true,
        onSuccess: () => {
            isSaving.value = false;
            savedMessage.value = true;
            setTimeout(() => { savedMessage.value = false; }, 3000);
        },
        onError: () => {
            isSaving.value = false;
        }
    });
};

</script>

<template>
    <AdminLayout>
        <div class="space-y-6">
            <ModuleHeader card
                :title="title"
                :description="description"
                :icon="markRaw(PhPaintRoller)"
                :breadcrumbs="breadcrumbs">
                <template #actions>
                    <span v-if="savedMessage" class="text-success text-sm font-semibold flex items-center gap-1 mr-4">
                        <PhCheckCircle weight="regular" class="w-4 h-4" />
                        {{ t('admin.theme.saved', 'Saved') }}
                    </span>
                    <button @click="saveConfig" class="btn btn-primary shadow-lg shadow-primary/20" :disabled="isSaving">
                        <span v-if="isSaving" class="loading loading-spinner loading-xs"></span>
                        <PhFloppyDisk weight="regular" class="w-4 h-4" v-else />
                        {{ t('admin.theme.save_btn', 'Save') }}
                    </button>
                </template>
            </ModuleHeader>

            <div class="space-y-6 mt-6">
            <div v-if="form.hasErrors" role="alert" class="alert alert-error block">
                <p>{{ t({pl:'Nie zapisano motywu. Sprawdź zaznaczone pola, również w drugim wariancie.',en:'Theme not saved. Check the marked fields, including in the other variant.'}) }}</p>
                <ul class="mt-2 list-disc pl-5 text-sm">
                    <li v-for="(error, key) in form.errors" :key="key">{{ error }}</li>
                </ul>
            </div>
            <!-- Content Slot where specific forms will be injected -->
            <slot :form="form"></slot>
            </div>
        </div>
    </AdminLayout>
</template>
