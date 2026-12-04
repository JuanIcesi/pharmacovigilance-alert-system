<script setup lang="ts">
import { ref, watch } from 'vue';
import { useRouter } from 'vue-router';

import { useAuth } from '../composables/useAuth';
import { useOrderSearch } from '../composables/useOrderSearch';
import { useOrderSelection } from '../composables/useOrderSelection';

import SearchFilters from '../components/orders/SearchFilters.vue';
import SearchSummary from '../components/orders/SearchSummary.vue';
import OrdersTable from '../components/orders/OrdersTable.vue';
import OrdersPagination from '../components/orders/OrdersPagination.vue';
import OrderDetailsModal from '../components/orders/OrderDetailsModal.vue';
import CustomerDetailsModal from '../components/orders/CustomerDetailsModal.vue';
import AlertConfirmationModal from '../components/orders/AlertConfirmationModal.vue';
import BulkAlertToolbar from '../components/orders/BulkAlertToolbar.vue';
import BulkAlertConfirmationModal from '../components/orders/BulkAlertConfirmationModal.vue';
import ExportCsvButton from '../components/orders/ExportCsvButton.vue';

import type { BulkAlertSummary } from '../types/alert';
import type {
    OrderSearchFilters,
    OrderSearchResult,
} from '../types/order';

type SelectedDetail =
    | {
        kind: 'order';
        id: number;
        lot: string;
    }
    | {
        kind: 'customer';
        id: number;
    }
    | {
        kind: 'alert';
        order: OrderSearchResult;
        lot: string;
    }
    | {
        kind: 'bulk-alert';
        orders: OrderSearchResult[];
        lot: string;
    };

const router = useRouter();

const { user, logout } = useAuth();

const {
    orders,
    pagination,
    appliedFilters,
    loading,
    hasSearched,
    errorMessage,
    errorStatus,
    search,
    goToPage,
    reset,
} = useOrderSearch();

const {
    selectedOrders,
    selectedOrderIds,
    selectedCount,
    selectedCustomerCount,
    selectionError,
    maximumSelection,
    setOrderSelected,
    setPageSelected,
    removeOrders,
    clearSelection,
} = useOrderSelection();

const logoutLoading = ref(false);
const logoutError = ref('');
const selectedDetail = ref<SelectedDetail | null>(null);

watch(errorStatus, (status) => {
    if (status === 401) {
        void router.replace({ name: 'login' });
    }
});

async function handleLogout(): Promise<void> {
    if (logoutLoading.value) {
        return;
    }

    logoutLoading.value = true;
    logoutError.value = '';

    try {
        await logout();

        await router.replace({ name: 'login' });
    } catch {
        logoutError.value =
            'Unable to sign out. Please try again.';
    } finally {
        logoutLoading.value = false;
    }
}

async function handleSearch(
    filters: OrderSearchFilters
): Promise<void> {
    clearSelection();

    await search(filters);
}

function handleReset(): void {
    clearSelection();
    reset();
}

function handleOrderSelectionChange(
    order: OrderSearchResult,
    selected: boolean
): void {
    setOrderSelected(order, selected);
}

function handlePageSelectionChange(
    pageOrders: OrderSearchResult[],
    selected: boolean
): void {
    setPageSelected(pageOrders, selected);
}

function openOrderDetails(orderId: number): void {
    if (!appliedFilters.value) {
        return;
    }

    selectedDetail.value = {
        kind: 'order',
        id: orderId,
        lot: appliedFilters.value.lot,
    };
}

function openCustomerDetails(customerId: number): void {
    selectedDetail.value = {
        kind: 'customer',
        id: customerId,
    };
}

function openAlertConfirmation(
    order: OrderSearchResult
): void {
    if (!appliedFilters.value) {
        return;
    }

    selectedDetail.value = {
        kind: 'alert',
        order,
        lot: appliedFilters.value.lot,
    };
}

