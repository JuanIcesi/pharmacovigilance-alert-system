<script setup lang="ts">
import { ref } from 'vue';
import { isAxiosError } from 'axios';

import BaseModal from '../common/BaseModal.vue';

import { alertService } from '../../services/alertService';

import type { OrderSearchResult } from '../../types/order';
import type { AlertResult } from '../../types/alert';

const props = defineProps<{
    order: OrderSearchResult;
    affectedLot: string;
}>();

const emit = defineEmits<{
    (event: 'close'): void;
    (event: 'unauthorized'): void;
}>();

const sending = ref(false);
const blocked = ref(false);
const errorMessage = ref('');
const result = ref<AlertResult | null>(null);

async function handleSendAlert(): Promise<void> {
    if (sending.value || blocked.value || result.value) {
        return;
    }

    sending.value = true;
    errorMessage.value = '';

    try {
        const response = await alertService.send({
            order_id: props.order.id,
            lot: props.affectedLot,
        });

        result.value = response.data;
    } catch (error: unknown) {
        if (isAxiosError(error)) {
            switch (error.response?.status) {
                case 401:
                    emit('unauthorized');
                    break;

                case 409:
                    blocked.value = true;
                    errorMessage.value =
                        'An alert already exists for this order and lot. '
                        + 'Duplicate sending is not allowed.';
                    break;

                case 419:
                    blocked.value = true;
                    errorMessage.value =
                        'Your security token has expired. '
                        + 'Please reload the page before continuing.';
                    break;

                case 422:
                    errorMessage.value =
                        'The order, medication lot or recipient '
                        + 'information is invalid.';
                    break;

                case 429:
                    errorMessage.value =
                        'Too many requests. Please try again later.';
                    break;

                case 503:
                    blocked.value = true;
                    errorMessage.value =
                        'Email delivery could not be confirmed. '
                        + 'Manual review is required before retrying.';
                    break;

                default:
                    blocked.value = true;
                    errorMessage.value =
                        'The alert result could not be confirmed. '
                        + 'Please review the alert before retrying.';
            }
        } else {
            blocked.value = true;
            errorMessage.value =
                'An unexpected error occurred. '
                + 'Please review the alert before retrying.';
        }
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <BaseModal
        title="Confirm safety alert"
        :busy="sending"
        @close="emit('close')"
    >
        <div class="space-y-5">

            <!-- Success state -->
            <div
                v-if="result"
                role="status"
                class="rounded-xl border border-emerald-200
                bg-emerald-50 p-5"
            >
                <h3 class="font-semibold text-emerald-800">
                    Safety alert sent successfully
                </h3>

                <p class="mt-2 text-sm text-emerald-700">
                    The email was accepted by the mail server
                    for {{ result.recipient_email }}.
                </p>

                <p class="mt-3 text-xs text-emerald-700">
                    Alert reference: #{{ result.id }}
                </p>
            </div>

            <template v-else>

                <!-- Recipient information -->
                <section
                    class="rounded-xl border
                    border-slate-200 p-4"
                >
                    <p class="text-xs font-medium text-slate-500">
                        Recipient
                    </p>

                    <p class="mt-2 text-lg font-semibold">
                        {{ order.customer.name }}
                    </p>

                    <p class="mt-1 break-all text-sm text-slate-600">
                        {{ order.customer.email }}
                    </p>

                    <p class="mt-3 text-sm text-slate-500">
                        Order #{{ order.id }}
                    </p>
                </section>

                <!-- Affected medications -->
                <section
                    class="rounded-xl border
                    border-amber-200 bg-amber-50 p-4"
                >
                    <h3 class="font-semibold text-amber-900">
                        Affected lot: {{ affectedLot }}
                    </h3>

                    <div class="mt-3 space-y-3">
                        <div
                            v-for="(medication, index)
                                in order.affected_medications"
                            :key="`${medication.id}-${index}`"
                            class="flex items-center justify-between
                            gap-3 border-t border-amber-200 pt-3"
                        >
                            <span class="text-sm text-amber-900">
                                {{ medication.name }}
                            </span>

                            <span
                                class="shrink-0 text-xs
                                text-amber-700"
                            >
                                Qty: {{ medication.quantity }}
                            </span>
                        </div>
                    </div>
                </section>

                <!-- Confirmation message -->
                <p class="text-sm leading-relaxed text-slate-600">
                    Are you sure you want to send a medication
                    safety alert to this buyer? The notification
                    will include the affected medications,
                    lot number and recommended action.
                </p>

                <!-- Error state -->
                <div
                    v-if="errorMessage"
                    role="alert"
                    class="rounded-lg border border-red-200
                    bg-red-50 p-4 text-sm text-red-700"
                >
                    {{ errorMessage }}
                </div>

                <!-- Sending state -->
                <div
                    v-if="sending"
                    role="status"
                    class="flex items-center gap-3 rounded-lg
                    bg-slate-50 p-4"
                >
                    <span
                        class="h-5 w-5 animate-spin rounded-full
                        border-2 border-slate-300
                        border-t-[#16324F]"
                    ></span>

                    <span class="text-sm text-slate-600">
                        Sending safety alert...
                    </span>
                </div>
            </template>
        </div>

        <!-- Custom footer -->
        <template #footer="{ close }">

            <button
                type="button"
                :disabled="sending"
                class="rounded-lg border border-slate-300
                px-5 py-2.5 text-sm font-medium text-slate-700
                hover:bg-slate-100 disabled:opacity-50"
                @click="close"
            >
                {{ result || blocked ? 'Close' : 'Cancel' }}
            </button>

            <button
                v-if="!result && !blocked"
                type="button"
                :disabled="sending"
                class="rounded-lg bg-[#16324F] px-5 py-2.5
                text-sm font-medium text-white
                hover:bg-[#244B70] disabled:cursor-not-allowed
                disabled:opacity-50"
                @click="handleSendAlert"
            >
                {{ sending ? 'Sending...' : 'Send Alert' }}
            </button>

        </template>
    </BaseModal>
</template>