import api from './api';

import type {
    SendAlertRequest,
    SendAlertResponse,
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
};
