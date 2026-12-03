<script setup>
import { ref, markRaw, computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { PhPencilSimple, PhTrash, PhHouse, PhLayout } from '@phosphor-icons/vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ResourceTable from '@/features/admin/shared/components/ResourceTable.vue';
import { useTranslations } from '@/Composables/useTranslations';

const { t } = useTranslations();

const props = defineProps({ templates: Object, popupsOnly: Boolean });
const popupTitle = () => t({ pl: 'Popupy', en: 'Popups' });
const pageProps = usePage().props;
const fallbackLocale = computed(() => {
    return pageProps.default_locale
        || pageProps.locale
        || pageProps.languages?.find?.(lang => lang?.is_default)?.code
        || pageProps.languages?.[0]?.code
        || 'en';
});
const activeLocale = computed(() => pageProps.locale || fallbackLocale.value);
const tableRef = ref(null);
const deleteForm = useForm({});

const breadcrumbs = [
    { label: t('admin.dashboard.title', 'Dashboard'), url: route('admin.dashboard.index'), icon: markRaw(PhHouse) },
    { label: t('admin.menu.templates', 'Templates'), url: props.popupsOnly ? route('admin.templates.index') : undefined },
    ...(props.popupsOnly ? [{ label: popupTitle() }] : []),
];

const columns = [
    { key: 'id', label: 'ID', sortable: true },
    { key: 'title', label: t('admin.templates.title_field', 'Title'), sortable: true },
    { key: 'type', label: t('admin.templates.type_field', 'Type'), sortable: true, optional: true },
    { key: 'is_active', label: t('admin.templates.status_field', 'Status'), sortable: true, optional: true },
    { key: 'actions', label: t('admin.common.actions', 'Actions'), sortable: false, align: 'right' }
];

function deleteTemplate(item) {
    deleteForm.delete(route('admin.templates.destroy', item.id));
}
</script>

<template>
    <Head :title="popupsOnly ? popupTitle() : t('admin.templates.management_title', 'Manage Templates')" />
    <AdminLayout>
        <ResourceTable
            :title="popupsOnly ? popupTitle() : t('admin.menu.templates', 'Templates')"
            :description="popupsOnly ? t({ pl: 'Twórz okna i ustawiaj reguły ich wyświetlania.', en: 'Build popups and configure their display rules.' }) : t('admin.templates.description', 'Reusable layouts for headers, footers, and global sections.')"
            :icon="markRaw(PhLayout)"
            :breadcrumbs="breadcrumbs"
            :resources="templates"
            :columns="columns"
            :create-route="route('admin.templates.create', popupsOnly ? { type: 'popup' } : {})"
            :create-label="popupsOnly ? t({ pl: 'Utwórz popup', en: 'Create popup' }) : t('admin.templates.create_btn', 'Create Template')"
            :persistence-key="popupsOnly ? 'popups' : 'templates'"
            ref="tableRef"
            @delete-confirmed="deleteTemplate"
        >
            <template #cell-title="{ item }">
                <div class="flex items-center gap-2">
                    <Link :href="route('admin.templates.edit', item.id)" class="font-medium hover:text-primary transition-colors">
                        {{ typeof item.title === 'object' ? (item.title[activeLocale] || item.title[fallbackLocale] || Object.values(item.title)[0]) : item.title }}
                    </Link>
                    <div v-if="item.is_system" class="badge badge-primary badge-xs py-2 px-2 gap-1 text-[10px] font-bold uppercase tracking-wider">
                        SYSTEM
                    </div>
                    <div v-if="item.is_default" class="badge badge-secondary badge-xs py-2 px-2 gap-1 text-[10px] font-bold uppercase tracking-wider">
                        DEFAULT
                    </div>
                </div>
            </template>
            <template #cell-type="{ item }">
                <div class="badge badge-neutral capitalize font-bold bg-base-300 border-none px-3">
                    {{ item.type }}
                </div>
            </template>

            <template #cell-actions="{ item }">
                <div class="flex justify-end gap-2">
                    <Link :href="route('admin.templates.edit', item.id)" class="btn btn-sm btn-ghost btn-square hover:bg-primary/10 hover:text-primary transition-all" :title="t('admin.common.edit', 'Edit')">
                        <PhPencilSimple weight="regular" class="w-4 h-4" />
                    </Link>
                    <button 
                        v-if="!item.is_system"
                        @click="tableRef?.openDeleteModal(item)" 
                        class="btn btn-sm btn-ghost btn-square hover:bg-error/10 hover:text-error transition-all" 
                        :title="t('admin.common.delete', 'Delete')"
                    >
                        <PhTrash weight="regular" class="w-4 h-4" />
                    </button>
                    <div v-else class="w-8 h-8 flex items-center justify-center opacity-20" :title="t('admin.templates.cannot_delete_system', 'Cannot delete system template')">
                        <PhTrash weight="regular" class="w-4 h-4" />
                    </div>
                </div>
            </template>
        </ResourceTable>
    </AdminLayout>
</template>
