import { computed, ref, shallowReactive } from 'vue';

import type { OrderSearchResult } from '../types/order';

const maximumSelection = 50;

export function useOrderSelection() {
    const selectedOrdersById = shallowReactive(
        new Map<number, OrderSearchResult>()
    );

    const selectionError = ref('');

    const selectedOrders = computed<OrderSearchResult[]>(
        () => Array.from(selectedOrdersById.values())
    );

    const selectedOrderIds = computed<number[]>(
        () => Array.from(selectedOrdersById.keys())
    );

    const selectedCount = computed(
        () => selectedOrdersById.size
    );

    const selectedCustomerCount = computed(() => {
        return new Set(
            selectedOrders.value.map(
                (order) => order.customer.id
            )
        ).size;
    });

    function isSelected(orderId: number): boolean {
        return selectedOrdersById.has(orderId);
    }

    function selectOrder(order: OrderSearchResult): boolean {
        selectionError.value = '';

        if (isSelected(order.id)) {
            return true;
        }

        if (selectedOrdersById.size >= maximumSelection) {
            selectionError.value =
                `You can select a maximum of ${maximumSelection} orders.`;

            return false;
        }

        selectedOrdersById.set(order.id, order);

        return true;
    }

    function deselectOrder(orderId: number): void {
        selectedOrdersById.delete(orderId);
        selectionError.value = '';
    }

    function setOrderSelected(
        order: OrderSearchResult,
        selected: boolean
    ): boolean {
        if (selected) {
            return selectOrder(order);
        }

        deselectOrder(order.id);

        return true;
    }

    function selectPage(pageOrders: OrderSearchResult[]): boolean {
        selectionError.value = '';

        const newOrders = pageOrders.filter(
            (order) => !isSelected(order.id)
        );

        if (
            selectedOrdersById.size + newOrders.length
            > maximumSelection
        ) {
            selectionError.value =
                `Selecting this page would exceed the ${maximumSelection}`
                + ' order limit. Clear part of the selection and try again.';

            return false;
        }

        newOrders.forEach((order) => {
            selectedOrdersById.set(order.id, order);
        });

        return true;
    }

    function deselectPage(pageOrders: OrderSearchResult[]): void {
        pageOrders.forEach((order) => {
            selectedOrdersById.delete(order.id);
        });

        selectionError.value = '';
    }

    function setPageSelected(
        pageOrders: OrderSearchResult[],
        selected: boolean
    ): boolean {
        if (selected) {
            return selectPage(pageOrders);
        }

        deselectPage(pageOrders);

        return true;
    }

    function removeOrders(orderIds: number[]): void {
        orderIds.forEach((orderId) => {
            selectedOrdersById.delete(orderId);
        });

        selectionError.value = '';
    }

    function clearSelection(): void {
        selectedOrdersById.clear();
        selectionError.value = '';
    }

    return {
        selectedOrders,
        selectedOrderIds,
        selectedCount,
        selectedCustomerCount,
        selectionError,
        maximumSelection,
        isSelected,
        selectOrder,
        deselectOrder,
        setOrderSelected,
        selectPage,
        deselectPage,
        setPageSelected,
        removeOrders,
        clearSelection,
    };
}
