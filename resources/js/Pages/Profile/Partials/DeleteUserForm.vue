<script setup>
import { nextTick, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';
import BaseInput from '@/Components/ui/BaseInput.vue';

const confirmingUserDeletion = ref(false);
const passwordInput = ref(null);

const form = useForm({
    current_password: '',
});

const confirmUserDeletion = () => {
    form.clearErrors();
    confirmingUserDeletion.value = true;

    nextTick(() => passwordInput.value?.focus());
};

const deleteUser = () => {
    if (form.processing) return;

    form.delete(route('profile.destroy'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: () => passwordInput.value?.focus(),
        onFinish: () => form.reset(),
    });
};

const closeModal = () => {
    if (form.processing) return;

    confirmingUserDeletion.value = false;

    form.clearErrors();
    form.reset();
};
</script>

<template>
    <div>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-3.5">
                <div class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-700">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                    </svg>
                </div>

                <div>
                    <h2 class="text-lg font-semibold text-red-900">
                        Hapus Akun
                    </h2>

                    <p class="mt-0.5 text-sm text-slate-600">
                        Akun login akan dihapus secara permanen, sedangkan riwayat transaksi toko tetap tersimpan.
                    </p>
                </div>
            </div>

            <button
                type="button"
                class="shrink-0 self-start rounded-xl border border-red-300 bg-white px-5 py-2.5 text-sm font-semibold text-red-700 shadow-xs transition hover:bg-red-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 sm:self-center"
                @click="confirmUserDeletion"
            >
                Hapus akun
            </button>
        </div>

        <Modal
            :show="confirmingUserDeletion"
            max-width="md"
            :closeable="!form.processing"
            @close="closeModal"
        >
            <div class="p-6">
                <h2 class="text-lg font-semibold text-slate-900">
                    Yakin ingin menghapus akun Anda?
                </h2>

                <p class="mt-2 text-sm text-slate-600">
                    Masukkan password akun Anda untuk mengonfirmasi penghapusan akun secara permanen.
                </p>

                <div class="mt-5">
                    <BaseInput
                        ref="passwordInput"
                        v-model="form.current_password"
                        label="Password sekarang"
                        name="delete_account_password"
                        type="password"
                        placeholder="Masukkan password akun Anda"
                        autocomplete="current-password"
                        :error="form.errors.current_password || form.errors.firebase"
                        @keyup.enter="deleteUser"
                    />
                </div>

                <div class="mt-6 flex justify-end gap-3">
                    <button
                        type="button"
                        :disabled="form.processing"
                        class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
                        @click="closeModal"
                    >
                        Batal
                    </button>

                    <button
                        type="button"
                        :disabled="form.processing"
                        class="rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white transition hover:bg-red-800 disabled:opacity-50"
                        @click="deleteUser"
                    >
                        {{ form.processing ? 'Menghapus…' : 'Ya, hapus akun' }}
                    </button>
                </div>
            </div>
        </Modal>
    </div>
</template>
