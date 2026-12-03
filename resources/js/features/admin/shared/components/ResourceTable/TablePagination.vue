<script setup>
import { Link } from '@inertiajs/vue3';
import { PhCaretLeft, PhCaretRight } from '@phosphor-icons/vue';
import { useTranslations } from '@/Composables/useTranslations';
import { topbarFieldActionClass, topbarFieldClass } from '../topbarAppearance';

const { t } = useTranslations();

defineProps({
    resources: {
        type: Object,
        required: true
    }
});

const previousLabel = () => t({ pl: 'Poprzednia strona', en: 'Previous page' });
const nextLabel = () => t({ pl: 'Następna strona', en: 'Next page' });
const pageLabel = (page) => t({ pl: 'Strona :page', en: 'Page :page' }, { page });
</script>

<template>
    <div class="p-4 bg-base-200/30 border-t border-base-300 flex items-center justify-between gap-3 flex-wrap">
        <div class="text-xs font-medium text-base-content/65">
            {{ t('admin.common.showing', 'Showing') }} {{ resources.from || 0 }} {{ t('admin.common.to', 'to') }} {{ resources.to || 0 }} {{ t('admin.common.of', 'of') }} {{ resources.total }} {{ t('admin.common.entries', 'entries') }}
        </div>

        <div class="flex items-center gap-3 ml-auto flex-wrap">
            <slot name="controls"></slot>

            <nav class="flex flex-wrap items-center gap-1.5" v-if="resources.links?.length > 3"
                :aria-label="t({ pl: 'Strony tabeli', en: 'Table pages' })">
                <component
                    :is="link.url && !link.active ? Link : 'span'"
                    v-for="(link, k) in resources.links"
                    :key="k"
                    :href="link.url && !link.active ? link.url : undefined"
                    class="flex min-w-10 items-center justify-center tabular-nums"
                    :class="link.active
                        ? [topbarFieldClass, 'w-auto border-primary/60 bg-primary/10 px-2 font-semibold text-primary']
                        : link.url
                            ? [topbarFieldActionClass, 'px-2']
                            : k === 0 || k === resources.links.length - 1
                                ? [topbarFieldClass, 'w-auto cursor-default px-2 opacity-45']
                                : 'h-10 text-base-content/65'"
                    :aria-current="link.active ? 'page' : undefined"
                    :aria-disabled="!link.url && (k === 0 || k === resources.links.length - 1) ? 'true' : undefined"
                    :aria-label="k === 0 ? previousLabel() : k === resources.links.length - 1 ? nextLabel() : link.url ? pageLabel(link.label) : undefined"
                    :title="k === 0 ? previousLabel() : k === resources.links.length - 1 ? nextLabel() : undefined"
                    v-bind="link.url && !link.active ? { preserveState: true, preserveScroll: true } : {}"
                >
                    <PhCaretLeft v-if="k === 0" class="size-4" aria-hidden="true" />
                    <PhCaretRight v-else-if="k === resources.links.length - 1" class="size-4" aria-hidden="true" />
                    <template v-else>{{ link.url ? link.label : '…' }}</template>
                </component>
            </nav>
        </div>
    </div>
</template>
