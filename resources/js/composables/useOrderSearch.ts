import { ref } from 'vue';
import { isAxiosError } from 'axios';
import { orderService } from '../services/orderService';

import type {
    AppliedFilters,
    OrderSearchFilters,
    OrderSearchResult,
    PaginationMeta,
} from '../types/order';

export function useOrderSearch() {
    const orders = ref<OrderSearchResult[]>([]);

    const pagination = ref<PaginationMeta | null>(null);

    const appliedFilters = ref<AppliedFilters | null>(null);

    const loading = ref(false);

    const hasSearched = ref(false);

    const errorMessage = ref('');

    const errorStatus = ref<number | null>(null);

    async function search(
        filters: OrderSearchFilters
    ): Promise<void> {
        if (loading.value) {
            return;
        }

        loading.value = true;
        errorMessage.value = '';
        errorStatus.value = null;
        hasSearched.value = true;

        orders.value = [];
        pagination.value = null;
        appliedFilters.value = null;

        try {
            const response = await orderService.search({
                ...filters,
                page: filters.page ?? 1,
                per_page: filters.per_page ?? 10,
            });

            orders.value = response.data;

            pagination.value = response.meta;

            appliedFilters.value = response.filters;
        } catch (error: unknown) {
            if (isAxiosError(error)) {
                const status = error.response?.status;

                errorStatus.value = status ?? null;

                switch (status) {
                    case 401:
                        errorMessage.value =
                            'Your session has expired. Please sign in again.';
                        break;

                    case 422:
                        errorMessage.value =
                            'Please verify your search criteria.';
                        break;

                    case 429:
                        errorMessage.value =
                            'Too many requests. Please try again later.';
                        break;

                    default:
                        errorMessage.value =
                            'Unable to retrieve orders. Please try again.';
                }
            } else {
                errorMessage.value =
                    'An unexpected error occurred.';
            }
        } finally {
            loading.value = false;
        }
    }

    async function goToPage(page: number): Promise<void> {
        if (
            !appliedFilters.value ||
            !pagination.value ||
            loading.value ||
            page < 1 ||
            page > pagination.value.last_page ||
            page === pagination.value.current_page
        ) {
            return;
        }

        await search({
            ...appliedFilters.value,
            page,
            per_page: pagination.value.per_page,
        });
    }

    function reset(): void {
        if (loading.value) {
            return;
        }

        orders.value = [];
        pagination.value = null;
        appliedFilters.value = null;
        errorMessage.value = '';
        errorStatus.value = null;
        hasSearched.value = false;
    }

    return {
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
    };
}