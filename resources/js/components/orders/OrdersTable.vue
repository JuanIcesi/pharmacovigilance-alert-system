<script setup lang="ts">
import type { OrderSearchResult } from '../../types/order';

defineProps<{
    orders: OrderSearchResult[];
}>();

const emit = defineEmits<{
    (event: 'view-order', orderId: number): void;
    (event: 'view-buyer', customerId: number): void;
    (event: 'alert-buyer', order: OrderSearchResult): void;
}>();
</script>

<template>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1100px] text-left text-sm">
            <thead class="border-y border-slate-200 bg-slate-50">
                <tr>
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
                >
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
