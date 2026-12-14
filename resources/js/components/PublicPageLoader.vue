<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { LoaderCircle } from '@lucide/vue';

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
        enter-active-class="transition-opacity duration-150 ease-out"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition-opacity duration-200 ease-in"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
    >
        <div
            v-if="isLoading"
            class="fixed inset-0 z-[100] grid place-items-center bg-[#001428]/35 px-4 backdrop-blur-[3px]"
            role="status"
            aria-live="polite"
            aria-label="Memuat halaman"
        >
            <div class="flex min-w-36 flex-col items-center gap-3 rounded-2xl border border-white/70 bg-white px-7 py-6 shadow-2xl shadow-[#001428]/15">
                <div class="grid size-12 place-items-center rounded-full bg-[#eff7df] text-[#587600]">
                    <LoaderCircle class="size-7 animate-spin" />
                </div>
                <span class="text-sm font-bold text-[#001428]">Memuat halaman...</span>
            </div>
        </div>
    </Transition>
</template>
