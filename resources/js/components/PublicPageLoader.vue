<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';

const isLoading = ref(false);
let removeStart: (() => void) | undefined;
let removeFinish: (() => void) | undefined;

onMounted(() => {
    removeStart = router.on('start', () => {
        isLoading.value = true;
    });

    removeFinish = router.on('finish', () => {
        isLoading.value = false;
    });
});

onUnmounted(() => {
    removeStart?.();
    removeFinish?.();
});
</script>

<template>
    <Transition
        enter-active-class="transition-opacity duration-150"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition-opacity duration-150"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
    >
        <div
            v-if="isLoading"
            class="fixed inset-0 z-[100] flex cursor-wait items-center justify-center bg-white/75 backdrop-blur-[2px]"
            role="status"
            aria-live="polite"
            aria-label="Memuat halaman"
        >
            <div class="flex flex-col items-center gap-3">
                <span class="size-10 animate-spin rounded-full border-[3px] border-slate-200 border-t-[#86b400]" />
            </div>
        </div>
    </Transition>
</template>
