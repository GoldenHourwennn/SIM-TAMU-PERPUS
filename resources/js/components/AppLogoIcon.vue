<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <img
        src="/images/logo-perpusda.png"
        alt="Logo Perpusda Subang"
        :class="['shrink-0 object-contain', className]"
        v-bind="$attrs"
    />
</template>
