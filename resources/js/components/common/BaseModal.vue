<script setup lang="ts">
import { ref, onMounted } from 'vue';

defineProps<{
    title: string;
}>();

const emit = defineEmits<{
    (event: 'close'): void;
}>();

const dialog = ref<HTMLDialogElement | null>(null);

onMounted(() => {
    dialog.value?.showModal();
});

function closeModal(): void {
    dialog.value?.close();
}
</script>

<template>
    <dialog
        ref="dialog"
        aria-labelledby="modal-title"
        class="m-auto max-h-[90vh] w-11/12 max-w-2xl
        overflow-y-auto rounded-2xl bg-white
        text-slate-900 shadow-xl backdrop:bg-slate-900/50"
        @close="emit('close')"
    >
        <header
            class="flex items-center justify-between gap-4
            border-b border-slate-200 px-6 py-5"
        >
            <h2
                id="modal-title"
                class="text-xl font-semibold"
            >
                {{ title }}
            </h2>

            <button
                type="button"
                aria-label="Close dialog"
                class="rounded-lg px-3 py-1 text-2xl
                text-slate-500 hover:bg-slate-100
                hover:text-slate-900"
                @click="closeModal"
            >
                &times;
            </button>
        </header>

        <div class="p-6">
            <slot />
        </div>

        <footer
            class="flex justify-end border-t
            border-slate-200 px-6 py-4"
        >
            <button
                type="button"
                class="rounded-lg bg-[#16324F]
                px-5 py-2.5 text-sm font-medium
                text-white hover:bg-[#244B70]"
                @click="closeModal"
            >
                Close
            </button>
        </footer>
    </dialog>
</template>