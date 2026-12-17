<script setup lang="ts">
import { Download, Search } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type SelectOption = {
    value: string;
    label: string;
};

withDefaults(defineProps<{
    searchPlaceholder?: string;
    statusOptions?: SelectOption[];
    exportUrl?: string;
    exportLabel?: string;
    showSearch?: boolean;
    showExport?: boolean;
}>(), {
    searchPlaceholder: 'Cari...',
    statusOptions: () => [],
    exportLabel: 'Export Excel',
    showSearch: true,
    showExport: true,
});

const search = defineModel<string>('search', { default: '' });
const status = defineModel<string>('status', { default: 'all' });

const emit = defineEmits<{
    filter: [];
    reset: [];
}>();
</script>

<template>
    <div class="rounded-2xl border bg-card p-4 shadow-sm">
        <div class="space-y-3">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
                <div v-if="showSearch" class="relative flex-1">
                    <Search class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        v-model="search"
                        class="max-w-sm pl-9"
                        :placeholder="searchPlaceholder"
                        @keyup.enter="emit('filter')"
                    />
                </div>

                <slot name="filters" />

                <Select v-if="statusOptions.length" v-model="status">
                    <SelectTrigger class="w-full lg:w-48">
                        <SelectValue placeholder="Pilih status" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="option in statusOptions"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t pt-3">
                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        v-if="showExport && exportUrl"
                        variant="secondary"
                        as-child
                    >
                        <a :href="exportUrl">
                            <Download class="mr-2 size-4" />
                            {{ exportLabel }}
                        </a>
                    </Button>
                    <slot name="actions-left" />
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2">
                    <slot name="actions" />
                    <Button variant="ghost" @click="emit('reset')">
                        Reset
                    </Button>
                    <Button variant="secondary" @click="emit('filter')">
                        Filter
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
