<script setup>
const storeAddress =
    'Jl. Andi Pangeran Pettarani II No.27, Tamamaung, Kec. Panakkukang, Kota Makassar, Sulawesi Selatan 90231';

const mapsEmbedUrl = `https://maps.google.com/maps?q=${encodeURIComponent(storeAddress)}&t=&z=16&ie=UTF8&iwloc=&output=embed`;
const mapsDirectionsUrl = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(storeAddress)}`;
</script>

<template>
    <section
        id="about"
        class="relative w-full scroll-mt-24 border-t border-red-100/80 bg-gradient-to-b from-white via-red-50/30 to-white py-20 lg:py-24"
    >
        <div class="mx-auto max-w-6xl px-6 sm:px-8">
            <div class="grid items-center gap-10 lg:grid-cols-12">
                <div class="space-y-5 lg:col-span-5">
                    <div>
                        <p class="font-poppins mb-3 text-sm font-bold tracking-[0.25em] text-red-700">
                            TENTANG WIRESHOES
                        </p>
                        <h2 class="font-poppins text-3xl font-extrabold leading-tight text-slate-900 sm:text-4xl">
                            Perawatan &amp; Reparasi Sepatu Profesional di Makassar
                        </h2>
                    </div>

                    <div class="space-y-4 text-base leading-relaxed text-slate-600">
                        <p>
                            <span class="font-anton text-slate-800">WIRESHOES</span> adalah layanan cuci, perawatan, dan
                            reparasi sepatu di Kota Makassar yang menangani berbagai jenis alas kaki dengan teknisi
                            berpengalaman dan metode pengerjaan yang terukur.
                        </p>
                        <p>
                            Pelanggan dapat memesan langsung di toko maupun secara online, memilih cara serah terima
                            sesuai kebutuhan—diambil di toko atau diantar kurir—serta memantau status pengerjaan dan
                            estimasi selesai secara transparan dari satu tempat.
                        </p>
                    </div>
                </div>

                <div class="lg:col-span-7">
                    <div class="flex h-full flex-col overflow-hidden rounded-3xl border border-red-100 bg-white shadow-sm">
                        <div class="relative flex-1 bg-slate-100">
                            <iframe
                                :src="mapsEmbedUrl"
                                title="Lokasi Toko WireShoes Makassar"
                                class="h-full min-h-[280px] w-full border-0 sm:min-h-[340px]"
                                loading="lazy"
                                referrerpolicy="no-referrer-when-downgrade"
                                allowfullscreen
                            />
                        </div>

                        <div class="border-t border-slate-100 bg-white p-5 sm:p-6">
                            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                                <div class="flex items-start gap-3">
                                    <div class="mt-0.5 inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-700">
                                        <svg
                                            class="h-5 w-5"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.8"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            aria-hidden="true"
                                        >
                                            <path d="M12 21s-6-5.3-6-10a6 6 0 1 1 12 0c0 4.7-6 10-6 10z" />
                                            <circle cx="12" cy="11" r="2.2" />
                                        </svg>
                                    </div>

                                    <div>
                                        <h3 class="font-poppins text-sm font-bold text-slate-900">
                                            Lokasi Toko WIRESHOES
                                        </h3>
                                        <p class="mt-1 text-sm leading-relaxed text-slate-600">
                                            {{ storeAddress }}
                                        </p>
                                    </div>
                                </div>

                                <a
                                    :href="mapsDirectionsUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-xl bg-red-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-red-800"
                                >
                                    Buka di Google Maps
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
