<script setup lang="ts">
defineProps<{
    selectedCount: number;
    selectedCustomerCount: number;
    maximumSelection: number;
    errorMessage: string;
    loading: boolean;
}>();

const emit = defineEmits<{
    (event: 'clear'): void;
    (event: 'alert'): void;
}>();
</script>

<template>
    <div
        class="border-t border-slate-200 bg-slate-50
        px-5 py-4"
    >
        <div
            class="flex flex-col gap-4 lg:flex-row
            lg:items-center lg:justify-between"
        >
            <div>
                <div class="flex flex-wrap items-center gap-3">
                    <p class="font-semibold text-slate-900">
                        {{ selectedCount }} selected orders
                    </p>

                    <span
                        class="rounded-full bg-white px-3 py-1
                        text-xs font-medium text-slate-600
                        ring-1 ring-slate-200"
                    >
                        {{ selectedCustomerCount }} buyers
                    </span>

                    <span class="text-xs text-slate-500">
                        Maximum {{ maximumSelection }} orders
                    </span>
                </div>

                <p
                    v-if="errorMessage"
                    role="alert"
                    class="mt-2 text-sm font-medium text-red-700"
                >
                    {{ errorMessage }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button
                    type="button"
                    :disabled="selectedCount === 0"
                    class="rounded-lg border border-slate-300
                    bg-white px-4 py-2.5 text-sm font-medium
                    text-slate-700 hover:bg-slate-100
                    disabled:cursor-not-allowed disabled:opacity-40"
                    @click="emit('clear')"
                >
                    Clear Selection
                </button>

                <button
                    type="button"
                    :disabled="selectedCount === 0 || loading"
                    class="rounded-lg bg-[#16324F] px-5 py-2.5
                    text-sm font-semibold text-white
                    hover:bg-[#244B70]
                    disabled:cursor-not-allowed disabled:opacity-40"
                    @click="emit('alert')"
                >
                    Alert Selected
                </button>
            </div>
        </div>
    </div>
</template>
