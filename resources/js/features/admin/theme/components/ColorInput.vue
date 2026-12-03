<template>
    <div class="flex items-center gap-2 w-full">
        <div ref="pickerTrigger" class="color-trigger-wrap h-8 w-8 shrink-0 overflow-hidden rounded-field border border-base-content/20"
            :role="pickerLabel && !disabled ? 'button' : undefined" :tabindex="pickerLabel && !disabled ? 0 : undefined"
            :aria-label="pickerLabel && !disabled ? pickerLabel : undefined"
            @keydown.enter.prevent="openPicker" @keydown.space.prevent="openPicker">
            <ColorPicker v-if="!disabled" :pure-color="pickerValue" :format="opaque ? 'hex6' : (format === 'hex' ? 'hex8' : 'rgb')"
                :disable-alpha="opaque" shape="square" useType="pure" :isWidget="false" @update:pureColor="handlePickerChange" />
            <span v-else class="block h-full w-full" :style="{backgroundColor: pickerValue}" aria-hidden="true"></span>
        </div>
        <input :id="inputId" type="text" v-model="internalValue" :disabled="disabled" :placeholder="placeholder"
            :maxlength="opaque ? 7 : undefined" :aria-invalid="invalid || undefined"
            @input="opaque && handleInputChange()" @change="!opaque && handleInputChange()"
            class="input input-sm input-bordered min-w-0 flex-1 px-2 font-mono" />
        <button v-if="!opaque" type="button" @click="toggleFormat" class="btn btn-sm btn-outline border-white/10 w-12 text-[9px] font-bold" title="Toggle Format">
            {{ format.toUpperCase() }}
        </button>
    </div>
</template>

<script setup>
import { computed, ref, watch, onMounted } from 'vue';
import { ColorPicker } from 'vue3-colorpicker';
import 'vue3-colorpicker/style.css';

const props = defineProps({
    modelValue: { type: String, default: '#000000' },
    opaque: Boolean,
    disabled: Boolean,
    invalid: Boolean,
    inputId: String,
    placeholder: String,
    pickerLabel: String,
    fallback: { type: String, default: '#808080' },
});

const emit = defineEmits(['update:modelValue']);

// Always default to HEX as requested by user
const isRgba = (str) => String(str).toLowerCase().startsWith('rgb');
const format = ref('hex');
const internalValue = ref(props.modelValue ?? '');
const pickerTrigger = ref(null);
const openPicker = () => { if (!props.disabled) pickerTrigger.value?.querySelector('.current-color')?.click(); };
const pickerValue = computed(() => props.opaque && !/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/i.test(internalValue.value)
    ? props.fallback : internalValue.value);

onMounted(() => {
    if (format.value === 'hex' && isRgba(internalValue.value)) {
        internalValue.value = rgbToHex(internalValue.value);
        handleInputChange();
    }
});

watch(() => props.modelValue, (newVal) => {
    if ((newVal ?? '') !== internalValue.value) {
        internalValue.value = newVal ?? '';
    }
});

const handlePickerChange = (value) => {
    internalValue.value = value;
    emit('update:modelValue', internalValue.value);
};

const handleInputChange = () => {
    emit('update:modelValue', internalValue.value);
};

const hexToRgb = (h) => {
    let r = 0, g = 0, b = 0, a = 1;
    let hex = h.replace('#', '');
    if (hex.length === 3) {
        r = parseInt(hex[0]+hex[0], 16);
        g = parseInt(hex[1]+hex[1], 16);
        b = parseInt(hex[2]+hex[2], 16);
    } else if (hex.length === 4) {
        r = parseInt(hex[0]+hex[0], 16);
        g = parseInt(hex[1]+hex[1], 16);
        b = parseInt(hex[2]+hex[2], 16);
        a = parseInt(hex[3]+hex[3], 16) / 255;
    } else if (hex.length === 6) {
        r = parseInt(hex.substring(0,2), 16);
        g = parseInt(hex.substring(2,4), 16);
        b = parseInt(hex.substring(4,6), 16);
    } else if (hex.length === 8) {
        r = parseInt(hex.substring(0,2), 16);
        g = parseInt(hex.substring(2,4), 16);
        b = parseInt(hex.substring(4,6), 16);
        a = parseInt(hex.substring(6,8), 16) / 255;
    }
    return a === 1 ? `rgb(${r}, ${g}, ${b})` : `rgba(${r}, ${g}, ${b}, ${a.toFixed(2)})`;
};

const rgbToHex = (rgba) => {
    const match = rgba.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/);
    if (match) {
        const r = parseInt(match[1]).toString(16).padStart(2, '0');
        const g = parseInt(match[2]).toString(16).padStart(2, '0');
        const b = parseInt(match[3]).toString(16).padStart(2, '0');
        let a = '';
        if (match[4] !== undefined) {
            a = Math.round(parseFloat(match[4]) * 255).toString(16).padStart(2, '0');
        }
        return `#${r}${g}${b}${a}`.toLowerCase();
    }
    return rgba;
};

const toggleFormat = () => {
    if (format.value === 'hex') {
        format.value = 'rgb';
        if (internalValue.value.startsWith('#')) {
            internalValue.value = hexToRgb(internalValue.value);
            handleInputChange();
        }
    } else {
        format.value = 'hex';
        if (isRgba(internalValue.value)) {
            internalValue.value = rgbToHex(internalValue.value);
            handleInputChange();
        }
    }
};
</script>

<style>
/* The picker is teleported to body, outside the field that opened it. */
html[data-theme] body .vc-colorpicker.white {
    background: var(--color-base-100);
    color: var(--color-base-content);
    border: 1px solid var(--color-base-300);
    border-radius: var(--radius-box);
    box-shadow: 0 12px 28px rgb(0 0 0 / .24);
}
html[data-theme] .vc-colorpicker input {
    background: var(--color-base-200);
    color: var(--color-base-content);
}
.color-trigger-wrap:focus-visible {
    outline: 2px solid var(--color-primary);
    outline-offset: 2px;
}
/* Override default vue3-colorpicker margins that break the 24x24 container */
.color-trigger-wrap .vc-color-wrap {
    margin: 0 !important;
    width: 100% !important;
    height: 100% !important;
    border-radius: 0 !important;
    display: block !important;
}
.color-trigger-wrap .current-color {
    width: 100% !important;
    height: 100% !important;
    border-radius: 0 !important;
    display: block !important;
}
</style>

