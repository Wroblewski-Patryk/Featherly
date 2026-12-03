<script setup>
import { computed, provide, watch } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { PhArrowLeft, PhPaintRoller } from '@phosphor-icons/vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import BlockBuilder from '@/features/admin/block-builder/components/BlockBuilderMain.vue';
import SidebarPanelHeader from '@/features/admin/block-builder/components/Layout/SidebarPanelHeader.vue';
import StyleSettings from '@/features/admin/block-builder/components/Settings/StyleSettings.vue';
import { paletteLabel } from '@/features/admin/block-builder/config/paletteLabels';
import { useBlockBuilderStore } from '@/features/admin/block-builder/store/useBlockBuilderStore';
import { useTranslations } from '@/Composables/useTranslations';

const props = defineProps({ blockType: Object, styleDefaults: Object, baseStyles: Object, runtimeBaseStyles: Object });
const page = usePage();
const { t } = useTranslations();
const store = useBlockBuilderStore();
const form = useForm({ style: { ...props.styleDefaults } });
const type = computed(() => props.blockType.type);
const title = computed(() => paletteLabel('block', type.value, props.blockType.label, page.props.locale, t));

provide('appearancePreviewDefaults', { get [type.value]() { return props.runtimeBaseStyles || props.baseStyles; } });
const fixture = computed(() => {
    const block = store.createBlockObject(type.value);
    block.id = 'theme-preview';
    const localImage = '/img/featherly-sygnet.svg';
    for (const field of ['url', 'image', 'img1', 'img2']) {
        if (field === 'url' && type.value === 'image' || /^https?:/.test(block.content[field] ?? '')) {
            block.content[field] = type.value === 'mockup_browser' ? 'featherly.test' : localImage;
        }
    }
    if (type.value === 'carousel') block.content.images = [localImage];
    if (type.value === 'heading') block.content.text = { pl: 'Przykładowy nagłówek', en: 'Sample heading' };
    if (type.value === 'paragraph') block.content.text = { pl: 'Przykładowy akapit pokazuje wygląd tekstu na stronie.', en: 'This sample paragraph shows how text looks on the site.' };
    if (['container', 'form', 'collapse_section'].includes(type.value)) {
        const child = store.createBlockObject(type.value === 'form' ? 'text_input' : 'paragraph', block.id);
        child.id = 'theme-preview-sample';
        block.children = [child];
        if (type.value === 'collapse_section') block.content.expanded = true;
    }
    return block;
});
const preview = computed(() => ({ ...fixture.value, settings: { ...fixture.value.settings, style: form.style } }));
watch(() => props.styleDefaults, (style) => {
    form.defaults('style', { ...style });
    form.reset('style');
});

function save() {
    if (form.processing) return;
    form.patch(route('admin.theme.blocks.update', type.value), { preserveScroll: true });
}
</script>

<template>
    <AdminLayout :full-width="true">
        <BlockBuilder :title="title" :module-label="t({ pl: 'Motyw · Bloki', en: 'Theme · Blocks' })"
            :form-document="blockType.group === 'data_input'"
            :appearance-block="preview" :appearance-dirty="form.isDirty" :saving="form.processing" @save="save">
            <template #actions-pre>
                <Link :href="route('admin.theme.blocks')" class="btn btn-sm btn-ghost">
                    <PhArrowLeft class="size-4" />
                    {{ t({ pl: 'Lista bloków', en: 'Block list' }) }}
                </Link>
            </template>
            <template #appearance>
                <SidebarPanelHeader :icon="PhPaintRoller" :title="t({ pl: 'Wygląd bloku', en: 'Block appearance' })" />
                <div class="min-h-0 flex-1 overflow-y-auto p-5">
                    <p class="mb-4 text-xs opacity-75">
                        {{ t({ pl: 'Podgląd używa treści przykładowej. Zapisujesz tylko wygląd; struktura i treść bloku pozostają bez zmian.', en: 'The preview uses sample content. Only appearance is saved; the block structure and content stay unchanged.' }) }}
                    </p>
                    <p v-if="form.errors.style" role="alert" class="mb-3 text-sm text-error">{{ form.errors.style }}</p>
                    <StyleSettings v-model="form.style" :block-type="type" :inherited-style="baseStyles" theme-defaults-mode @reset="form.style = {}" />
                </div>
            </template>
        </BlockBuilder>
    </AdminLayout>
</template>
