<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const name = usePage().props.name || 'Perpusda Subang';
</script>

<template>
    <div
        class="flex aspect-square size-9 items-center justify-center rounded-xl bg-white/10 p-1 shadow-sm ring-1 ring-black/5 dark:ring-white/10"
    >
        <AppLogoIcon class="size-7" />
    </div>
    <div class="ml-1.5 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate leading-tight font-bold">{{ name }}</span>
    </div>
</template>
