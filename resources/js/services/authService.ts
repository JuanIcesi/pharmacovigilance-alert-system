import api from './api';

import type {
    LoginCredentials,
    LoginResponse,
    UserResponse,
    LogoutResponse,
} from '../types/auth';

export const authService = {
    async login(
        credentials: LoginCredentials
    ): Promise<LoginResponse> {
        await api.get('/sanctum/csrf-cookie');

        const response = await api.post<LoginResponse>(
            '/api/login',
            credentials
        );

        return response.data;
    },

    async getUser(): Promise<UserResponse> {
        const response = await api.get<UserResponse>(
            '/api/user'
        );

        return response.data;
    },

    async logout(): Promise<LogoutResponse> {
        await api.get('/sanctum/csrf-cookie');

        const response = await api.post<LogoutResponse>(
            '/api/logout'
        );

        return response.data;
    },
};