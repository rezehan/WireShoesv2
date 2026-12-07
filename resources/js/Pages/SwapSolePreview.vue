<script setup>
import { Head } from '@inertiajs/vue3';
import Navbar from '@/Components/Navbar.vue';
import FooterLayout from '@/Components/layout/FooterLayout.vue';
import ChatbotWidget from '@/Components/ChatbotWidget.vue';
import SwapSoleStudio from '@/Components/SwapSoleStudio.vue';

defineProps({
    repairService: {
        type: Object,
        default: null,
    },
});
</script>

<template>
    <div class="min-h-screen bg-slate-50/50">
        <Head title="Preview Swap Sole" />
        <Navbar />

        <main class="mx-auto max-w-6xl px-4 pb-20 pt-32 sm:px-6 sm:pt-36">
            <div class="mb-8 text-center sm:mb-10">
                <p class="font-poppins mb-2 text-xs font-bold uppercase tracking-[0.25em] text-red-700 sm:text-sm">
                    Simulasi Ganti Sol Sepatu
                </p>
                <h1 class="font-poppins text-3xl font-extrabold text-slate-900 sm:text-4xl">
                    Preview <span class="text-red-700">Swap Sole</span> Sebelum Pesan
                </h1>
                <p class="mx-auto mt-3 max-w-2xl text-sm leading-relaxed text-slate-600 sm:text-base">
                    Coba padukan model sole baru, warna midsole, outsole, dan jahit keliling untuk sepatu kesayangan Anda, lalu kirim spesifikasinya langsung ke form pesanan WireShoes.
                </p>
            </div>

            <SwapSoleStudio :repair-service="repairService" />
        </main>

        <FooterLayout />
        <ChatbotWidget />
    </div>
</template>
