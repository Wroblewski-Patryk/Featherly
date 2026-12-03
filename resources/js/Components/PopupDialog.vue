<script setup>
import { onBeforeUnmount, onMounted, provide, ref, useId } from 'vue';
import { PhX } from '@phosphor-icons/vue';
import { useTranslations } from '@/Composables/useTranslations';
import '@/../css/public-popups.css';

const props = defineProps({ title: String, preview: Boolean });
const emit = defineEmits(['close', 'opened']);
const { t } = useTranslations();
const dialog = ref(null);
const closeButton = ref(null);
const titleId = useId();
let previousFocus;
let disposed = false;
let didOpen = false;
provide('popupPreview', props.preview);

const restoreFocus = () => {
    if (didOpen && previousFocus?.isConnected) previousFocus.focus?.({ preventScroll: true });
    didOpen = false;
};
const close = () => dialog.value?.close();
const onClose = () => {
    restoreFocus();
    if (!disposed) emit('close');
};
const handleCloseLink = (event) => {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (!event.target.closest?.('a[href="#popup-close"]')) return;
    event.preventDefault();
    close();
};
onMounted(() => {
    previousFocus = document.activeElement;
    if (typeof dialog.value?.showModal !== 'function') {
        emit('close');
        return;
    }
    dialog.value.showModal();
    didOpen = true;
    closeButton.value?.focus({ preventScroll: true });
    emit('opened');
});
onBeforeUnmount(() => {
    disposed = true;
    if (dialog.value?.open) close();
    restoreFocus();
});
</script>

<template>
    <dialog ref="dialog" class="modal featherly-popup"
        :aria-labelledby="titleId" @close="onClose" @click.self="close" @click.capture="handleCloseLink">
        <section class="modal-box max-h-[85dvh] w-[min(92vw,40rem)] max-w-none bg-base-100 text-base-content p-0" data-motion-scope>
            <header class="sticky top-0 z-20 flex items-center justify-between gap-3 border-b border-base-content/10 bg-base-100 px-4 py-3 sm:px-6">
                <h2 :id="titleId" class="min-w-0 break-words text-lg font-semibold">{{ props.title || t({pl:'Powiadomienie',en:'Notice'}) }}</h2>
                <button ref="closeButton" type="button" class="btn btn-sm btn-square btn-ghost shrink-0" autofocus
                    :aria-label="t({pl:'Zamknij popup',en:'Close popup'})" @click="close">
                    <PhX aria-hidden="true" class="h-5 w-5" />
                </button>
            </header>
            <div class="p-4 sm:p-6">
                <slot />
            </div>
        </section>
    </dialog>
</template>
