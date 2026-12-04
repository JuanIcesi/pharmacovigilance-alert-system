<script setup lang="ts">
import { ref } from 'vue';
import { isAxiosError } from 'axios';

import { orderService } from '../../services/orderService';

import type { AppliedFilters } from '../../types/order';

interface ErrorPayload {
    message?: string;
    errors?: Record<string, string[]>;
}

const props = defineProps<{
    appliedFilters: AppliedFilters | null;
    totalResults: number;
    searchLoading: boolean;
}>();

const emit = defineEmits<{
    (event: 'unauthorized'): void;
}>();

const exporting = ref(false);
const errorMessage = ref('');

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object'
        && value !== null
        && !Array.isArray(value);
}

function errorPayload(value: unknown): ErrorPayload | null {
    if (!isRecord(value)) {
        return null;
    }

    const message = typeof value.message === 'string'
        ? value.message
        : undefined;

    const errors: Record<string, string[]> = {};

    if (isRecord(value.errors)) {
        Object.entries(value.errors).forEach(([field, messages]) => {
            if (
                Array.isArray(messages)
                && messages.every(
                    (messageItem) => typeof messageItem === 'string'
                )
            ) {
                errors[field] = messages;
            }
        });
    }

    return {
        message,
        errors: Object.keys(errors).length > 0
            ? errors
            : undefined,
    };
}

async function blobErrorMessage(blob: Blob): Promise<string | null> {
    if (!blob.type.toLowerCase().includes('json')) {
        return null;
    }

    try {
        const payload = errorPayload(
            JSON.parse(await blob.text()) as unknown
        );

        const firstValidationError = payload?.errors
            ? Object.values(payload.errors).flat()[0]
            : undefined;

        return firstValidationError ?? payload?.message ?? null;
    } catch {
        return null;
    }
}

async function handleExport(): Promise<void> {
    if (
        exporting.value
        || props.searchLoading
        || props.totalResults < 1
        || !props.appliedFilters
    ) {
        return;
    }

    const filters: AppliedFilters = {
        ...props.appliedFilters,
    };

    exporting.value = true;
    errorMessage.value = '';

    try {
        const { blob, filename } = await orderService.exportCsv(filters);
        const objectUrl = URL.createObjectURL(blob);
        const link = document.createElement('a');

        try {
            link.href = objectUrl;
            link.download = filename;
            link.hidden = true;
            document.body.appendChild(link);
            link.click();
        } finally {
            link.remove();
            window.setTimeout(() => {
                URL.revokeObjectURL(objectUrl);
            }, 0);
        }
    } catch (error: unknown) {
        if (isAxiosError<Blob>(error)) {
            const serverMessage = error.response?.data instanceof Blob
                ? await blobErrorMessage(error.response.data)
                : null;

            if (
                error.code === 'ECONNABORTED'
                || error.code === 'ETIMEDOUT'
            ) {
                errorMessage.value =
                    'The export took too long. Please try again later.';
            } else if (!error.response) {
                errorMessage.value =
                    'Unable to connect to the server. Check your connection '
                    + 'and try again.';
            } else {
                switch (error.response.status) {
                    case 401:
                        emit('unauthorized');
                        break;

                    case 419:
                        errorMessage.value =
                            'Your security token has expired. Reload the '
                            + 'page before exporting again.';
                        break;

                    case 422:
                        errorMessage.value = serverMessage
                            ?? 'Please verify the applied search filters.';
                        break;

                    case 429:
                        errorMessage.value =
                            'The export request limit was exceeded. '
                            + 'Please try again later.';
                        break;

                    case 500:
                    case 503:
                        errorMessage.value =
                            'The CSV export could not be generated. '
                            + 'Please try again later.';
                        break;

                    default:
                        errorMessage.value = serverMessage
                            ?? 'Unable to download the CSV export.';
                }
            }
        } else if (
            error instanceof Error
            && error.message === 'INVALID_CSV_RESPONSE'
        ) {
            errorMessage.value =
                'The server did not return a valid CSV file.';
        } else {
            errorMessage.value =
                'An unexpected error prevented the CSV download.';
        }
    } finally {
        exporting.value = false;
    }
}
</script>

<template>
    <div class="flex flex-col items-start gap-2 sm:items-end">
        <button
            type="button"
            :disabled="
                !appliedFilters
                || totalResults < 1
                || searchLoading
                || exporting
            "
            :aria-busy="exporting"
            class="inline-flex items-center justify-center gap-2
            rounded-lg border border-[#16324F] bg-white
            px-4 py-2 text-sm font-semibold text-[#16324F]
            hover:bg-slate-50 disabled:cursor-not-allowed
            disabled:opacity-40"
            @click="handleExport"
        >
            <span
                v-if="exporting"
                aria-hidden="true"
                class="h-4 w-4 animate-spin rounded-full
                border-2 border-slate-300 border-t-[#16324F]"
            ></span>

            {{ exporting ? 'Exporting...' : 'Export CSV' }}
        </button>

        <p
            v-if="errorMessage"
            role="alert"
            class="max-w-sm text-left text-xs text-red-700 sm:text-right"
        >
            {{ errorMessage }}
        </p>
    </div>
</template>
