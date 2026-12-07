<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const user = computed(() => page.props.auth?.user);
const actionRoute = computed(() => {
    if (!user.value) return 'register';

    switch (user.value.role) {
        case 'pelanggan':
            return 'services.index';
        case 'teknisi':
            return 'staff.teknisi';
        case 'kurir':
            return 'staff.kurir';
        default:
            return 'dashboard';
    }
});

const actionLabel = computed(() => {
    if (!user.value) return 'Daftar & Pesan';

    switch (user.value.role) {
        case 'pelanggan':
            return 'Pesan layanan';
        case 'teknisi':
            return 'Kerja Teknisi';
        case 'kurir':
            return 'Tugas Kurir';
        default:
            return 'Buka dashboard';
    }
});
</script>

<template>
    <div
        class="hero-section container min-h-screen flex justify-center lg:justify-evenly items-center mx-auto px-6 py-12 lg:py-0">
        
        <!-- Bagian Teks & Tombol -->
        <div class="hero-content w-full sm:w-4/5 lg:w-[35%] text-center lg:text-left">
            <h1
                class="font-poppins text-transparent bg-clip-text bg-gradient-to-r from-red-700 to-red-900 mb-5 text-3xl sm:text-4xl lg:text-5xl font-extrabold leading-tight">
                Make Your
                Shoes <br>
                Look Brand New
            </h1>
            <p class="text-slate-500 text-base sm:text-lg mb-8 leading-relaxed">
                Bersama <span class="font-anton text-slate-700">WIRESHOES</span>, rawat dan perbaiki sepatu kesayanganmu
                secara profesional; pesan layanan dengan mudah, pantau progres pengerjaan, hingga serah terima tepat
                waktu.
            </p>
            <div class="flex flex-col sm:flex-row flex-wrap justify-center lg:justify-start gap-3">
                <Link :href="route(actionRoute)"
                    class="w-full sm:w-auto px-8 py-3.5 text-white font-semibold text-center rounded-full bg-red-700 hover:bg-red-800 transition">
                    {{ actionLabel }}
                </Link>
                <Link :href="route('swapsole.preview')"
                    class="w-full sm:w-auto px-7 py-3.5 text-red-700 font-bold text-center rounded-full border-2 border-red-700 hover:bg-red-50 transition">
                    Preview Swap Sole
                </Link>
                <Link v-if="!user" :href="route('login')"
                    class="w-full sm:w-auto px-7 py-3.5 text-slate-700 font-bold text-center rounded-full border border-slate-300 hover:bg-slate-50 transition">
                    Sudah Punya Akun?
                </Link>
            </div>
        </div>

        <!-- Bagian Gambar & Badge (Sembunyi di HP/Tablet, Muncul di Desktop) -->
        <div class="hero-visual hidden lg:flex relative w-[40%] p-0 items-center justify-center">
            <img src="../../assets/sepatu.png" alt="Shoes" class="">
            <span
                class="absolute z-0 top-[10%] -right-10 px-4 py-3 rounded-lg animate-float-bounce bg-white border border-red-100 shadow-sm text-sm font-bold text-red-700 whitespace-nowrap">
                Cuci dan Perbaiki Seperti Baru
            </span>

            <span
                class="absolute z-0 bottom-[10%] left-5 px-4 py-3 rounded-lg animate-bounce-float bg-white border border-red-100 shadow-sm text-sm font-bold text-red-700 whitespace-nowrap">
                Harga Murah Meriah
            </span>
        </div>

    </div>
</template>