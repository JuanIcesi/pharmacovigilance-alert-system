<script setup lang="ts">
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { isAxiosError } from 'axios';
import { useAuth } from '../composables/useAuth';

const router = useRouter();
const route = useRoute();
const { login } = useAuth();

const username = ref('');
const password = ref('');
const loading = ref(false);
const showPassword = ref(false);

const errorMessage = ref(
    route.query.session === 'unavailable'
        ? 'Unable to verify your session. Please try again.'
        : ''
);

async function handleLogin(): Promise<void> {
    if (loading.value) {
        return;
    }

    errorMessage.value = '';

    if (!username.value.trim() || !password.value) {
        errorMessage.value = 'Please complete all fields.';
        return;
    }

    loading.value = true;

    try {
        await login({
            username: username.value.trim(),
            password: password.value,
        });

        password.value = '';

        await router.replace({ name: 'orders' });
    } catch (error: unknown) {
        if (isAxiosError(error)) {
            switch (error.response?.status) {
                case 401:
                    errorMessage.value =
                        'Invalid username or password.';
                    break;

                case 422:
                    errorMessage.value =
                        'Please verify your credentials.';
                    break;

                case 419:
                    errorMessage.value =
                        'Session expired. Please try again.';
                    break;

                case 429:
                    errorMessage.value =
                        'Too many attempts. Please try again later.';
                    break;

                default:
                    errorMessage.value =
                        'Unable to connect. Please try again.';
            }
        } else {
            errorMessage.value =
                'An unexpected error occurred.';
        }
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <main
        class="flex min-h-screen flex-col items-center
        justify-center bg-slate-100 px-4 py-12"
    >
        <div class="w-full max-w-md">
            <div class="mb-8 text-center">
                <div
                    class="mx-auto mb-4 flex h-14 w-14
                    items-center justify-center rounded-xl
                    bg-[#16324F] text-xl font-bold text-white"
                >
                    LF
                </div>

                <h1
                    class="text-2xl font-bold tracking-wide
                    text-[#16324F]"
                >
                    LIFEFILE
                </h1>

                <p class="mt-1 text-sm text-slate-500">
                    Medication Safety Management
                </p>
            </div>

            <section
                class="rounded-2xl border border-slate-200
                bg-white p-8 shadow-sm"
            >
                <div class="mb-6">
                    <h2 class="text-2xl font-semibold text-slate-900">
                        Welcome back
                    </h2>

                    <p class="mt-2 text-sm text-slate-500">
                        Sign in to access Pharmacovigilance.
                    </p>
                </div>

                <form
                    class="space-y-5"
                    @submit.prevent="handleLogin"
                >
                    <div>
                        <label
                            for="username"
                            class="mb-2 block text-sm
                            font-medium text-slate-700"
                        >
                            Username
                        </label>

                        <input
                            id="username"
                            v-model="username"
                            type="text"
                            autocomplete="username"
                            placeholder="Enter your username"
                            maxlength="50"
                            required
                            :disabled="loading"
                            class="w-full rounded-lg border
                            border-slate-300 px-4 py-3
                            text-sm text-slate-900 outline-none
                            focus:border-blue-600
                            focus:ring-2 focus:ring-blue-100
                            disabled:bg-slate-100"
                        />
                    </div>

                    <div>
                        <label
                            for="password"
                            class="mb-2 block text-sm
                            font-medium text-slate-700"
                        >
                            Password
                        </label>

                        <div class="relative">
                            <input
                                id="password"
                                v-model="password"
                                :type="showPassword
                                    ? 'text'
                                    : 'password'"
                                autocomplete="current-password"
                                placeholder="Enter your password"
                                maxlength="255"
                                required
                                :disabled="loading"
                                class="w-full rounded-lg border
                                border-slate-300 px-4 py-3 pr-16
                                text-sm text-slate-900 outline-none
                                focus:border-blue-600
                                focus:ring-2 focus:ring-blue-100
                                disabled:bg-slate-100"
                            />

                            <button
                                type="button"
                                :aria-pressed="showPassword"
                                class="absolute right-4 top-1/2
                                -translate-y-1/2 text-xs
                                font-medium text-slate-500
                                hover:text-slate-900"
                                @click="showPassword = !showPassword"
                            >
                                {{ showPassword ? 'Hide' : 'Show' }}
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="errorMessage"
                        role="alert"
                        class="rounded-lg border border-red-200
                        bg-red-50 p-3 text-sm text-red-700"
                    >
                        {{ errorMessage }}
                    </div>

                    <button
                        type="submit"
                        :disabled="loading"
                        class="w-full rounded-lg bg-[#16324F]
                        px-4 py-3 text-sm font-semibold
                        text-white transition-colors
                        hover:bg-[#244B70]
                        disabled:cursor-not-allowed
                        disabled:opacity-60"
                    >
                        {{ loading ? 'Signing in...' : 'Sign in' }}
                    </button>
                </form>

                <div
                    class="mt-6 border-t border-slate-200
                    pt-5 text-center"
                >
                    <p class="text-xs text-slate-500">
                        Authorized personnel only
                    </p>
                </div>
            </section>

            <footer class="mt-6 text-center text-xs text-slate-500">
                Pharmacovigilance Alert System
            </footer>
        </div>
    </main>
</template>