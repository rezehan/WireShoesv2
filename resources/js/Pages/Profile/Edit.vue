<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import Navbar from '@/Components/Navbar.vue';
import ChatbotWidget from '@/Components/ChatbotWidget.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);

const initials = computed(() => {
    const name = (user.value?.name ?? '').trim();
    if (!name) return 'WS';

    const parts = name.split(/\s+/).slice(0, 2);
    return parts.map((part) => part[0]?.toUpperCase() ?? '').join('') || 'WS';
});

const roleLabel = computed(() => ({
    admin: 'Admin',
    kasir: 'Kasir',
    teknisi: 'Teknisi',
    kurir: 'Kurir',
    pelanggan: 'Pelanggan',
}[user.value?.role] ?? 'Akun'));

const workspaceLink = computed(() => {
    switch (user.value?.role) {
        case 'admin':
        case 'kasir':
            return { href: route('dashboard'), label: 'Kembali ke Dashboard' };
        case 'teknisi':
            return { href: route('staff.teknisi'), label: 'Kembali ke Kerja Teknisi' };
        case 'kurir':
            return { href: route('staff.kurir'), label: 'Kembali ke Tugas Kurir' };
        default:
            return { href: route('orders.mine'), label: 'Pesanan Saya' };
    }
});
</script>

<template>
    <div class="min-h-screen bg-slate-50">

        <Head title="Profil" />

        <Navbar />

        <main class="mx-auto max-w-6xl px-4 pb-16 pt-28 sm:px-6 sm:pt-36">
            <div class="grid items-start gap-6 lg:grid-cols-12">
                <aside class="lg:sticky lg:top-28 lg:col-span-4">
                    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                        <div class="h-1.5 bg-gradient-to-r from-red-700 to-red-900" />

                        <div class="p-6">
                            <div class="flex items-center gap-4">
                                <div
                                    class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-red-50 text-lg font-bold text-red-700 ring-1 ring-red-100"
                                    aria-hidden="true"
                                >
                                    {{ initials }}
                                </div>

                                <div class="min-w-0">
                                    <h1 class="truncate text-lg font-bold tracking-tight text-slate-900 sm:text-xl">
                                        {{ user?.name }}
                                    </h1>
                                    <p class="truncate text-sm text-slate-500">
                                        {{ user?.email }}
                                    </p>
                                </div>
                            </div>

                            <div class="mt-4 flex flex-wrap items-center gap-2">
                                <span
                                    class="rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700"
                                >
                                    {{ roleLabel }}
                                </span>

                                <span
                                    v-if="user?.email_verified_at"
                                    class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700"
                                >
                                    Email terverifikasi
                                </span>

                                <Link
                                    v-else
                                    :href="route('verification.notice')"
                                    class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-800 transition hover:bg-amber-100"
                                >
                                    Email belum terverifikasi
                                </Link>
                            </div>

                            <nav
                                aria-label="Bagian profil"
                                class="mt-5 hidden space-y-1 border-t border-slate-100 pt-4 text-sm font-medium lg:block"
                            >
                                <a
                                    href="#informasi-profil"
                                    class="block rounded-xl px-3 py-2 text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                >
                                    Informasi Profil
                                </a>
                                <a
                                    href="#ubah-password"
                                    class="block rounded-xl px-3 py-2 text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                >
                                    Ubah Password
                                </a>
                                <a
                                    href="#hapus-akun"
                                    class="block rounded-xl px-3 py-2 text-slate-600 transition hover:bg-red-50 hover:text-red-700"
                                >
                                    Hapus Akun
                                </a>
                            </nav>

                            <div class="mt-5 border-t border-slate-100 pt-4">
                                <Link
                                    :href="workspaceLink.href"
                                    class="inline-flex w-full items-center justify-center rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-red-200 hover:bg-red-50 hover:text-red-700"
                                >
                                    {{ workspaceLink.label }}
                                </Link>
                            </div>
                        </div>
                    </div>
                </aside>

                <div class="space-y-6 lg:col-span-8">
                    <section
                        id="informasi-profil"
                        class="scroll-mt-32 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-7"
                    >
                        <UpdateProfileInformationForm :must-verify-email="mustVerifyEmail" :status="status" />
                    </section>

                    <section
                        id="ubah-password"
                        class="scroll-mt-32 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-7"
                    >
                        <UpdatePasswordForm />
                    </section>

                    <section
                        id="hapus-akun"
                        class="scroll-mt-32 rounded-2xl border border-red-200 bg-white p-6 shadow-sm sm:p-7"
                    >
                        <DeleteUserForm />
                    </section>
                </div>
            </div>
        </main>

        <ChatbotWidget v-if="user?.role === 'pelanggan'" />
    </div>
</template>
