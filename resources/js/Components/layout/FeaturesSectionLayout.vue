<script setup>
const features = [
    {
        key: 'hours',
        title: 'Jam Operasional',
        description:
            'Buka setiap hari pukul 08.00–22.00 WITA, siap melayani pemesanan online maupun datang langsung ke toko.',
    },
    {
        key: 'handover',
        title: 'Serah Terima Fleksibel',
        description:
            'Pilih cara serah terima sesuai kebutuhan Anda: ambil langsung di toko atau diantar kurir ke alamat tujuan.',
    },
    {
        key: 'tracking',
        title: 'Pantau Real-Time',
        description:
            'Pantau status pengerjaan sepatu dan estimasi selesai secara transparan kapan saja dari menu Pesanan Saya.',
    },
    {
        key: 'guarantee',
        title: 'Jaminan Tepat Waktu',
        description:
            'Dapatkan voucher kompensasi keterlambatan apabila pengerjaan selesai melewati estimasi yang ditetapkan.',
    },
];
</script>

<template>
    <section id="features" class="relative w-full overflow-hidden py-24">
        <img
            src="../../assets/features-section.png"
            alt=""
            class="pointer-events-none absolute inset-0 h-full w-full object-cover"
        >
        <div class="relative container mx-auto px-6 sm:px-8">
            <div class="mb-14 text-center">
                <p class="font-poppins mb-3 text-sm font-bold tracking-[0.25em] text-red-700">
                    KEUNGGULAN &amp; FITUR
                </p>
                <h2 class="font-poppins mb-4 text-3xl font-extrabold text-red-700 sm:text-4xl">
                    Praktis, Transparan, dan Tepat Waktu
                </h2>
                <p class="mx-auto max-w-xl text-base text-slate-500 sm:text-lg">
                    Nikmati pengalaman cuci dan reparasi sepatu yang nyaman dari pemesanan hingga serah terima.
                </p>
            </div>

            <div class="mx-auto grid max-w-5xl gap-6 md:grid-cols-2">
                <div
                    v-for="item in features"
                    :key="item.key"
                    class="rounded-3xl border border-red-100 bg-white/80 p-8 backdrop-blur transition hover:-translate-y-1 hover:shadow-lg"
                >
                    <div class="mb-5 inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-red-50 text-red-700">
                        <svg
                            v-if="item.key === 'hours'"
                            class="h-6 w-6"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <circle cx="12" cy="12" r="9" />
                            <path d="M12 7v5l3 2" />
                        </svg>

                        <svg
                            v-else-if="item.key === 'handover'"
                            class="h-6 w-6"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="M3 7h11v10H3z" />
                            <path d="M14 10h4l3 3v4h-7z" />
                            <circle cx="7.5" cy="17.5" r="1.5" />
                            <circle cx="17.5" cy="17.5" r="1.5" />
                        </svg>

                        <svg
                            v-else-if="item.key === 'tracking'"
                            class="h-6 w-6"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="M3 12h4l3-7 4 14 3-7h4" />
                        </svg>

                        <svg
                            v-else
                            class="h-6 w-6"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="M12 3l7 4v5c0 4.5-3 7.8-7 9-4-1.2-7-4.5-7-9V7l7-4z" />
                            <path d="M9 12l2 2 4-4" />
                        </svg>
                    </div>

                    <h3 class="font-poppins mb-2 text-lg font-bold text-slate-900">
                        {{ item.title }}
                    </h3>
                    <p class="leading-relaxed text-slate-600">
                        {{ item.description }}
                    </p>
                </div>
            </div>
        </div>
    </section>
</template>