function openBulkAlertConfirmation(): void {
    if (
        !appliedFilters.value
        || selectedCount.value < 1
        || selectedCount.value > maximumSelection
    ) {
        return;
    }

    selectedDetail.value = {
        kind: 'bulk-alert',
        orders: [...selectedOrders.value],
        lot: appliedFilters.value.lot,
    };
}

function handleBulkAlertCompleted(
    summary: BulkAlertSummary
): void {
    const removableOrderIds = new Set<number>();

    summary.results.forEach((customerResult) => {
        if (customerResult.status === 'sent') {
            customerResult.order_ids.forEach((orderId) => {
                removableOrderIds.add(orderId);
            });
        }

        customerResult.skipped_orders.forEach((skippedOrder) => {
            if (skippedOrder.status === 'sent') {
                removableOrderIds.add(skippedOrder.order_id);
            }
        });
    });

    removeOrders(Array.from(removableOrderIds));
}

function closeDetails(): void {
    selectedDetail.value = null;
}

function handleDetailsUnauthorized(): void {
    closeDetails();

    void router.replace({ name: 'login' });
}
</script>

<template>
    <div class="min-h-screen bg-slate-100 text-slate-900">

        <!-- Application header -->
        <header class="bg-[#16324F] text-white shadow-sm">
            <div
                class="mx-auto flex max-w-7xl flex-wrap
                items-center justify-between gap-4 px-6 py-4"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-10 w-10 items-center
                        justify-center rounded-lg
                        bg-white/10 font-bold"
                    >
                        LF
                    </div>

                    <div>
                        <h1 class="text-lg font-semibold">
                            Pharmacovigilance
                        </h1>

                        <p class="text-xs text-slate-300">
                            LifeFile
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-4">
                    <span class="text-sm text-slate-200">
                        {{ user?.name }}
                    </span>

                    <button
                        type="button"
                        :disabled="logoutLoading"
                        class="rounded-lg border border-white/30
                        px-4 py-2 text-sm hover:bg-white/10
                        disabled:opacity-50"
                        @click="handleLogout"
                    >
                        {{
                            logoutLoading
                                ? 'Signing out...'
                                : 'Sign out'
                        }}
                    </button>
                </div>
            </div>
        </header>

        <!-- Main content -->
        <main class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6">

            <div
                v-if="logoutError"
                role="alert"
                class="rounded-lg border border-red-200
                bg-red-50 p-4 text-sm text-red-700"
            >
                {{ logoutError }}
            </div>

            <!-- Page heading -->
            <div>
                <p class="mb-2 text-xs text-slate-500">
                    Pharmacovigilance / Medication Search
                </p>

                <h2 class="text-3xl font-bold tracking-tight">
                    Medication Safety Alerts
                </h2>

                <p class="mt-2 text-sm text-slate-500">
                    Identify affected medication orders and notify customers.
                </p>
            </div>

            <!-- Search form -->
            <SearchFilters
                :loading="loading"
                @search="handleSearch"
                @reset="handleReset"
            />

            <!-- Loading state -->
            <section
                v-if="loading"
                role="status"
                class="rounded-xl border border-slate-200
                bg-white px-6 py-16 text-center shadow-sm"
            >
                <div
                    class="mx-auto mb-4 h-9 w-9 animate-spin
                    rounded-full border-4 border-slate-200
                    border-t-[#16324F]"
                ></div>

                <h3 class="font-semibold text-slate-900">
                    Searching orders...
                </h3>

                <p class="mt-2 text-sm text-slate-500">
                    Retrieving affected medication orders.
                </p>
            </section>

            <!-- Error state -->
            <section
                v-else-if="errorMessage"
                role="alert"
                class="rounded-xl border border-red-200
                bg-red-50 p-6"
            >
                <h3 class="font-semibold text-red-800">
                    Search unsuccessful
                </h3>

                <p class="mt-2 text-sm text-red-700">
                    {{ errorMessage }}
                </p>
            </section>

            <!-- Initial state -->
            <section
                v-else-if="!hasSearched"
                class="rounded-xl border border-dashed
                border-slate-300 bg-white px-6 py-16 text-center"
            >
                <h3 class="text-lg font-semibold text-slate-900">
                    Search medication orders
                </h3>

                <p class="mt-2 text-sm text-slate-500">
                    Enter a lot number to identify affected orders.
                </p>
            </section>

            <!-- Search results -->
            <template v-else-if="pagination && appliedFilters">

                <SearchSummary
                    :pagination="pagination"
                    :filters="appliedFilters"
                />

                <section
                    class="overflow-hidden rounded-xl
                    border border-slate-200 bg-white shadow-sm"
                >
                    <div
                        class="flex flex-wrap items-center
                        justify-between gap-3 px-5 py-5"
                    >
                        <div>
                            <h3 class="text-lg font-semibold">
                                Affected Orders
                            </h3>

                            <p class="mt-1 text-sm text-slate-500">
                                Orders matching the selected medication lot.
                            </p>
                        </div>

                        <div
                            class="flex flex-wrap items-start
                            justify-end gap-3"
                        >
                            <span
                                class="rounded-full bg-slate-100
                                px-3 py-1 text-xs font-medium
                                text-slate-600"
                            >
                                {{ pagination.total }} results
                            </span>

                            <ExportCsvButton
                                :applied-filters="appliedFilters"
                                :total-results="pagination.total"
                                :search-loading="loading"
                                @unauthorized="handleDetailsUnauthorized"
                            />
                        </div>
                    </div>

                    <BulkAlertToolbar
                        :selected-count="selectedCount"
                        :selected-customer-count="selectedCustomerCount"
                        :maximum-selection="maximumSelection"
                        :error-message="selectionError"
                        :loading="loading"
                        @clear="clearSelection"
                        @alert="openBulkAlertConfirmation"
                    />

                    <!-- Empty results -->
                    <div
                        v-if="orders.length === 0"
                        class="border-t border-slate-100
                        px-6 py-14 text-center"
                    >
                        <h4 class="font-semibold text-slate-900">
                            No orders found
                        </h4>

                        <p class="mt-2 text-sm text-slate-500">
                            Try another lot number or date range.
                        </p>
                    </div>

                    <!-- Results table -->
                    <template v-else>
                        <OrdersTable
                            :orders="orders"
                            :selected-order-ids="selectedOrderIds"
                            @view-order="openOrderDetails"
                            @view-buyer="openCustomerDetails"
                            @alert-buyer="openAlertConfirmation"
                            @selection-change="handleOrderSelectionChange"
                            @page-selection-change="
                                handlePageSelectionChange
                            "
                        />

                        <OrdersPagination
                            :pagination="pagination"
                            :loading="loading"
                            @change="goToPage"
                        />
                    </template>
                </section>
            </template>
        </main>

        <OrderDetailsModal
            v-if="selectedDetail?.kind === 'order'"
            :key="`order-${selectedDetail.id}`"
            :order-id="selectedDetail.id"
            :affected-lot="selectedDetail.lot"
            @close="closeDetails"
            @unauthorized="handleDetailsUnauthorized"
        />

        <CustomerDetailsModal
            v-else-if="selectedDetail?.kind === 'customer'"
            :key="`customer-${selectedDetail.id}`"
            :customer-id="selectedDetail.id"
            @close="closeDetails"
            @unauthorized="handleDetailsUnauthorized"
        />

        <AlertConfirmationModal
            v-else-if="selectedDetail?.kind === 'alert'"
            :key="`alert-${selectedDetail.order.id}`"
            :order="selectedDetail.order"
            :affected-lot="selectedDetail.lot"
            @close="closeDetails"
            @unauthorized="handleDetailsUnauthorized"
        />

        <BulkAlertConfirmationModal
            v-else-if="selectedDetail?.kind === 'bulk-alert'"
            :key="
                `bulk-alert-${selectedDetail.lot}`
                + `-${selectedDetail.orders.length}`
            "
            :orders="selectedDetail.orders"
            :affected-lot="selectedDetail.lot"
            @close="closeDetails"
            @unauthorized="handleDetailsUnauthorized"
            @completed="handleBulkAlertCompleted"
        />
    </div>
</template>
