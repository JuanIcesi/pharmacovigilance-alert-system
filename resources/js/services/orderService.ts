import api from './api';

import type {
    AppliedFilters,
    Customer,
    OrderDetail,
    OrderSearchFilters,
    OrderSearchResponse,
    ResourceResponse,
} from '../types/order';

export interface CsvExportResult {
    blob: Blob;
    filename: string;
}

function headerValue(value: unknown): string | null {
    return typeof value === 'string' ? value : null;
}

function safeDownloadFilename(filename: string): string {
    const basename = filename.split(/[\\/]/).pop() ?? '';
    const sanitized = basename
        .replace(/[^A-Za-z0-9._-]+/g, '-')
        .replace(/^\.+/, '')
        .trim();

    if (!sanitized) {
        return 'affected-orders.csv';
    }

    return sanitized.toLowerCase().endsWith('.csv')
        ? sanitized
        : `${sanitized}.csv`;
}

function filenameFromDisposition(
    contentDisposition: string | null
): string | null {
    if (!contentDisposition) {
        return null;
    }

    const encodedFilename = contentDisposition.match(
        /filename\*=UTF-8''([^;]+)/i
    )?.[1];

    if (encodedFilename) {
        try {
            return decodeURIComponent(encodedFilename.trim());
        } catch {
            return null;
        }
    }

    const quotedFilename = contentDisposition.match(
        /filename="([^"]+)"/i
    )?.[1];

    if (quotedFilename) {
        return quotedFilename;
    }

    return contentDisposition.match(/filename=([^;]+)/i)?.[1]?.trim()
        ?? null;
}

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

    async exportCsv(
        filters: AppliedFilters
    ): Promise<CsvExportResult> {
        const response = await api.get<Blob>(
            '/api/orders/export',
            {
                params: {
                    lot: filters.lot,
                    start_date: filters.start_date,
                    end_date: filters.end_date,
                },
                responseType: 'blob',
                timeout: 60000,
            }
        );

        if (!(response.data instanceof Blob)) {
            throw new Error('INVALID_CSV_RESPONSE');
        }

        const contentType = headerValue(
            response.headers['content-type']
        )?.toLowerCase() ?? response.data.type.toLowerCase();

        if (
            !(
                contentType.startsWith('text/csv')
                || contentType.startsWith('application/csv')
            )
        ) {
            throw new Error('INVALID_CSV_RESPONSE');
        }

        const dispositionFilename = filenameFromDisposition(
            headerValue(response.headers['content-disposition'])
        );

        const fallbackFilename = safeDownloadFilename(
            `affected-orders-${filters.lot}.csv`
        );

        return {
            blob: response.data,
            filename: dispositionFilename
                ? safeDownloadFilename(dispositionFilename)
                : fallbackFilename,
        };
    },
};
