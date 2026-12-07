<script setup>
import { computed } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import BaseAlert from '@/Components/ui/BaseAlert.vue';
import BaseButton from '@/Components/ui/BaseButton.vue';
import BaseInput from '@/Components/ui/BaseInput.vue';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);

const form = useForm({
    name: user.value.name,
    email: user.value.email,
    current_password: '',
});

const emailChanged = computed(() => (
    form.email.trim().toLowerCase() !== (user.value?.email ?? '').toLowerCase()
));
</script>

<template>
    <div class="flex h-full flex-col">
        <header class="flex items-start gap-3.5 border-b border-slate-100 pb-5">
            <div class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-700">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                </svg>
            </div>

            <div>
                <h2 class="text-lg font-semibold text-slate-900">
                    Informasi Profil
                </h2>

                <p class="mt-0.5 text-sm text-slate-600">
                    Perbarui nama tampilan dan alamat email akun Anda.
                </p>
            </div>
        </header>

        <form
            class="mt-6 flex flex-1 flex-col gap-5"
            @submit.prevent="form.patch(route('profile.update'), { preserveScroll: true, onFinish: () => form.reset('current_password') })"
        >
            <BaseAlert v-if="form.errors.firebase">{{ form.errors.firebase }}</BaseAlert>

            <BaseAlert v-if="status === 'email-change-requested'" variant="success">
                Tautan verifikasi sudah dikirim. Buka tautan di alamat email yang baru, lalu masuk kembali dengan alamat tersebut.
            </BaseAlert>

            <BaseInput
                v-model="form.name"
                label="Nama"
                name="name"
                type="text"
                autocomplete="name"
                required
                :error="form.errors.name"
            />

            <BaseInput
                v-model="form.email"
                label="Email"
                name="email"
                type="email"
                autocomplete="username"
                required
                :error="form.errors.email"
            />

            <BaseInput
                v-if="emailChanged"
                v-model="form.current_password"
                label="Password sekarang"
                name="email-change-password"
                type="password"
                autocomplete="current-password"
                placeholder="Masukkan password sekarang"
                hint="Masukkan password sekarang untuk mengonfirmasi perubahan email."
                required
                :error="form.errors.current_password"
            />

            <div
                v-if="mustVerifyEmail && user.email_verified_at === null"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"
            >
                <p>
                    Email Anda belum terverifikasi.
                    <Link
                        :href="route('verification.notice')"
                        class="font-semibold text-red-700 underline hover:text-red-800 focus:outline-none"
                    >
                        Buka halaman verifikasi email.
                    </Link>
                </p>
            </div>

            <div class="mt-auto flex flex-wrap items-center gap-4 pt-2">
                <BaseButton type="submit" :loading="form.processing">
                    {{ form.processing ? 'Menyimpan…' : 'Simpan perubahan' }}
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
                        Tersimpan.
                    </p>
                </Transition>
            </div>
        </form>
    </div>
</template>
