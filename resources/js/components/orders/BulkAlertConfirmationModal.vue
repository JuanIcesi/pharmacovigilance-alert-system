<script setup lang="ts">
import { computed, ref } from 'vue';
import { isAxiosError } from 'axios';

import BaseModal from '../common/BaseModal.vue';

import { alertService } from '../../services/alertService';

import type {
    BulkAlertStatus,
    BulkAlertSummary,
} from '../../types/alert';
import type {
    Customer,
    OrderSearchResult,
} from '../../types/order';

interface CustomerOrderGroup {
    customer: Customer;
    orders: OrderSearchResult[];
}

interface ValidationErrorPayload {
    message?: string;
    errors?: Record<string, string[]>;
}

const props = defineProps<{
    orders: OrderSearchResult[];
    affectedLot: string;
}>();

const emit = defineEmits<{
    (event: 'close'): void;
    (event: 'unauthorized'): void;
    (event: 'completed', result: BulkAlertSummary): void;
}>();

const sending = ref(false);
const blocked = ref(false);
const errorMessage = ref('');
const result = ref<BulkAlertSummary | null>(null);

let hasEmittedCompletion = false;

const customerGroups = computed<CustomerOrderGroup[]>(() => {
    const groups = new Map<number, CustomerOrderGroup>();

    props.orders.forEach((order) => {
        const existingGroup = groups.get(order.customer.id);

        if (existingGroup) {
            existingGroup.orders.push(order);
            return;
        }

        groups.set(order.customer.id, {
            customer: order.customer,
            orders: [order],
        });
    });

    return Array.from(groups.values());
});

const resultMessage = computed(() => {
    if (!result.value) {
        return '';
    }

    if (
        result.value.results.length > 0
        && result.value.results.every(
            (customerResult) => customerResult.status === 'skipped'
        )
    ) {
        const hasUncertainHistory = result.value.results.some(
            (customerResult) => customerResult.skipped_orders.some(
                (order) => order.status !== 'sent'
            )
        );

        return hasUncertainHistory
            ? 'No new emails were sent because all selected orders were '
                + 'already registered. Some records require review.'
            : 'No new emails were sent because all selected orders '
                + 'were already registered.';
    }

    const hasReviewRequired = result.value.results.some(
        (customerResult) =>
            customerResult.status !== 'sent'
            || customerResult.skipped_orders.some(
                (order) => order.status !== 'sent'
            )
    );

    if (hasReviewRequired) {
        return 'Bulk alert processing completed with items '
            + 'requiring attention.';
    }

    return 'Bulk safety alerts processed successfully.';
});

const resultMessageClass = computed(() => {
    if (!result.value) {
        return '';
    }

    const allSent = result.value.results.length > 0
        && result.value.results.every(
            (customerResult) => customerResult.status === 'sent'
        )
        && result.value.results.every(
            (customerResult) => customerResult.skipped_orders.every(
                (order) => order.status === 'sent'
            )
        );

    return allSent
        ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
        : 'border-amber-200 bg-amber-50 text-amber-900';
});

function statusLabel(status: BulkAlertStatus): string {
    switch (status) {
        case 'sent':
            return 'Email sent';
        case 'skipped':
            return 'Already registered';
        case 'unconfirmed':
            return 'Delivery unconfirmed';
        case 'invalid_recipient':
            return 'Invalid email';
        case 'conflict':
            return 'Reservation conflict';
    }
}

function statusClass(status: BulkAlertStatus): string {
    switch (status) {
        case 'sent':
            return 'bg-emerald-100 text-emerald-800';
        case 'skipped':
            return 'bg-slate-100 text-slate-700';
        case 'unconfirmed':
        case 'conflict':
            return 'bg-amber-100 text-amber-900';
        case 'invalid_recipient':
            return 'bg-red-100 text-red-800';
    }
}

function validationMessage(
    payload: ValidationErrorPayload | undefined
): string {
    const firstError = payload?.errors
        ? Object.values(payload.errors).flat()[0]
        : undefined;

    return firstError
        ?? payload?.message
        ?? 'Please verify the selected orders and affected lot.';
}

