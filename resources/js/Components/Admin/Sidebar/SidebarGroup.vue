<script setup>
defineProps({
    title: String,
    collapsed: Boolean,
});
</script>

<template>
    <li class="mt-4 mb-1 pointer-events-none" style="padding-left: 20px; padding-right: 20px;">
        <div v-show="!collapsed" class="flex items-center gap-2 text-base-content/75">
            <div class="h-px w-4 bg-base-content/35" aria-hidden="true"></div>
            <span class="text-[10px] uppercase font-bold tracking-widest whitespace-nowrap overflow-hidden">
                {{ title }}
            </span>
        </div>
        <div v-show="collapsed" class="h-px w-full bg-base-content/25 mx-auto my-2" aria-hidden="true"></div>
    </li>
</template>
