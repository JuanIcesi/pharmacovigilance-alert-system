<script setup lang="ts">
import type { PaginationMeta } from '../../types/order';

defineProps<{
    pagination: PaginationMeta;
    loading: boolean;
}>();

const emit = defineEmits<{
    (event: 'change', page: number): void;
}>();
</script>

<template>
    <div
        class="flex flex-wrap items-center justify-between
        gap-4 border-t border-slate-200 px-5 py-4"
    >
        <p class="text-sm text-slate-500">
            Showing
            <span class="font-medium text-slate-700">
                {{ pagination.from ?? 0 }}
            </span>
            –
            <span class="font-medium text-slate-700">
                {{ pagination.to ?? 0 }}
            </span>
            of
            <span class="font-medium text-slate-700">
                {{ pagination.total }}
            </span>
            orders
        </p>

        <div class="flex items-center gap-3">
            <button
                type="button"
                :disabled="
                    loading || pagination.current_page <= 1
                "
                class="rounded-lg border border-slate-300
                px-3 py-2 text-sm font-medium text-slate-700
                hover:bg-slate-50
                disabled:cursor-not-allowed disabled:opacity-40"
                @click="emit('change', pagination.current_page - 1)"
            >
                Previous
            </button>

            <span class="text-sm font-medium text-slate-700">
                Page {{ pagination.current_page }}
                of {{ pagination.last_page }}
            </span>

            <button
                type="button"
                :disabled="
                    loading ||
                    pagination.current_page >= pagination.last_page
                "
                class="rounded-lg border border-slate-300
                px-3 py-2 text-sm font-medium text-slate-700
                hover:bg-slate-50
                disabled:cursor-not-allowed disabled:opacity-40"
                @click="emit('change', pagination.current_page + 1)"
            >
                Next
            </button>
        </div>
    </div>
</template>