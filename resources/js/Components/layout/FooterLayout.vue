<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();

const serviceLink = computed(() => {
    const user = page.props.auth?.user;

    if (!user) {
        return { href: route('register'), label: 'Pesan Layanan Online' };
    }

    switch (user.role) {
        case 'pelanggan':
            return { href: route('services.index'), label: 'Pesan Layanan Online' };
        case 'teknisi':
            return { href: route('staff.teknisi'), label: 'Kerja Teknisi' };
        case 'kurir':
            return { href: route('staff.kurir'), label: 'Tugas Kurir' };
        default:
            return { href: route('dashboard'), label: 'Dashboard Staf' };
    }
});
</script>

<template>
    <footer class="w-full bg-red-50/60 border-t border-red-100">
        <div class="container mx-auto px-8 pt-16 pb-8">
            <!-- Atas: logo + kolom tautan -->
            <div class="flex flex-col md:flex-row md:justify-between gap-12 pb-12 border-b border-red-100">
                <!-- Logo -->
                <Link href="/" class="self-start md:self-center">
                    <img src="../../assets/WIRESHOES.png" alt="WIRESHOES" class="w-40">
                </Link>

                <!-- Kolom tautan -->
                <div class="grid grid-cols-2 md:grid-cols-3 gap-10 md:gap-16">
                    <!-- Navigasi -->
                    <div>
                        <h5 class="font-poppins font-bold text-red-900 mb-4">Navigasi</h5>
                        <ul class="space-y-3 text-slate-500">
                            <li><Link href="/" class="transition hover:text-red-700">Beranda</Link></li>
                            <li><Link href="/#about" class="transition hover:text-red-700">Tentang Kami</Link></li>
                            <li><Link href="/#how-it-works" class="transition hover:text-red-700">Alur Layanan</Link></li>
                            <li><Link href="/#features" class="transition hover:text-red-700">Fitur</Link></li>
                        </ul>
                    </div>

                    <!-- Akun -->
                    <div v-if="!page.props.auth.user">
                        <h5 class="font-poppins font-bold text-red-900 mb-4">Akun</h5>
                        <ul class="space-y-3 text-slate-500">
                            <li><Link :href="route('login')" class="transition hover:text-red-700">Masuk</Link></li>
                            <li><Link :href="route('register')" class="transition hover:text-red-700">Daftar</Link></li>
                        </ul>
                    </div>

                    <!-- Kontak & Layanan -->
                    <div class="col-span-2 md:col-span-1">
                        <h5 class="font-poppins font-bold text-red-900 mb-4">Layanan &amp; Kontak</h5>
                        <ul class="space-y-3 text-slate-500">
                            <li><a href="mailto:halo@wireshoes.id"
                                    class="transition hover:text-red-700">halo@wireshoes.id</a></li>
                            <li>Buka setiap hari, 09.00–20.00 WITA</li>
                            <li><Link :href="serviceLink.href"
                                    class="transition hover:text-red-700">{{ serviceLink.label }}</Link></li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Bawah: hak cipta -->
            <div class="flex flex-col md:flex-row md:justify-between gap-2 pt-8 text-sm text-slate-400">
                <p>© 2026 WIRESHOES. All Rights Reserved.</p>
                <p>Make Your Shoes Look Brand New</p>
            </div>
        </div>
    </footer>
</template>