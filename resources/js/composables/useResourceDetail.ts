import {
    shallowRef,
    ref,
    onMounted,
    onBeforeUnmount,
} from 'vue';

import { isAxiosError } from 'axios';

export function useResourceDetail<T>(
    fetchResource: () => Promise<T>,
    onUnauthorized: () => void
) {
    const data = shallowRef<T | null>(null);

    const loading = ref(true);
    const errorMessage = ref('');

    let active = true;
    let requesting = false;

    async function load(): Promise<void> {
        if (!active || requesting) {
            return;
        }

        requesting = true;
        loading.value = true;
        errorMessage.value = '';
        data.value = null;

        try {
            const result = await fetchResource();

            if (active) {
                data.value = result;
            }
        } catch (error: unknown) {
            if (!active) {
                return;
            }

            if (isAxiosError(error)) {
                switch (error.response?.status) {
                    case 401:
                        onUnauthorized();
                        break;

                    case 404:
                        errorMessage.value =
                            'The requested record was not found.';
                        break;

                    default:
                        errorMessage.value =
                            'Unable to retrieve details. Please try again.';
                }
            } else {
                errorMessage.value =
                    'An unexpected error occurred.';
            }
        } finally {
            requesting = false;

            if (active) {
                loading.value = false;
            }
        }
    }

    onMounted(() => {
        void load();
    });

    onBeforeUnmount(() => {
        active = false;
    });

    return {
        data,
        loading,
        errorMessage,
        load,
    };
}