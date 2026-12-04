<script setup lang="ts">
import BaseModal from '../common/BaseModal.vue';

import { orderService } from '../../services/orderService';
import { useResourceDetail } from '../../composables/useResourceDetail';

import type { Customer } from '../../types/order';

const props = defineProps<{
    customerId: number;
}>();

const emit = defineEmits<{
    (event: 'close'): void;
    (event: 'unauthorized'): void;
}>();

const {
    data: customer,
    loading,
    errorMessage,
    load,
} = useResourceDetail<Customer>(
    () => orderService.getCustomer(props.customerId),
    () => emit('unauthorized')
);
</script>

<template>
    <BaseModal
        title="Buyer details"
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
                Loading buyer details...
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

        <!-- Buyer details -->
        <div v-else-if="customer" class="space-y-6">
            <div class="text-center">
                <div
                    class="mx-auto mb-3 flex h-16 w-16
                    items-center justify-center
                    rounded-full bg-slate-100
                    text-2xl font-bold text-[#16324F]"
                >
                    {{ customer.name.charAt(0).toUpperCase() }}
                </div>

                <h3 class="text-xl font-semibold">
                    {{ customer.name }}
                </h3>

                <p class="mt-1 text-sm text-slate-500">
                    Customer #{{ customer.id }}
                </p>
            </div>

            <div
                class="divide-y divide-slate-200
                rounded-xl border border-slate-200"
            >
                <div class="p-4">
                    <p class="text-xs font-medium text-slate-500">
                        Full name
                    </p>

                    <p class="mt-1 font-medium">
                        {{ customer.name }}
                    </p>
                </div>

                <div class="p-4">
                    <p class="text-xs font-medium text-slate-500">
                        Email address
                    </p>

                    <p class="mt-1 break-all font-medium">
                        {{ customer.email }}
                    </p>
                </div>

                <div class="p-4">
                    <p class="text-xs font-medium text-slate-500">
                        Phone number
                    </p>

                    <p class="mt-1 font-medium">
                        {{ customer.phone || 'Not available' }}
                    </p>
                </div>
            </div>
        </div>
    </BaseModal>
</template>