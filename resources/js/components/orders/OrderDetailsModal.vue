<script setup lang="ts">
import BaseModal from '../common/BaseModal.vue';

import { orderService } from '../../services/orderService';
import { useResourceDetail } from '../../composables/useResourceDetail';

import type { OrderDetail } from '../../types/order';

const props = defineProps<{
    orderId: number;
    affectedLot: string;
}>();

const emit = defineEmits<{
    (event: 'close'): void;
    (event: 'unauthorized'): void;
}>();

const {
    data: order,
    loading,
    errorMessage,
    load,
} = useResourceDetail<OrderDetail>(
    () => orderService.getOrder(props.orderId),
    () => emit('unauthorized')
);
</script>

<template>
    <BaseModal
        :title="`Order #${orderId} — Details`"
        @close="emit('close')"
    >
        <!-- Loading state -->
        <div
            v-if="loading"
            role="status"
            class="py-10 text-center"
        >
            <div
                class="mx-auto mb-4 h-8 w-8 animate-spin
                rounded-full border-4 border-slate-200
                border-t-[#16324F]"
            ></div>

            <p class="text-sm text-slate-500">
                Loading order details...
            </p>
        </div>

        <!-- Error state -->
        <div
            v-else-if="errorMessage"
            role="alert"
            class="rounded-lg border border-red-200
            bg-red-50 p-4"
        >
            <p class="text-sm text-red-700">
                {{ errorMessage }}
            </p>

            <button
                type="button"
                class="mt-3 text-sm font-semibold
                text-red-800 underline"
                @click="load"
            >
                Try again
            </button>
        </div>

        <!-- Order details -->
        <div v-else-if="order" class="space-y-6">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="rounded-lg bg-slate-50 p-4">
                    <p class="text-xs font-medium text-slate-500">
                        Order ID
                    </p>

                    <p class="mt-1 font-semibold">
                        #{{ order.id }}
                    </p>
                </div>

                <div class="rounded-lg bg-slate-50 p-4">
                    <p class="text-xs font-medium text-slate-500">
                        Purchase date
                    </p>

                    <p class="mt-1 font-semibold">
                        {{ order.purchase_date }}
                    </p>
                </div>
            </div>

            <!-- Customer information -->
            <section>
                <h3 class="mb-3 font-semibold">
                    Customer information
                </h3>

                <div
                    class="space-y-3 rounded-lg
                    border border-slate-200 p-4"
                >
                    <p class="font-medium">
                        {{ order.customer.name }}
                    </p>

                    <p class="break-all text-sm text-slate-600">
                        {{ order.customer.email }}
                    </p>

                    <p class="text-sm text-slate-600">
                        {{ order.customer.phone || 'Not available' }}
                    </p>
                </div>
            </section>

            <!-- Medications -->
            <section>
                <div
                    class="mb-3 flex items-center
                    justify-between gap-3"
                >
                    <h3 class="font-semibold">
                        Medications
                    </h3>

                    <span class="text-xs text-slate-500">
                        {{ order.items.length }} items
                    </span>
                </div>

                <p class="mb-4 text-xs text-slate-500">
                    Medications matching lot {{ affectedLot }}
                    are highlighted.
                </p>

                <div class="space-y-3">
                    <article
                        v-for="item in order.items"
                        :key="item.id"
                        class="rounded-lg border p-4"
                        :class="
                            item.medication.lot_number === affectedLot
                                ? 'border-amber-200 bg-amber-50'
                                : 'border-slate-200 bg-slate-50'
                        "
                    >
                        <div
                            class="flex flex-wrap items-center
                            justify-between gap-2"
                        >
                            <p class="font-medium">
                                {{ item.medication.name }}
                            </p>

                            <span
                                v-if="
                                    item.medication.lot_number
                                    === affectedLot
                                "
                                class="rounded-full bg-amber-100
                                px-2.5 py-1 text-xs
                                font-medium text-amber-800"
                            >
                                Affected lot
                            </span>
                        </div>

                        <div
                            class="mt-2 flex flex-wrap
                            gap-4 text-sm text-slate-600"
                        >
                            <span>
                                Lot: {{ item.medication.lot_number }}
                            </span>

                            <span>
                                Quantity: {{ item.quantity }}
                            </span>
                        </div>
                    </article>
                </div>
            </section>
        </div>
    </BaseModal>
</template>