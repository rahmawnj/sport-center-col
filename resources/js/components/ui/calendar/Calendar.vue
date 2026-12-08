<script setup lang="ts">
import {
    CalendarCell,
    CalendarCellTrigger,
    CalendarGrid,
    CalendarGridBody,
    CalendarGridHead,
    CalendarGridRow,
    CalendarHeadCell,
    CalendarHeader,
    CalendarHeading,
    CalendarNext,
    CalendarPrev,
    CalendarRoot,
} from 'reka-ui';
import type { DateValue } from '@internationalized/date';

defineProps<{
    modelValue: DateValue;
    minValue?: DateValue;
    locale?: string;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: DateValue];
}>();
</script>

<template>
    <CalendarRoot
        v-slot="{ grid, weekDays }"
        :model-value="modelValue"
        :min-value="minValue"
        :locale="locale ?? 'id-ID'"
        fixed-weeks
        prevent-deselect
        @update:model-value="(value) => value && emit('update:modelValue', value)"
    >
        <CalendarHeader class="flex items-center justify-between gap-2">
            <CalendarPrev class="inline-flex size-8 items-center justify-center rounded-md border transition-colors hover:bg-accent disabled:pointer-events-none disabled:opacity-40" >‹</CalendarPrev>
            <CalendarHeading class="text-sm font-semibold" />
            <CalendarNext class="inline-flex size-8 items-center justify-center rounded-md border transition-colors hover:bg-accent disabled:pointer-events-none disabled:opacity-40" >›</CalendarNext>
        </CalendarHeader>
        <div v-for="month in grid" :key="month.value.toString()" class="mt-3">
            <CalendarGrid class="w-full border-collapse select-none space-y-1">
                <CalendarGridHead>
                    <CalendarGridRow class="flex">
                        <CalendarHeadCell
                            v-for="day in weekDays"
                            :key="day"
                            class="w-9 rounded-md text-center text-[0.8rem] font-normal text-muted-foreground"
                        >
                            {{ day }}
                        </CalendarHeadCell>
                    </CalendarGridRow>
                </CalendarGridHead>
                <CalendarGridBody>
                    <CalendarGridRow
                        v-for="(week, index) in month.rows"
                        :key="index"
                        class="mt-1 flex w-full"
                    >
                        <CalendarCell
                            v-for="day in week"
                            :key="day.toString()"
                            :date="day"
                            class="relative p-0 text-center text-sm focus-within:relative focus-within:z-20"
                        >
                            <CalendarCellTrigger
                                :day="day"
                                :month="month.value"
                                class="inline-flex size-9 items-center justify-center rounded-md font-normal transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-30 aria-selected:bg-primary aria-selected:text-primary-foreground"
                            />
                        </CalendarCell>
                    </CalendarGridRow>
                </CalendarGridBody>
            </CalendarGrid>
        </div>
    </CalendarRoot>
</template>
