<script setup>
import { computed, onMounted, onUnmounted } from 'vue';
import { useSweetAlert } from '@/composables/useSweetAlert';

const { state, resolveAlert } = useSweetAlert();

const iconConfig = computed(() => ({
    success: {
        ring: 'bg-emerald-100 text-emerald-600 ring-8 ring-emerald-50',
        path: 'M5 13l4 4L19 7',
    },
    error: {
        ring: 'bg-red-100 text-red-600 ring-8 ring-red-50',
        path: 'M6 18L18 6M6 6l12 12',
    },
    warning: {
        ring: 'bg-amber-100 text-amber-600 ring-8 ring-amber-50',
        path: 'M12 9v4m0 4h.01M10.29 3.86l-7.5 13A2 2 0 0 0 4.5 20h15a2 2 0 0 0 1.71-3.14l-7.5-13a2 2 0 0 0-3.42 0z',
    },
    info: {
        ring: 'bg-indigo-100 text-indigo-600 ring-8 ring-indigo-50',
        path: 'M12 16v-4m0-4h.01M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0z',
    },
})[state.type] ?? {
    ring: 'bg-indigo-100 text-indigo-600 ring-8 ring-indigo-50',
    path: 'M12 16v-4m0-4h.01M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0z',
});

const confirmButtonClass = computed(() => ({
    emerald: 'bg-emerald-600 hover:bg-emerald-700 focus-visible:ring-emerald-300',
    red: 'bg-red-600 hover:bg-red-700 focus-visible:ring-red-300',
    amber: 'bg-amber-600 hover:bg-amber-700 focus-visible:ring-amber-300',
    indigo: 'bg-indigo-600 hover:bg-indigo-700 focus-visible:ring-indigo-300',
})[state.confirmVariant] ?? 'bg-indigo-600 hover:bg-indigo-700 focus-visible:ring-indigo-300');

function handleKeydown(event) {
    if (event.key === 'Escape' && state.open) {
        resolveAlert(false);
    }
}

onMounted(() => {
    document.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="state.open"
                class="fixed inset-0 z-100 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs"
                role="alertdialog"
                aria-modal="true"
                :aria-labelledby="state.title ? 'swal-title' : undefined"
                :aria-describedby="state.message ? 'swal-message' : undefined"
                @click.self="resolveAlert(false)"
            >
                <Transition
                    appear
                    enter-active-class="transition duration-200 ease-out"
                    enter-from-class="scale-90 opacity-0"
                    enter-to-class="scale-100 opacity-100"
                    leave-active-class="transition duration-150 ease-in"
                    leave-from-class="scale-100 opacity-100"
                    leave-to-class="scale-95 opacity-0"
                >
                    <div class="w-full max-w-md rounded-3xl bg-white p-6 text-center shadow-2xl ring-1 ring-slate-200/80 sm:p-7">
                        <div
                            class="mx-auto mb-5 grid size-16 place-items-center rounded-full"
                            :class="iconConfig.ring"
                            aria-hidden="true"
                        >
                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2.2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                class="size-8"
                            >
                                <path :d="iconConfig.path" />
                            </svg>
                        </div>

                        <h2 v-if="state.title" id="swal-title" class="text-xl font-bold tracking-tight text-slate-900">
                            {{ state.title }}
                        </h2>

                        <p v-if="state.message" id="swal-message" class="mt-2.5 text-sm leading-relaxed text-slate-600">
                            {{ state.message }}
                        </p>

                        <div
                            v-if="state.detail"
                            class="mt-4 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 font-mono text-lg font-bold tracking-wider text-slate-900"
                        >
                            {{ state.detail }}
                        </div>

                        <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                            <button
                                v-if="state.showCancel"
                                type="button"
                                class="min-w-28 rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-4 focus-visible:ring-slate-200"
                                @click="resolveAlert(false)"
                            >
                                {{ state.cancelText }}
                            </button>

                            <button
                                type="button"
                                class="min-w-28 rounded-xl px-6 py-2.5 text-sm font-semibold text-white shadow-xs transition focus:outline-none focus-visible:ring-4"
                                :class="confirmButtonClass"
                                @click="resolveAlert(true)"
                            >
                                {{ state.confirmText }}
                            </button>
                        </div>
                    </div>
                </Transition>
            </div>
        </Transition>
    </Teleport>
</template>
