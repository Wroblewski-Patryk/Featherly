<template>
    <div
        ref="rootRef"
        class="dropdown dropdown-end"
        :class="{ 'dropdown-open': isOpen }"
        @keydown.esc="handleEscape"
        @focusout="handleFocusOut"
    >
        <button
            ref="triggerRef"
            type="button"
            :class="triggerClasses"
            :aria-label="label"
            :title="label"
            :aria-expanded="isOpen"
            :aria-controls="isOpen ? instanceId : undefined"
            @click.stop="toggleOpen"
        >
            <slot name="trigger" />
        </button>
        <ul v-if="isOpen" :id="instanceId" :class="menuClasses" @click="handleMenuClick">
            <slot />
        </ul>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import { topbarFieldActionClass } from './topbarAppearance';

const props = defineProps({
    label: String,
    field: Boolean,
    triggerClass: {
        type: String,
        default: ''
    },
    menuClass: {
        type: String,
        default: ''
    },
});

const rootRef = ref(null);
const triggerRef = ref(null);
const isOpen = ref(false);
const instanceId = `topbar-dropdown-${useId()}`;

const triggerClasses = computed(() => [
    props.field
        ? topbarFieldActionClass
        : 'btn btn-ghost border border-base-200 bg-base-100/70 shadow-sm transition-all hover:border-base-300 hover:bg-base-200/60 cursor-pointer',
    props.triggerClass
]);

const menuClasses = computed(() => [
    'mt-3 z-[60] p-2 shadow-xl menu menu-sm dropdown-content bg-base-100 rounded-box border border-base-200',
    props.menuClass
]);

function closeDropdown() {
    if (isOpen.value) {
        isOpen.value = false;
    }
}

function toggleOpen() {
    const shouldOpen = !isOpen.value;
    isOpen.value = shouldOpen;

    if (shouldOpen) {
        window.dispatchEvent(new CustomEvent('topbar-dropdown-open', {
            detail: { id: instanceId }
        }));
    }
}

function handleDocumentPointerDown(event) {
    if (!isOpen.value || !rootRef.value) return;
    if (!rootRef.value.contains(event.target)) {
        closeDropdown();
    }
}

function handleEscape(event) {
    if (!isOpen.value) return;
    event.preventDefault();
    closeDropdown();
    triggerRef.value?.focus();
}

function handleFocusOut(event) {
    if (!rootRef.value?.contains(event.relatedTarget)) closeDropdown();
}

function handleMenuClick(event) {
    const target = event?.target;
    if (target?.closest('a,button')) {
        if (rootRef.value?.contains(document.activeElement)) triggerRef.value?.focus();
        closeDropdown();
    }
}

function handleOtherDropdownOpened(event) {
    if (event?.detail?.id !== instanceId) {
        closeDropdown();
    }
}

onMounted(() => {
    document.addEventListener('pointerdown', handleDocumentPointerDown);
    window.addEventListener('topbar-dropdown-open', handleOtherDropdownOpened);
});

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', handleDocumentPointerDown);
    window.removeEventListener('topbar-dropdown-open', handleOtherDropdownOpened);
});
</script>
