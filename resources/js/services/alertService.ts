import api from './api';

import type {
    SendAlertRequest,
    SendAlertResponse,
    SendBulkAlertRequest,
    SendBulkAlertResponse,
} from '../types/alert';

export const alertService = {
    async send(
        payload: SendAlertRequest
    ): Promise<SendAlertResponse> {
        await api.get('/sanctum/csrf-cookie');

        const response = await api.post<SendAlertResponse>(
            '/api/alerts/send',
            payload
        );

        return response.data;
    },

    async sendBulk(
        payload: SendBulkAlertRequest
    ): Promise<SendBulkAlertResponse> {
        await api.get('/sanctum/csrf-cookie');

        const response = await api.post<SendBulkAlertResponse>(
            '/api/alerts/bulk',
            payload,
            {
                timeout: 120000,
            }
        );

        return response.data;
    },
};
