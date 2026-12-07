<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import BaseAlert from '@/Components/ui/BaseAlert.vue';
import BaseButton from '@/Components/ui/BaseButton.vue';
import BaseInput from '@/Components/ui/BaseInput.vue';

const passwordInput = ref(null);
const currentPasswordInput = ref(null);

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const updatePassword = () => {
    form.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: () => {
            if (form.errors.password) {
                form.reset('password', 'password_confirmation');
                passwordInput.value?.focus();
            }
            if (form.errors.current_password) {
                form.reset('current_password');
                currentPasswordInput.value?.focus();
            }
        },
    });
};
</script>

<template>
    <div class="flex h-full flex-col">
        <header class="flex items-start gap-3.5 border-b border-slate-100 pb-5">
            <div class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-700">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                </svg>
            </div>

            <div>
                <h2 class="text-lg font-semibold text-slate-900">
                    Ubah Password
                </h2>

                <p class="mt-0.5 text-sm text-slate-600">
                    Gunakan password minimal 8 karakter yang sulit ditebak.
                </p>
            </div>
        </header>

        <form class="mt-6 flex flex-1 flex-col gap-5" @submit.prevent="updatePassword">
            <BaseAlert v-if="form.errors.firebase">{{ form.errors.firebase }}</BaseAlert>

            <BaseInput
                ref="currentPasswordInput"
                v-model="form.current_password"
                label="Password sekarang"
                name="current_password"
                type="password"
                autocomplete="current-password"
                placeholder="Masukkan password saat ini"
                :error="form.errors.current_password"
            />

            <BaseInput
                ref="passwordInput"
                v-model="form.password"
                label="Password baru"
                name="password"
                type="password"
                autocomplete="new-password"
                placeholder="Minimal 8 karakter"
                :error="form.errors.password"
            />

            <BaseInput
                v-model="form.password_confirmation"
                label="Konfirmasi password"
                name="password_confirmation"
                type="password"
                autocomplete="new-password"
                placeholder="Ulangi password baru"
                :error="form.errors.password_confirmation"
            />

            <div class="mt-auto flex flex-wrap items-center gap-4 pt-2">
                <BaseButton type="submit" :loading="form.processing">
                    {{ form.processing ? 'Menyimpan…' : 'Ubah password' }}
                </BaseButton>

                <Transition
                    enter-active-class="transition ease-in-out duration-200"
                    enter-from-class="opacity-0"
                    leave-active-class="transition ease-in-out duration-200"
                    leave-to-class="opacity-0"
                >
                    <p
                        v-if="form.recentlySuccessful"
                        class="text-sm font-semibold text-emerald-700"
                    >
                        Password diperbarui.
                    </p>
                </Transition>
            </div>
        </form>
    </div>
</template>
