<script setup lang="ts">
import {
    computed,
    nextTick,
    ref,
    watchEffect,
} from 'vue';

import type { OrderSearchResult } from '../../types/order';

const props = defineProps<{
    orders: OrderSearchResult[];
    selectedOrderIds: number[];
}>();

const emit = defineEmits<{
    (event: 'view-order', orderId: number): void;
    (event: 'view-buyer', customerId: number): void;
    (event: 'alert-buyer', order: OrderSearchResult): void;
    (
        event: 'selection-change',
        order: OrderSearchResult,
        selected: boolean
    ): void;
    (
        event: 'page-selection-change',
        orders: OrderSearchResult[],
        selected: boolean
    ): void;
}>();

const pageSelectionCheckbox = ref<HTMLInputElement | null>(null);

const selectedOrderIdSet = computed(
    () => new Set(props.selectedOrderIds)
);

const selectedVisibleCount = computed(() => {
    return props.orders.filter(
        (order) => selectedOrderIdSet.value.has(order.id)
    ).length;
});

const allVisibleSelected = computed(() => {
    return props.orders.length > 0
        && selectedVisibleCount.value === props.orders.length;
});

const someVisibleSelected = computed(() => {
    return selectedVisibleCount.value > 0
        && !allVisibleSelected.value;
});

watchEffect(() => {
    if (pageSelectionCheckbox.value) {
        pageSelectionCheckbox.value.indeterminate =
            someVisibleSelected.value;
    }
});

function isOrderSelected(orderId: number): boolean {
    return selectedOrderIdSet.value.has(orderId);
}

function handlePageSelectionChange(event: Event): void {
    if (!(event.currentTarget instanceof HTMLInputElement)) {
        return;
    }

    const checkbox = event.currentTarget;

    emit(
        'page-selection-change',
        props.orders,
        checkbox.checked
    );

    void nextTick(() => {
        checkbox.checked = allVisibleSelected.value;
        checkbox.indeterminate = someVisibleSelected.value;
    });
}

function handleOrderSelectionChange(
    event: Event,
    order: OrderSearchResult
): void {
    if (!(event.currentTarget instanceof HTMLInputElement)) {
        return;
    }

    const checkbox = event.currentTarget;

    emit(
        'selection-change',
        order,
        checkbox.checked
    );

    void nextTick(() => {
        checkbox.checked = isOrderSelected(order.id);
    });
}
</script>

<template>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1150px] text-left text-sm">
            <thead class="border-y border-slate-200 bg-slate-50">
                <tr>
                    <th
                        scope="col"
                        class="w-14 px-5 py-4"
                    >
                        <input
                            ref="pageSelectionCheckbox"
                            type="checkbox"
                            :checked="allVisibleSelected"
                            aria-label="Select all orders on this page"
                            class="h-4 w-4 cursor-pointer rounded
                            border-slate-300 accent-[#16324F]"
                            @change="handlePageSelectionChange"
                        >
                    </th>

                    <th
                        scope="col"
                        class="px-5 py-4 font-semibold text-slate-600"
                    >
                        Order ID
                    </th>

                    <th
                        scope="col"
                        class="px-5 py-4 font-semibold text-slate-600"
                    >
                        Customer
                    </th>

                    <th
                        scope="col"
                        class="px-5 py-4 font-semibold text-slate-600"
                    >
                        Contact information
                    </th>

                    <th
                        scope="col"
                        class="px-5 py-4 font-semibold text-slate-600"
                    >
                        Purchase date
                    </th>

                    <th
                        scope="col"
                        class="px-5 py-4 font-semibold text-slate-600"
                    >
                        Affected medications
                    </th>

                    <th
                        scope="col"
                        class="px-5 py-4 font-semibold text-slate-600"
                    >
                        Actions
                    </th>
                </tr>
            </thead>

            <tbody class="divide-y divide-slate-100">
                <tr
                    v-for="order in orders"
                    :key="order.id"
                    class="transition-colors hover:bg-slate-50"
                    :class="{
                        'bg-sky-50/70': isOrderSelected(order.id),
                    }"
                >
                    <td class="w-14 px-5 py-4">
                        <input
                            type="checkbox"
                            :checked="isOrderSelected(order.id)"
                            :aria-label="`Select order ${order.id}`"
                            class="h-4 w-4 cursor-pointer rounded
                            border-slate-300 accent-[#16324F]"
                            @change="
                                handleOrderSelectionChange($event, order)
                            "
                        >
                    </td>

                    <td class="whitespace-nowrap px-5 py-4">
                        <span class="font-semibold text-[#16324F]">
                            #{{ order.id }}
                        </span>
                    </td>

                    <td class="px-5 py-4">
                        <p class="font-medium text-slate-900">
                            {{ order.customer.name }}
                        </p>
                    </td>

                    <td class="px-5 py-4">
                        <p class="text-slate-700">
                            {{ order.customer.email }}
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            {{ order.customer.phone || 'Not available' }}
                        </p>
                    </td>

                    <td class="whitespace-nowrap px-5 py-4">
                        <span class="text-slate-700">
                            {{ order.purchase_date }}
                        </span>
                    </td>

                    <td class="px-5 py-4">
                        <div class="space-y-2">
                            <div
                                v-for="(medication, index) in order.affected_medications"
                                :key="`${medication.id}-${index}`"
                                class="rounded-md border
                                border-amber-200 bg-amber-50
                                px-3 py-2"
                            >
                                <p class="font-medium text-amber-900">
                                    {{ medication.name }}
                                </p>

                                <p class="mt-1 text-xs text-amber-700">
                                    Lot: {{ medication.lot_number }}
                                    · Qty: {{ medication.quantity }}
                                </p>
                            </div>
                        </div>
                    </td>

                    <td class="px-5 py-4">
                        <div class="flex flex-col gap-2">
                            <button
                                type="button"
                                class="rounded-lg border border-[#16324F]
                                px-3 py-2 text-sm font-semibold
                                text-[#16324F] transition-colors
                                hover:bg-[#16324F] hover:text-white"
                                @click="emit('view-order', order.id)"
                            >
                                View Order
                            </button>

                            <button
                                type="button"
                                class="rounded-lg border border-[#16324F]
                                px-3 py-2 text-sm font-semibold
                                text-[#16324F] transition-colors
                                hover:bg-[#16324F] hover:text-white"
                                @click="emit('view-buyer', order.customer.id)"
                            >
                                View Buyer
                            </button>

                            <button
                                type="button"
                                class="whitespace-nowrap rounded-lg
                                bg-[#16324F] px-3 py-2 text-xs
                                font-medium text-white
                                hover:bg-[#244B70]"
                                @click="emit('alert-buyer', order)"
                            >
                                Alert Buyer
                            </button>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
