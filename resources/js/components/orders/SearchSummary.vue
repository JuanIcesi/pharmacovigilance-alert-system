<script setup lang="ts">
import type {
    AppliedFilters,
    PaginationMeta,
} from '../../types/order';

defineProps<{
    filters: AppliedFilters;
    pagination: PaginationMeta;
}>();
</script>

<template>
    <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <article
            class="rounded-xl border border-slate-200
            bg-white p-5 shadow-sm"
        >
            <p class="text-sm font-medium text-slate-500">
                Affected orders
            </p>

            <p class="mt-2 text-3xl font-bold text-[#16324F]">
                {{ pagination.total }}
            </p>

            <p class="mt-1 text-xs text-slate-500">
                Total matching orders
            </p>
        </article>

        <article
            class="rounded-xl border border-slate-200
            bg-white p-5 shadow-sm"
        >
            <p class="text-sm font-medium text-slate-500">
                Medication lot
            </p>

            <p
                class="mt-2 break-all text-3xl
                font-bold text-[#16324F]"
            >
                {{ filters.lot }}
            </p>

            <p class="mt-1 text-xs text-slate-500">
                Applied lot number
            </p>
        </article>

        <article
            class="rounded-xl border border-slate-200
            bg-white p-5 shadow-sm"
        >
            <p class="text-sm font-medium text-slate-500">
                Purchase period
            </p>

            <p class="mt-3 text-lg font-semibold text-[#16324F]">
                {{ filters.start_date }}
            </p>

            <p class="mt-1 text-sm text-slate-500">
                to {{ filters.end_date }}
            </p>
        </article>
    </section>
</template>