async function handleSendAlerts(): Promise<void> {
    if (sending.value || blocked.value || result.value) {
        return;
    }

    if (props.orders.length < 1 || props.orders.length > 50) {
        errorMessage.value =
            'Select between 1 and 50 orders before sending alerts.';
        return;
    }

    sending.value = true;
    errorMessage.value = '';

    try {
        const response = await alertService.sendBulk({
            order_ids: props.orders.map((order) => order.id),
            lot: props.affectedLot,
        });

        result.value = response.data;

        if (!hasEmittedCompletion) {
            hasEmittedCompletion = true;
            emit('completed', response.data);
        }
    } catch (error: unknown) {
        if (isAxiosError<ValidationErrorPayload>(error)) {
            if (
                error.code === 'ECONNABORTED'
                || error.code === 'ETIMEDOUT'
                || !error.response
            ) {
                blocked.value = true;
                errorMessage.value =
                    'The server response could not be confirmed. Some alerts '
                    + 'may have been processed. Review the audit records '
                    + 'before trying again.';
                return;
            }

            switch (error.response.status) {
                case 401:
                    emit('unauthorized');
                    break;

                case 419:
                    blocked.value = true;
                    errorMessage.value =
                        'Your security token has expired. Reload the page '
                        + 'before attempting another bulk alert.';
                    break;

                case 422:
                    errorMessage.value = validationMessage(
                        error.response.data
                    );
                    break;

                case 429:
                    errorMessage.value =
                        'The bulk alert request limit was exceeded. '
                        + 'You may try again manually later.';
                    break;

                case 409:
                    blocked.value = true;
                    errorMessage.value =
                        'A reservation conflict occurred. Review the audit '
                        + 'records before trying again.';
                    break;

                case 503:
                    blocked.value = true;
                    errorMessage.value =
                        'The delivery result could not be confirmed and '
                        + 'requires manual review.';
                    break;

                case 500:
                    blocked.value = true;
                    errorMessage.value =
                        'The operation may have completed partially. Review '
                        + 'the audit records before trying again.';
                    break;

                default:
                    blocked.value = true;
                    errorMessage.value =
                        'The bulk alert result could not be confirmed. '
                        + 'Review the audit records before trying again.';
            }
        } else {
            blocked.value = true;
            errorMessage.value =
                'An unexpected error occurred. Some alerts may have been '
                + 'processed. Review the audit records before trying again.';
        }
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <BaseModal
        title="Confirm bulk safety alerts"
        :busy="sending"
        @close="emit('close')"
    >
        <div class="space-y-5">
            <template v-if="result">
                <div
                    role="status"
                    class="rounded-xl border p-4"
                    :class="resultMessageClass"
                >
                    <p class="font-semibold">
                        {{ resultMessage }}
                    </p>

                    <p class="mt-2 text-sm">
                        An email marked as sent was accepted by the mail
                        server; receipt or reading is not guaranteed.
                    </p>
                </div>

                <section class="grid gap-3 sm:grid-cols-2">
                    <article
                        v-for="metric in [
                            ['Requested orders', result.requested_orders],
                            ['Affected customers', result.affected_customers],
                            ['Emails sent', result.emails_sent],
                            ['Orders sent', result.orders_sent],
                        ]"
                        :key="metric[0]"
                        class="rounded-lg border border-slate-200
                        bg-slate-50 p-4"
                    >
                        <p class="text-xs font-medium text-slate-500">
                            {{ metric[0] }}
                        </p>
                        <p class="mt-1 text-2xl font-bold text-[#16324F]">
                            {{ metric[1] }}
                        </p>
                    </article>
                </section>

                <section class="space-y-4">
                    <article
                        v-for="customerResult in result.results"
                        :key="customerResult.customer_id"
                        class="rounded-xl border border-slate-200 p-4"
                    >
                        <div
                            class="flex flex-wrap items-start
                            justify-between gap-3"
                        >
                            <div>
                                <h3 class="font-semibold text-slate-900">
                                    {{ customerResult.customer_name }}
                                </h3>
                                <p
                                    class="mt-1 break-all
                                    text-sm text-slate-500"
                                >
                                    {{ customerResult.recipient_email }}
                                </p>
                            </div>

                            <span
                                class="rounded-full px-3 py-1
                                text-xs font-semibold"
                                :class="statusClass(customerResult.status)"
                            >
                                {{ statusLabel(customerResult.status) }}
                            </span>
                        </div>

                        <div
                            v-if="customerResult.order_ids.length"
                            class="mt-4"
                        >
                            <p class="text-xs font-medium text-slate-500">
                                {{
                                    customerResult.status === 'sent'
                                        ? 'Orders notified in this operation'
                                        : customerResult.status === 'unconfirmed'
                                            ? 'Orders requiring review'
                                            : 'Selected orders'
                                }}
                            </p>
                            <p class="mt-1 text-sm text-slate-700">
                                {{ customerResult.order_ids
                                    .map((id) => `#${id}`).join(', ') }}
                            </p>
                        </div>

                        <div
                            v-if="customerResult.skipped_orders.length"
                            class="mt-4"
                        >
                            <p class="text-xs font-medium text-slate-500">
                                Previously registered orders
                            </p>
                            <ul class="mt-2 space-y-1 text-sm text-slate-700">
                                <li
                                    v-for="skippedOrder
                                        in customerResult.skipped_orders"
                                    :key="skippedOrder.order_id"
                                >
                                    Order #{{ skippedOrder.order_id }}
                                    &mdash; {{ skippedOrder.status }}
                                </li>
                            </ul>
                        </div>
                    </article>
                </section>
            </template>

            <template v-else>
                <section
                    class="grid gap-3 rounded-xl border
                    border-slate-200 bg-slate-50 p-4 sm:grid-cols-3"
                >
                    <div>
                        <p class="text-xs font-medium text-slate-500">
                            Affected lot
                        </p>
                        <p class="mt-1 font-semibold text-[#16324F]">
                            {{ affectedLot }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-slate-500">
                            Selected orders
                        </p>
                        <p class="mt-1 font-semibold">
                            {{ orders.length }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-slate-500">
                            Selected buyers
                        </p>
                        <p class="mt-1 font-semibold">
                            {{ customerGroups.length }}
                        </p>
                    </div>
                </section>

                <div class="space-y-4">
                    <article
                        v-for="group in customerGroups"
                        :key="group.customer.id"
                        class="rounded-xl border border-slate-200 p-4"
                    >
                        <h3 class="font-semibold text-slate-900">
                            {{ group.customer.name }}
                        </h3>
                        <p class="mt-1 break-all text-sm text-slate-500">
                            {{ group.customer.email }}
                        </p>

                        <div class="mt-3 space-y-3">
                            <div
                                v-for="order in group.orders"
                                :key="order.id"
                                class="rounded-lg border border-amber-200
                                bg-amber-50 p-3"
                            >
                                <p class="font-medium text-amber-900">
                                    Order #{{ order.id }}
                                </p>
                                <ul
                                    class="mt-2 space-y-1
                                    text-xs text-amber-800"
                                >
                                    <li
                                        v-for="medication
                                            in order.affected_medications"
                                        :key="medication.id"
                                    >
                                        {{ medication.name }}
                                        &mdash; Qty: {{ medication.quantity }}
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </article>
                </div>

                <p class="text-sm leading-relaxed text-slate-600">
                    One email will be attempted per buyer for eligible
                    orders. Orders with registered alerts will be skipped,
                    so the final number of emails may be lower than the
                    number of selected buyers.
                </p>

                <div
                    v-if="errorMessage"
                    role="alert"
                    class="rounded-lg border border-red-200
                    bg-red-50 p-4 text-sm text-red-700"
                >
                    {{ errorMessage }}
                </div>

                <div
                    v-if="sending"
                    role="status"
                    class="flex items-center gap-3 rounded-lg
                    bg-slate-50 p-4"
                >
                    <span
                        class="h-5 w-5 animate-spin rounded-full
                        border-2 border-slate-300 border-t-[#16324F]"
                    ></span>
                    <span class="text-sm text-slate-600">
                        Processing bulk safety alerts...
                    </span>
                </div>
            </template>
        </div>

        <template #footer="{ close }">
            <button
                type="button"
                :disabled="sending"
                class="rounded-lg border border-slate-300
                px-5 py-2.5 text-sm font-medium text-slate-700
                hover:bg-slate-100 disabled:cursor-not-allowed
                disabled:opacity-50"
                @click="close"
            >
                {{ result || blocked ? 'Close' : 'Cancel' }}
            </button>

            <button
                v-if="!result && !blocked"
                type="button"
                :disabled="sending"
                class="rounded-lg bg-[#16324F] px-5 py-2.5
                text-sm font-medium text-white hover:bg-[#244B70]
                disabled:cursor-not-allowed disabled:opacity-50"
                @click="handleSendAlerts"
            >
                {{ sending ? 'Sending...' : 'Send Alerts' }}
            </button>
        </template>
    </BaseModal>
</template>
