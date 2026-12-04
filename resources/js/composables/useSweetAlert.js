import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';

const state = reactive({
    open: false,
    type: 'success',
    title: '',
    message: '',
    detail: '',
    confirmText: 'OK',
    cancelText: 'Batal',
    showCancel: false,
    confirmVariant: 'indigo',
});

let pendingResolve = null;
let lastVisitOnly = [];
let lastFlashKey = '';
let lastFlashAt = 0;
let startListenerRegistered = false;

function ensureStartListener() {
    if (startListenerRegistered || typeof window === 'undefined') return;

    startListenerRegistered = true;
    router.on('start', (event) => {
        const only = event?.detail?.visit?.only;
        lastVisitOnly = Array.isArray(only) ? only : [];
    });
}

ensureStartListener();

function openModal(options) {
    if (pendingResolve) {
        pendingResolve(false);
        pendingResolve = null;
    }

    state.type = options.type ?? 'info';
    state.title = options.title ?? '';
    state.message = options.message ?? '';
    state.detail = options.detail ?? '';
    state.confirmText = options.confirmText ?? 'OK';
    state.cancelText = options.cancelText ?? 'Batal';
    state.showCancel = Boolean(options.showCancel);
    state.confirmVariant = options.confirmVariant ?? (
        state.type === 'error'
            ? 'red'
            : state.type === 'success'
                ? 'emerald'
                : state.type === 'warning'
                    ? 'amber'
                    : 'indigo'
    );
    state.open = true;

    return new Promise((resolve) => {
        pendingResolve = resolve;
    });
}

function resolveAlert(confirmed) {
    state.open = false;

    if (pendingResolve) {
        const resolver = pendingResolve;
        pendingResolve = null;
        resolver(Boolean(confirmed));
    }
}

export function useSweetAlert() {
    ensureStartListener();

    function showAlert(options) {
        return openModal({ showCancel: false, ...options });
    }

    function showSuccess(message, title = 'Berhasil!', options = {}) {
        return openModal({
            type: 'success',
            title,
            message,
            confirmText: 'Mengerti',
            confirmVariant: 'emerald',
            showCancel: false,
            ...options,
        });
    }

    function showError(message, title = 'Terjadi Kesalahan', options = {}) {
        return openModal({
            type: 'error',
            title,
            message,
            confirmText: 'Tutup',
            confirmVariant: 'red',
            showCancel: false,
            ...options,
        });
    }

    function showWarning(message, title = 'Perhatian', options = {}) {
        return openModal({
            type: 'warning',
            title,
            message,
            confirmText: 'Mengerti',
            confirmVariant: 'amber',
            showCancel: false,
            ...options,
        });
    }

    function confirmAction(options) {
        return openModal({
            type: 'warning',
            confirmText: 'Ya, Lanjutkan',
            cancelText: 'Batal',
            confirmVariant: 'indigo',
            showCancel: true,
            ...options,
        });
    }

    function isPartialWithout(propName) {
        return lastVisitOnly.length > 0 && !lastVisitOnly.includes(propName);
    }

    function notifySuccessOnce(message, title = 'Berhasil!', options = {}) {
        if (!message) return null;

        const key = `${title}|${message}|${options.detail ?? ''}`;
        const now = Date.now();

        if (key === lastFlashKey && now - lastFlashAt < 500) {
            return null;
        }

        lastFlashKey = key;
        lastFlashAt = now;

        return showSuccess(message, title, options);
    }

    return {
        state,
        showAlert,
        showSuccess,
        showError,
        showWarning,
        confirmAction,
        resolveAlert,
        isPartialWithout,
        notifySuccessOnce,
    };
}
