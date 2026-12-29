<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const page = usePage() as any;
const visible = ref(true);

const success = computed<string | null>(() => page.props.flash?.success ?? null);
const error = computed<string | null>(() => page.props.flash?.error ?? null);
const current = computed(() => error.value || success.value);
const isError = computed(() => Boolean(error.value));

watch(current, () => {
    visible.value = true;
    if (current.value) {
        setTimeout(() => (visible.value = false), 6000);
    }
});
</script>

<template>
    <div v-if="current && visible" class="mx-4 mt-4">
        <div
            class="flex items-start gap-2 rounded-lg border px-4 py-2.5 text-sm"
            :class="
                isError
                    ? 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200'
                    : 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200'
            "
        >
            <span class="mt-0.5">{{ isError ? '✕' : '✓' }}</span>
            <span class="flex-1 break-all">{{ current }}</span>
            <button class="opacity-50 hover:opacity-100" @click="visible = false">✕</button>
        </div>
    </div>
</template>