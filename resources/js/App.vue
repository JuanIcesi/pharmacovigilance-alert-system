<script setup lang="ts">
const appName: string = 'Pharmacovigilance Alert System';
</script>

<template>
    <main class="min-h-screen bg-slate-100 flex items-center justify-center">
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-10 text-center">
            <p class="text-sm font-semibold text-blue-600 mb-3">
                LIFEFILE
            </p>

            <h1 class="text-3xl font-bold text-slate-900">
                {{ appName }}
            </h1>

            <p class="mt-3 text-slate-500">
                Development environment successfully configured.
            </p>

            <p class="mt-6 text-sm text-green-600 font-medium">
                Laravel + Vue 3 + TypeScript + Tailwind CSS
            </p>
        </div>
    </main>
</template>