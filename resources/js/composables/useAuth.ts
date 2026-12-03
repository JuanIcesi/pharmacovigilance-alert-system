import { ref, readonly } from 'vue';
import { isAxiosError } from 'axios';
import { authService } from '../services/authService';

import type {
    User,
    LoginCredentials,
} from '../types/auth';

const user = ref<User | null>(null);

async function login(
    credentials: LoginCredentials
): Promise<void> {
    const response = await authService.login(credentials);

    user.value = response.user;
}

async function fetchUser(): Promise<void> {
    try {
        const response = await authService.getUser();

        user.value = response.user;
    } catch (error: unknown) {
        user.value = null;

        if (
            isAxiosError(error) &&
            error.response?.status === 401
        ) {
            return;
        }

        throw error;
    }
}

async function logout(): Promise<void> {
    try {
        await authService.logout();
    } catch (error: unknown) {
        if (
            !isAxiosError(error) ||
            error.response?.status !== 401
        ) {
            throw error;
        }
    }

    user.value = null;
}

export function useAuth() {
    return {
        user: readonly(user),
        login,
        fetchUser,
        logout,
    };
}