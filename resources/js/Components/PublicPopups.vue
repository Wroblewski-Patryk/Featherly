<script setup>
import { onMounted, onUnmounted, shallowRef, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import DynamicBlock from '@/features/admin/block-builder/components/DynamicBlock.vue';
import PopupDialog from '@/Components/PopupDialog.vue';
import { popupIdFromHref, pageScrollPercent } from '@/Utils/popupRules';

const page = usePage();
const current = shallowRef(null);
const shownInMemory = new Set();
let shownOnPage = false;
let mounted = false;
let activeWasAutomatic = false;
let opener = null;
let epoch = 0;
const timers = new Set();
const ready = new Set();
const popups = () => Array.isArray(page.props.public_popups) ? page.props.public_popups : [];
const sessionKey = id => `featherly:popup:${id}`;
const shown = (popup) => {
    if (popup.frequency !== 'session') return false;
    if (shownInMemory.has(popup.id)) return true;
    try { return window.sessionStorage.getItem(sessionKey(popup.id)) === '1'; } catch { return false; }
};
const canOpen = () => !current.value && !document.querySelector('dialog[open]');

function open(popup, automatic = false, trigger = null) {
    if (!canOpen()) return false;
    activeWasAutomatic = automatic;
    opener = trigger;
    current.value = popup;
    return true;
}

function onOpened() {
    const popup = current.value;
    shownOnPage = true;
    if (!popup || !activeWasAutomatic) return;
    if (popup.frequency !== 'session') return;
    shownInMemory.add(popup.id);
    try { window.sessionStorage.setItem(sessionKey(popup.id), '1'); } catch { /* Storage may be disabled. */ }
}

function closeCurrent() {
    current.value = null;
    if (opener?.isConnected) opener.focus?.({ preventScroll: true });
    opener = null;
}

function evaluateAutomatic() {
    if (!mounted || shownOnPage || !canOpen() || document.querySelector('#consent-title')) return;
    const percent = pageScrollPercent(window.scrollY, document.documentElement.scrollHeight, window.innerHeight);
    const candidate = popups().find(popup => !shown(popup) && (
        (popup.trigger === 'delay' && ready.has(popup.id))
        || (popup.trigger === 'scroll' && percent >= popup.scroll)
    ));
    if (candidate) open(candidate, true);
}

function reset() {
    const version = ++epoch;
    for (const timer of timers) window.clearTimeout(timer);
    timers.clear();
    ready.clear();
    shownOnPage = false;
    current.value = null;
    opener = null;
    for (const popup of popups()) {
        if (popup.trigger !== 'delay' || shown(popup)) continue;
        const timer = window.setTimeout(() => {
            timers.delete(timer);
            if (version !== epoch) return;
            ready.add(popup.id);
            evaluateAutomatic();
        }, Math.max(1, Math.min(120, Number(popup.delay) || 5)) * 1000);
        timers.add(timer);
    }
    evaluateAutomatic();
}

function openFromLink(event) {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest?.('a[href]:not([download])');
    if (link?.target && link.target !== '_self') return;
    const id = popupIdFromHref(link?.getAttribute('href'));
    if (!id) return;
    // Reserved popup links never change the URL or scroll to a hidden ID.
    event.preventDefault();
    const popup = popups().find(candidate => candidate.id === id);
    if (popup) open(popup, false, link);
}

function onConsent() { requestAnimationFrame(evaluateAutomatic); }
function onDialogClose() { requestAnimationFrame(evaluateAutomatic); }
watch(() => [page.url, page.props.public_popups], () => { if (mounted) reset(); }, { flush: 'post' });
onMounted(() => {
    mounted = true;
    document.addEventListener('click', openFromLink, true);
    document.addEventListener('close', onDialogClose, true);
    window.addEventListener('scroll', evaluateAutomatic, { passive: true });
    window.addEventListener('resize', evaluateAutomatic);
    window.addEventListener('featherly-consent-changed', onConsent);
    reset();
});
onUnmounted(() => {
    mounted = false;
    for (const timer of timers) window.clearTimeout(timer);
    document.removeEventListener('click', openFromLink, true);
    document.removeEventListener('close', onDialogClose, true);
    window.removeEventListener('scroll', evaluateAutomatic);
    window.removeEventListener('resize', evaluateAutomatic);
    window.removeEventListener('featherly-consent-changed', onConsent);
});
</script>

<template>
    <Teleport to="body">
        <PopupDialog v-if="current" :key="current.id" :title="current.title" @opened="onOpened" @close="closeCurrent">
            <DynamicBlock v-for="block in current.content" :key="block.id" :block="block" />
        </PopupDialog>
    </Teleport>
</template>
