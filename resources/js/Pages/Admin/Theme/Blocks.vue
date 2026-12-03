<script setup>
import { computed, markRaw } from 'vue';
import { Link } from '@inertiajs/vue3';
import { PhBracketsCurly, PhCube, PhHouse, PhPencilSimple } from '@phosphor-icons/vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ResourceTable from '@/features/admin/shared/components/ResourceTable.vue';
import { useTranslations } from '@/Composables/useTranslations';
import { paletteIcons } from '@/features/admin/block-builder/config/paletteIcons';

defineProps({ blocks: Object });
const { t } = useTranslations();
const title = computed(() => t('admin.blocks.title', 'Blocks'));
const breadcrumbs = computed(() => [
    { label: t('admin.dashboard.title', 'Dashboard'), url: route('admin.dashboard.index'), icon: markRaw(PhHouse) },
    { label: t('admin.menu.theme', 'Theme'), url: route('admin.theme.colors') },
    { label: title.value },
]);
const columns = computed(() => [
    { key: 'label', label: t('admin.common.name', 'Name') },
    { key: 'group', label: t({ pl: 'Kategoria', en: 'Category' }) },
    { key: 'customized', label: t({ pl: 'Źródło stylu', en: 'Style source' }), sortable: false },
    { key: 'actions', label: t('admin.common.actions', 'Actions'), sortable: false, align: 'right' },
]);
const icon = (name) => paletteIcons[name] || PhCube;
</script>

<template>
    <AdminLayout>
        <ResourceTable :title="title" :breadcrumbs="breadcrumbs" :icon="markRaw(PhBracketsCurly)"
            :description="t({ pl: 'Ustaw wygląd typów bloków. Zapisany styl jest używany ponownie w edytorach, a ustawienia pojedynczego bloku go nadpisują.', en: 'Set the reusable appearance of block types. Individual instances can override it.' })"
            show-search :search-placeholder="t({ pl: 'Szukaj bloków…', en: 'Search blocks…' })"
            :resources="blocks" :columns="columns" persistence-key="theme-blocks">
            <template #cell-label="{ item }">
                <Link :href="route('admin.theme.blocks.edit', item.type)" class="inline-flex items-center gap-2.5 font-semibold hover:underline">
                    <component :is="icon(item.icon)" weight="duotone" class="size-4 shrink-0 text-primary" aria-hidden="true" />
                    {{ item.name }}
                </Link>
            </template>
            <template #cell-group="{ item }">
                <span class="inline-flex items-center gap-2">
                    <component :is="icon(item.groupIcon)" weight="duotone" class="size-4 shrink-0 text-base-content/60" aria-hidden="true" />
                    {{ item.category }}
                </span>
            </template>
            <template #cell-customized="{ item }">
                <span class="badge badge-sm" :class="item.customized ? 'badge-primary badge-soft' : 'badge-ghost'">
                    {{ item.customized ? t({ pl: 'Styl własny', en: 'Customized' }) : t({ pl: 'Dziedziczony', en: 'Inherited' }) }}
                </span>
            </template>
            <template #cell-actions="{ item }">
                <Link :href="route('admin.theme.blocks.edit', item.type)" class="btn btn-sm btn-ghost btn-square hover:bg-primary/10 hover:text-primary transition-all"
                    :title="t({ pl: 'Edytuj', en: 'Edit' })"
                    :aria-label="`${t('admin.common.edit', 'Edit')}: ${item.name}`">
                    <PhPencilSimple class="size-4" aria-hidden="true" />
                </Link>
            </template>
        </ResourceTable>
    </AdminLayout>
</template>
