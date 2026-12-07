<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import logo from '@/assets/WIRESHOES.png';

const page = usePage();
const user = computed(() => page.props.auth?.user);
const mobileMenuOpen = ref(false);

function toggleMenu() {
    mobileMenuOpen.value = !mobileMenuOpen.value;
}

function closeMenu() {
    mobileMenuOpen.value = false;
}

function handleKeydown(event) {
    if (event.key === 'Escape' && mobileMenuOpen.value) {
        closeMenu();
    }
}

watch(() => page.url, () => {
    closeMenu();
});

onMounted(() => {
    document.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div>
        <div
            v-if="mobileMenuOpen"
            class="fixed inset-0 z-40 bg-slate-900/25 sm:hidden"
            aria-hidden="true"
            @click="closeMenu"
        />

        <div class="fixed top-4 left-1/2 z-50 w-[calc(100%-1.5rem)] max-w-4xl -translate-x-1/2 sm:top-6">
            <nav id="navbar"
                class="navbar rounded-full border border-[#FF8787] bg-white px-4 py-2.5 shadow-sm sm:px-8 sm:py-4">
                <div class="flex w-full items-center justify-between gap-2">
                    <Link href="/" class="shrink-0" @click="closeMenu">
                        <img :src="logo" alt="WireShoes" class="w-24 sm:w-32" />
                    </Link>

                    <ul v-if="user"
                        class="hidden items-center justify-end gap-4 text-sm font-semibold text-slate-500 sm:flex">
                        <li v-if="['admin', 'kasir'].includes(user.role)">
                            <Link :href="route('dashboard')" class="transition hover:text-red-700"
                                :class="{ 'text-red-700': route().current('dashboard') }">
                                Dashboard
                            </Link>
                        </li>

                        <li v-if="user.role === 'teknisi'">
                            <Link :href="route('staff.teknisi')" class="transition hover:text-red-700"
                                :class="{ 'text-red-700': route().current('staff.teknisi') }">
                                Kerja Teknisi
                            </Link>
                        </li>

                        <li v-if="user.role === 'kurir'">
                            <Link :href="route('staff.kurir')" class="transition hover:text-red-700"
                                :class="{ 'text-red-700': route().current('staff.kurir') }">
                                Tugas Kurir
                            </Link>
                        </li>

                        <li v-if="user.role === 'pelanggan'">
                            <Link :href="route('swapsole.preview')" class="transition hover:text-red-700"
                                :class="{ 'text-red-700': route().current('swapsole.preview') }">
                                Preview Sole
                            </Link>
                        </li>

                        <li v-if="user.role === 'pelanggan'">
                            <Link :href="route('services.index')" class="transition hover:text-red-700"
                                :class="{ 'text-red-700': route().current('services.*') }">
                                Layanan
                            </Link>
                        </li>

                        <li v-if="user.role === 'pelanggan'">
                            <Link :href="route('orders.mine')" class="transition hover:text-red-700"
                                :class="{ 'text-red-700': route().current('orders.mine') }">
                                Pesanan Saya
                            </Link>
                        </li>

                        <li>
                            <Link :href="route('profile.edit')" class="transition hover:text-red-700"
                                :class="{ 'text-red-700': route().current('profile.*') }">
                                Profil
                            </Link>
                        </li>

                        <li>
                            <Link :href="route('logout')" method="post" as="button"
                                class="rounded-lg bg-red-700 px-6 py-2.5 text-white transition hover:bg-red-800 focus-visible:ring-4 focus-visible:ring-red-300">
                                Keluar
                            </Link>
                        </li>
                    </ul>

                    <ul v-else class="hidden items-center gap-4 text-sm font-semibold text-slate-500 sm:flex">
                        <li>
                            <Link :href="route('swapsole.preview')" class="transition hover:text-red-700"
                                :class="{ 'text-red-700': route().current('swapsole.preview') }">
                                Preview Sole
                            </Link>
                        </li>
                        <li>
                            <Link :href="route('login')" class="transition hover:text-red-700"
                                :class="{ 'text-red-700': route().current('login') }">
                                Masuk
                            </Link>
                        </li>
                        <li>
                            <Link :href="route('register')" class="transition hover:text-red-700"
                                :class="{ 'text-red-700': route().current('register') }">
                                Daftar &amp; Pesan
                            </Link>
                        </li>
                    </ul>

                    <button
                        type="button"
                        class="inline-flex items-center justify-center rounded-full p-2 text-slate-600 transition hover:bg-red-50 hover:text-red-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-400 sm:hidden"
                        :aria-expanded="mobileMenuOpen"
                        aria-controls="mobile-customer-menu"
                        :aria-label="mobileMenuOpen ? 'Tutup menu navigasi' : 'Buka menu navigasi'"
                        @click="toggleMenu"
                    >
                        <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                v-if="!mobileMenuOpen"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M4 6h16M4 12h16M4 18h16"
                            />
                            <path
                                v-else
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M6 18L18 6M6 6l12 12"
                            />
                        </svg>
                    </button>
                </div>
            </nav>

            <Transition
                enter-active-class="transition ease-out duration-200"
                enter-from-class="opacity-0 -translate-y-2 scale-95"
                enter-to-class="opacity-100 translate-y-0 scale-100"
                leave-active-class="transition ease-in duration-150"
                leave-from-class="opacity-100 translate-y-0 scale-100"
                leave-to-class="opacity-0 -translate-y-2 scale-95"
            >
                <div
                    v-show="mobileMenuOpen"
                    id="mobile-customer-menu"
                    class="mt-2 overflow-hidden rounded-2xl border border-[#FF8787] bg-white p-3 shadow-lg sm:hidden"
                >
                    <template v-if="user">
                        <div class="mb-2 border-b border-slate-100 px-3 pb-2.5">
                            <p class="truncate text-sm font-semibold text-slate-900">{{ user.name }}</p>
                            <p class="truncate text-xs text-slate-500">{{ user.email }}</p>
                        </div>

                        <ul class="space-y-1 text-sm font-semibold">
                            <li v-if="['admin', 'kasir'].includes(user.role)">
                                <Link
                                    :href="route('dashboard')"
                                    class="block rounded-xl px-3 py-2.5 transition"
                                    :class="route().current('dashboard') ? 'bg-red-50 text-red-700' : 'text-slate-600 hover:bg-slate-50 hover:text-red-700'"
                                    @click="closeMenu"
                                >
                                    Dashboard
                                </Link>
                            </li>

                            <li v-if="user.role === 'teknisi'">
                                <Link
                                    :href="route('staff.teknisi')"
                                    class="block rounded-xl px-3 py-2.5 transition"
                                    :class="route().current('staff.teknisi') ? 'bg-red-50 text-red-700' : 'text-slate-600 hover:bg-slate-50 hover:text-red-700'"
                                    @click="closeMenu"
                                >
                                    Kerja Teknisi
                                </Link>
                            </li>

                            <li v-if="user.role === 'kurir'">
                                <Link
                                    :href="route('staff.kurir')"
                                    class="block rounded-xl px-3 py-2.5 transition"
                                    :class="route().current('staff.kurir') ? 'bg-red-50 text-red-700' : 'text-slate-600 hover:bg-slate-50 hover:text-red-700'"
                                    @click="closeMenu"
                                >
                                    Tugas Kurir
                                </Link>
                            </li>

                            <li>
                                <Link
                                    href="/"
                                    class="block rounded-xl px-3 py-2.5 transition"
                                    :class="page.url === '/' ? 'bg-red-50 text-red-700' : 'text-slate-600 hover:bg-slate-50 hover:text-red-700'"
                                    @click="closeMenu"
                                >
                                    Beranda
                                </Link>
                            </li>

                            <li v-if="user.role === 'pelanggan'">
                                <Link
                                    :href="route('swapsole.preview')"
                                    class="block rounded-xl px-3 py-2.5 transition"
                                    :class="route().current('swapsole.preview') ? 'bg-red-50 text-red-700' : 'text-slate-600 hover:bg-slate-50 hover:text-red-700'"
                                    @click="closeMenu"
                                >
                                    Preview Sole
                                </Link>
                            </li>

                            <li v-if="user.role === 'pelanggan'">
                                <Link
                                    :href="route('services.index')"
                                    class="block rounded-xl px-3 py-2.5 transition"
                                    :class="route().current('services.*') ? 'bg-red-50 text-red-700' : 'text-slate-600 hover:bg-slate-50 hover:text-red-700'"
                                    @click="closeMenu"
                                >
                                    Layanan
                                </Link>
                            </li>

                            <li v-if="user.role === 'pelanggan'">
                                <Link
                                    :href="route('orders.mine')"
                                    class="block rounded-xl px-3 py-2.5 transition"
                                    :class="route().current('orders.mine') ? 'bg-red-50 text-red-700' : 'text-slate-600 hover:bg-slate-50 hover:text-red-700'"
                                    @click="closeMenu"
                                >
                                    Pesanan Saya
                                </Link>
                            </li>

                            <li>
                                <Link
                                    :href="route('profile.edit')"
                                    class="block rounded-xl px-3 py-2.5 transition"
                                    :class="route().current('profile.*') ? 'bg-red-50 text-red-700' : 'text-slate-600 hover:bg-slate-50 hover:text-red-700'"
                                    @click="closeMenu"
                                >
                                    Profil
                                </Link>
                            </li>
                        </ul>

                        <div class="mt-2 border-t border-slate-100 pt-2.5">
                            <Link
                                :href="route('logout')"
                                method="post"
                                as="button"
                                class="w-full rounded-xl bg-red-700 px-4 py-2.5 text-center text-sm font-semibold text-white transition hover:bg-red-800 focus-visible:ring-4 focus-visible:ring-red-300"
                                @click="closeMenu"
                            >
                                Keluar
                            </Link>
                        </div>
                    </template>

                    <ul v-else class="space-y-1 text-sm font-semibold">
                        <li>
                            <Link
                                href="/"
                                class="block rounded-xl px-3 py-2.5 transition"
                                :class="page.url === '/' ? 'bg-red-50 text-red-700' : 'text-slate-600 hover:bg-slate-50 hover:text-red-700'"
                                @click="closeMenu"
                            >
                                Beranda
                            </Link>
                        </li>
                        <li>
                            <Link
                                :href="route('swapsole.preview')"
                                class="block rounded-xl px-3 py-2.5 transition"
                                :class="route().current('swapsole.preview') ? 'bg-red-50 text-red-700' : 'text-slate-600 hover:bg-slate-50 hover:text-red-700'"
                                @click="closeMenu"
                            >
                                Preview Sole
                            </Link>
                        </li>
                        <li>
                            <Link
                                :href="route('login')"
                                class="block rounded-xl px-3 py-2.5 transition"
                                :class="route().current('login') ? 'bg-red-50 text-red-700' : 'text-slate-600 hover:bg-slate-50 hover:text-red-700'"
                                @click="closeMenu"
                            >
                                Masuk
                            </Link>
                        </li>
                        <li class="pt-1">
                            <Link
                                :href="route('register')"
                                class="block w-full rounded-xl bg-red-700 px-4 py-2.5 text-center text-white transition hover:bg-red-800 focus-visible:ring-4 focus-visible:ring-red-300"
                                @click="closeMenu"
                            >
                                Daftar &amp; Pesan
                            </Link>
                        </li>
                    </ul>
                </div>
            </Transition>
        </div>
    </div>
</template>