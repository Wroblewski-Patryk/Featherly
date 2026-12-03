<script setup>
import { Link } from '@inertiajs/vue3';
import { PhMagnifyingGlass, PhSlidersHorizontal, PhPlus } from '@phosphor-icons/vue';
import { useTranslations } from '@/Composables/useTranslations';
import TopbarDropdown from '../TopbarDropdown.vue';
import { topbarFieldClass } from '../topbarAppearance';

const { t } = useTranslations();

const props = defineProps({
    search: String,
    searchPlaceholder: String,
    showSearch: Boolean,
    pageSize: Number,
    toggleableColumns: {
        type: Array,
        default: () => []
    },
    visibleColumns: {
        type: Array,
        default: () => []
    },
    createRoute: String,
    createLabel: String,
    persistenceKey: String
});

const emit = defineEmits(['update:search', 'update:visibleColumns', 'update:pageSize']);
const searchLabel = () => props.searchPlaceholder || t({ pl: 'Szukaj w tabeli…', en: 'Search table…' });
const optionsLabel = () => t({ pl: 'Opcje tabeli', en: 'Table options' });

function toggleColumn(key) {
    let newVisible = [...props.visibleColumns];
    if (newVisible.includes(key)) {
        newVisible = newVisible.filter(k => k !== key);
    } else {
        newVisible.push(key);
    }

    emit('update:visibleColumns', newVisible);

    if (props.persistenceKey) {
        localStorage.setItem(`resource-table-columns-${props.persistenceKey}`, JSON.stringify(newVisible));
    }
}
</script>

<template>
    <div class="flex items-center gap-3 w-full md:w-auto mt-4 md:mt-0 justify-end flex-wrap">
        <label v-if="showSearch" :class="[topbarFieldClass, 'w-full sm:w-52']">
            <PhMagnifyingGlass class="size-4 text-base-content/65" aria-hidden="true" />
            <input type="search" class="min-w-0 grow" :value="search" :placeholder="searchLabel()" :aria-label="searchLabel()"
                @input="emit('update:search', $event.target.value)" />
        </label>
        <!-- Column Toggle -->
        <TopbarDropdown v-if="toggleableColumns.length > 0 || pageSize != null"
            field :label="optionsLabel()" trigger-class="min-w-10 px-0 text-base-content/75" menu-class="w-56">
            <template #trigger>
                <PhSlidersHorizontal class="size-4" aria-hidden="true" />
            </template>
            <li v-if="pageSize != null">
                <label class="flex flex-col items-stretch gap-1.5 px-2 pb-3 pt-1">
                    <span class="text-xs uppercase tracking-wider font-bold opacity-60">{{ t({ pl: 'Wiersze na stronę', en: 'Rows per page' }) }}</span>
                    <select class="select select-bordered select-sm w-full" :value="pageSize" @change="emit('update:pageSize', Number($event.target.value))">
                        <option v-for="size in [10, 25, 50, 100]" :key="size" :value="size">{{ size }}</option>
                    </select>
                </label>
            </li>
            <li v-if="toggleableColumns.length" class="menu-title px-2 pt-1 pb-2 text-xs">
                {{ t({ pl: 'Pokaż/ukryj kolumny', en: 'Show/hide columns' }) }}
            </li>
            <li v-for="col in toggleableColumns" :key="col.key">
                    <label
                        class="w-full flex items-center justify-between gap-2 cursor-pointer hover:bg-base-200 px-2 py-2 rounded-box transition-colors group/item"
                    >
                        <span class="label-text font-semibold group-hover/item:text-primary transition-colors text-left">{{ col.label }}</span>
                        <input
                            type="checkbox"
                            :checked="visibleColumns.includes(col.key)"
                            @change="toggleColumn(col.key)"
                            class="toggle toggle-primary toggle-sm"
                        />
                    </label>
            </li>
        </TopbarDropdown>

        <slot name="actions"></slot>

        <Link v-if="createRoute" :href="createRoute" class="btn btn-primary shadow-lg shadow-primary/20 hover:shadow-xl hover:-translate-y-0.5 transition-all">
            <PhPlus weight="bold" class="mr-1" /> {{ createLabel || t('admin.common.create', 'Create') }}
        </Link>
    </div>
</template>
