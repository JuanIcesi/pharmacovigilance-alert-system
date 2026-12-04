<script setup lang="ts">
import { ref } from 'vue';
import type { OrderSearchFilters } from '../../types/order';

defineProps<{
    loading: boolean;
}>();

const emit = defineEmits<{
    (event: 'search', filters: OrderSearchFilters): void;
    (event: 'reset'): void;
}>();

const lot = ref('');
const startDate = ref('');
const endDate = ref('');
const perPage = ref(10);
const errorMessage = ref('');

function handleSearch(): void {
    errorMessage.value = '';

    if (!lot.value.trim()) {
        errorMessage.value = 'The lot number is required.';
        return;
    }

    if (
        (startDate.value && !endDate.value) ||
        (!startDate.value && endDate.value)
    ) {
        errorMessage.value =
            'Please provide both start and end dates.';
        return;
    }

    if (
        startDate.value &&
        endDate.value &&
        startDate.value > endDate.value
    ) {
        errorMessage.value =
            'The end date must be on or after the start date.';
        return;
    }

    emit('search', {
        lot: lot.value.trim(),
        start_date: startDate.value || undefined,
        end_date: endDate.value || undefined,
        page: 1,
        per_page: perPage.value,
    });
}

function handleReset(): void {
    lot.value = '';
    startDate.value = '';
    endDate.value = '';
    perPage.value = 10;
    errorMessage.value = '';

    emit('reset');
}
</script>

<template>
    <section
        class="rounded-xl border border-slate-200
        bg-white p-6 shadow-sm"
    >
        <div class="mb-6">
            <h2 class="text-lg font-semibold text-slate-900">
                Search criteria
            </h2>

            <p class="mt-1 text-sm text-slate-500">
                Enter a medication lot number and an optional date range.
            </p>
        </div>

        <form @submit.prevent="handleSearch">
            <fieldset
                :disabled="loading"
                class="space-y-5 disabled:opacity-70"
            >
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <div>
                        <label
                            for="lot"
                            class="mb-2 block text-sm
                            font-medium text-slate-700"
                        >
                            Lot number *
                        </label>

                        <input
                            id="lot"
                            v-model="lot"
                            type="text"
                            placeholder="e.g. 951357"
                            maxlength="50"
                            required
                            class="w-full rounded-lg border
                            border-slate-300 px-4 py-3
                            text-sm outline-none
                            focus:border-blue-600
                            focus:ring-2 focus:ring-blue-100"
                        />
                    </div>

                    <div>
                        <label
                            for="start-date"
                            class="mb-2 block text-sm
                            font-medium text-slate-700"
                        >
                            Start date
                        </label>

                        <input
                            id="start-date"
                            v-model="startDate"
                            type="date"
                            class="w-full rounded-lg border
                            border-slate-300 px-4 py-3
                            text-sm outline-none
                            focus:border-blue-600
                            focus:ring-2 focus:ring-blue-100"
                        />
                    </div>

                    <div>
                        <label
                            for="end-date"
                            class="mb-2 block text-sm
                            font-medium text-slate-700"
                        >
                            End date
                        </label>

                        <input
                            id="end-date"
                            v-model="endDate"
                            type="date"
                            class="w-full rounded-lg border
                            border-slate-300 px-4 py-3
                            text-sm outline-none
                            focus:border-blue-600
                            focus:ring-2 focus:ring-blue-100"
                        />
                    </div>

                    <div>
                        <label
                            for="per-page"
                            class="mb-2 block text-sm
                            font-medium text-slate-700"
                        >
                            Results per page
                        </label>

                        <select
                            id="per-page"
                            v-model.number="perPage"
                            class="w-full rounded-lg border
                            border-slate-300 bg-white
                            px-4 py-3 text-sm outline-none
                            focus:border-blue-600
                            focus:ring-2 focus:ring-blue-100"
                        >
                            <option :value="5">5</option>
                            <option :value="10">10</option>
                            <option :value="25">25</option>
                            <option :value="50">50</option>
                        </select>
                    </div>
                </div>

                <p class="text-xs text-slate-500">
                    Leave dates empty to search the last 30 days.
                </p>

                <div
                    v-if="errorMessage"
                    role="alert"
                    class="rounded-lg border border-red-200
                    bg-red-50 p-3 text-sm text-red-700"
                >
                    {{ errorMessage }}
                </div>

                <div class="flex flex-wrap justify-end gap-3">
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300
                        px-5 py-2.5 text-sm font-medium
                        text-slate-700 hover:bg-slate-50"
                        @click="handleReset"
                    >
                        Reset
                    </button>

                    <button
                        type="submit"
                        class="rounded-lg bg-[#16324F]
                        px-5 py-2.5 text-sm font-semibold
                        text-white hover:bg-[#244B70]
                        disabled:cursor-not-allowed"
                    >
                        {{ loading ? 'Searching...' : 'Search Orders' }}
                    </button>
                </div>
            </fieldset>
        </form>
    </section>
</template>