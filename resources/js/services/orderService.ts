import api from './api';

import type {
    Customer,
    OrderDetail,
    OrderSearchFilters,
    OrderSearchResponse,
    ResourceResponse,
} from '../types/order';

export const orderService = {
    async search(
        filters: OrderSearchFilters
    ): Promise<OrderSearchResponse> {
        const response = await api.get<OrderSearchResponse>(
            '/api/orders',
            {
                params: filters,
            }
        );

        return response.data;
    },

    async getOrder(
        orderId: number
    ): Promise<OrderDetail> {
        const response = await api.get<
            ResourceResponse<OrderDetail>
        >(`/api/orders/${orderId}`);

        return response.data.data;
    },

    async getCustomer(
        customerId: number
    ): Promise<Customer> {
        const response = await api.get<
            ResourceResponse<Customer>
        >(`/api/customers/${customerId}`);

        return response.data.data;
    },
};