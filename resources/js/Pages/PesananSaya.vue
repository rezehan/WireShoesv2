<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';
import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import Navbar from '@/Components/Navbar.vue';
import ChatbotWidget from '@/Components/ChatbotWidget.vue';
import Modal from '@/Components/Modal.vue';
import SweetAlertModal from '@/Components/ui/SweetAlertModal.vue';
import { useSweetAlert } from '@/composables/useSweetAlert';

const props = defineProps({
    pesanan: { type: Array, required: true },
    voucherAktif: { type: Array, default: () => [] },
    midtrans: {
        type: Object,
        default: () => ({ configured: false, clientKey: null, snapUrl: '', isProduction: false }),
    },
    pesan: { type: String, default: null },
    prev: { type: String, default: null },
    next: { type: String, default: null },
});

usePoll(10000, {
    only: ['pesanan', 'voucherAktif', 'prev', 'next'],
});

const page = usePage();
const { notifySuccessOnce, showError, showSuccess, isPartialWithout } = useSweetAlert();
let removeSuccessListener = null;
let removeErrorListener = null;

onMounted(() => {
    notifySuccessOnce(props.pesan, 'Berhasil!');

    removeSuccessListener = router.on('success', (event) => {
        if (isPartialWithout('pesan')) return;

        notifySuccessOnce(event.detail?.page?.props?.pesan, 'Berhasil!');
    });

    removeErrorListener = router.on('error', (event) => {
        const errors = event.detail?.errors ?? {};
        const errorKey = ['voucher_id', 'order_id'].find((key) => Boolean(errors[key]));

        if (errorKey) {
            showError(errors[errorKey], 'Tidak Dapat Memakai Voucher');
        }
    });
});

onUnmounted(() => {
    removeSuccessListener?.();
    removeErrorListener?.();
});

const selectedVoucherByOrder = reactive({});
const activeOrderId = ref(null);
const isCancelModalOpen = ref(false);
const cancelTarget = ref(null);
const cancelSucceeded = ref(false);
const dismissedPageCancelError = ref(false);
const payingOrderId = ref(null);
const syncingOrderId = ref(null);
let snapLoadPromise = null;

const redeemForm = useForm({
    voucher_id: '',
    order_id: '',
});

const cancelForm = useForm({});

const activeCancelOrder = computed(() => {
    if (!cancelTarget.value) return null;

    return props.pesanan.find((order) => order.id === cancelTarget.value.id) ?? null;
});

const canStillCancel = computed(() => (
    cancelSucceeded.value || activeCancelOrder.value?.bisa_dibatalkan === true
));

const cancelErrorMessage = computed(() => {
    if (cancelSucceeded.value) return null;

    if (cancelForm.errors.cancel_order_id) {
        return cancelForm.errors.cancel_order_id;
    }

    if (isCancelModalOpen.value && cancelTarget.value && !canStillCancel.value) {
        return 'Pesanan hanya bisa dibatalkan selama masih menunggu diterima kasir.';
    }

    return null;
});

const pageCancelError = computed(() => (
    !isCancelModalOpen.value && !dismissedPageCancelError.value
        ? (page.props.errors?.cancel_order_id ?? null)
        : null
));

const statuses = {
    dipesan: ['Menunggu diterima kasir', 'bg-amber-50 text-amber-800'],
    diproses: ['Sedang diproses', 'bg-indigo-50 text-indigo-700'],
    diantar: ['Sedang diantar', 'bg-sky-50 text-sky-800'],
    selesai: ['Selesai', 'bg-emerald-50 text-emerald-800'],
    dibatalkan: ['Dibatalkan', 'bg-red-50 text-red-700'],
};

const methods = {
    antar: 'Diantar kurir',
    ambil: 'Ambil di toko',
};

const voucherStatuses = {
    terbit: ['Terbit', 'bg-emerald-100 text-emerald-800'],
    terpakai: ['Terpakai', 'bg-indigo-100 text-indigo-800'],
    kedaluwarsa: ['Kedaluwarsa', 'bg-slate-200 text-slate-700'],
};

const paymentStatuses = {
    belum_bayar: ['Belum Dibayar', 'bg-slate-100 text-slate-700'],
    menunggu: ['Menunggu Pembayaran', 'bg-amber-50 text-amber-800'],
    lunas: ['Lunas', 'bg-emerald-100 text-emerald-800'],
    kadaluarsa: ['Kedaluwarsa', 'bg-rose-50 text-rose-700'],
    gagal: ['Gagal / Dibatalkan', 'bg-red-50 text-red-700'],
};

const rupiah = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
});

function eligibleVouchersFor(order) {
    if (!order.bisa_pakai_voucher) return [];

    return props.voucherAktif.filter((v) =>
        v.nomor_asal !== order.nomor && order.subtotal >= v.nilai,
    );
}

function chosenVoucherFor(order) {
    const options = eligibleVouchersFor(order);
    if (!options.length) return null;

    const chosenId = selectedVoucherByOrder[order.id];

    return options.find((v) => v.id === Number(chosenId)) ?? options[0];
}

function applyVoucher(order) {
    const voucher = chosenVoucherFor(order);
    if (!voucher || redeemForm.processing) return;

    activeOrderId.value = order.id;
    redeemForm.voucher_id = voucher.id;
    redeemForm.order_id = order.id;

    redeemForm.post(route('orders.voucher.redeem'), {
        preserveScroll: true,
        onFinish: () => {
            if (!redeemForm.hasErrors) {
                activeOrderId.value = null;
            }
        },
    });
}

function openCancelModal(order) {
    cancelForm.clearErrors();
    cancelSucceeded.value = false;
    dismissedPageCancelError.value = false;
    cancelTarget.value = { id: order.id, nomor: order.nomor };
    isCancelModalOpen.value = true;
}

function closeCancelModal() {
    if (cancelForm.processing) return;

    isCancelModalOpen.value = false;
    dismissedPageCancelError.value = true;
    cancelForm.clearErrors();
}

function confirmCancel() {
    if (!cancelTarget.value || !canStillCancel.value || cancelForm.processing) return;

    cancelForm.post(route('orders.cancel', cancelTarget.value.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            cancelSucceeded.value = true;
            isCancelModalOpen.value = false;
            cancelForm.clearErrors();
        },
    });
}

function ensureSnapLoaded() {
    if (window.snap) {
        return Promise.resolve(window.snap);
    }

    if (!props.midtrans?.snapUrl || !props.midtrans?.clientKey) {
        return Promise.reject(new Error('Konfigurasi Midtrans belum tersedia.'));
    }

    if (snapLoadPromise) {
        return snapLoadPromise;
    }

    snapLoadPromise = new Promise((resolve, reject) => {
        const existing = document.getElementById('midtrans-snap-script');
        if (existing) {
            if (window.snap) {
                resolve(window.snap);
            } else {
                existing.addEventListener('load', () => resolve(window.snap), { once: true });
                existing.addEventListener('error', () => reject(new Error('Gagal memuat Midtrans Snap.')), { once: true });
            }
            return;
        }

        const script = document.createElement('script');
        script.id = 'midtrans-snap-script';
        script.src = props.midtrans.snapUrl;
        script.setAttribute('data-client-key', props.midtrans.clientKey);
        script.onload = () => {
            if (window.snap) {
                resolve(window.snap);
            } else {
                reject(new Error('Midtrans Snap tidak tersedia.'));
            }
        };
        script.onerror = () => {
            snapLoadPromise = null;
            reject(new Error('Gagal memuat skrip Midtrans Snap.'));
        };
        document.head.appendChild(script);
    });

    return snapLoadPromise;
}

async function syncPaymentStatus(order, { silentIfPending = false } = {}) {
    if (syncingOrderId.value) return;

    syncingOrderId.value = order.id;

    try {
        const { data } = await window.axios.post(route('orders.pay.sync', order.id));
        router.reload({ only: ['pesanan', 'voucherAktif'] });

        if (!silentIfPending || data.status_pembayaran === 'lunas') {
            showSuccess(data.message, 'Status Pembayaran');
        }
    } catch (error) {
        const message = error.response?.data?.message ?? 'Gagal memeriksa status pembayaran.';
        showError(message, 'Cek Status Gagal');
    } finally {
        syncingOrderId.value = null;
    }
}

async function payWithMidtrans(order) {
    if (payingOrderId.value || !order.bisa_bayar_online || !props.midtrans?.configured) return;

    payingOrderId.value = order.id;

    try {
        const { data } = await window.axios.post(route('orders.pay', order.id));

        try {
            const snap = await ensureSnapLoaded();
            snap.pay(data.snap_token, {
                onSuccess: () => {
                    syncPaymentStatus(order);
                },
                onPending: () => {
                    syncPaymentStatus(order);
                },
                onError: () => {
                    showError('Pembayaran gagal atau ditolak. Silakan coba metode lain.', 'Pembayaran Gagal');
                    router.reload({ only: ['pesanan', 'voucherAktif'] });
                },
                onClose: () => {
                    router.reload({ only: ['pesanan', 'voucherAktif'] });
                },
            });
        } catch {
            if (data.redirect_url) {
                window.open(data.redirect_url, '_blank', 'noopener');
                router.reload({ only: ['pesanan', 'voucherAktif'] });
            } else {
                showError('Gagal membuka jendela pembayaran Midtrans.', 'Pembayaran Gagal');
            }
        }
    } catch (error) {
        const message = error.response?.data?.message ?? 'Gagal memulai pembayaran Midtrans.';
        showError(message, 'Tidak Dapat Membayar');
    } finally {
        payingOrderId.value = null;
    }
}

function petunjuk(order) {
    if (order.status === 'dibatalkan') return null;
    if (order.diantar) return `Pesanan sudah diantar pada ${order.diantar} WITA.`;
    if (order.diambil) return `Pesanan sudah diambil pada ${order.diambil} WITA.`;

    if (order.status === 'dipesan') {
        return 'Estimasi selesai akan muncul setelah kasir menerima pesanan.';
    }

    if (order.status === 'diantar') {
        return order.estimasi_antar
            ? `Pesanan sedang diantar oleh kurir dengan estimasi tiba ${order.estimasi_antar} WITA.`
            : 'Pesanan sedang diantar oleh kurir ke alamat Anda.';
    }

    if (order.status === 'selesai' && order.metode === 'ambil') {
        return 'Pesanan siap diambil di toko. Tunjukkan nomor pesanan saat mengambil.';
    }

    if (order.status === 'selesai' && order.metode === 'antar') {
        return 'Pesanan sudah selesai dan menunggu pengantaran oleh kurir.';
    }

    return null;
}
</script>

<template>
    <div>
        <Head title="Pesanan Saya" />
        <Navbar />

        <main class="mx-auto max-w-4xl px-4 pb-16 pt-36 sm:px-6">
            <header class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-3xl font-bold text-red-800">Pesanan Saya</h1>
                <Link :href="route('services.index')"
                    class="rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800">
                    Pesan layanan
                </Link>
            </header>

            <p
                v-if="pesan"
                role="status"
                class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900"
            >
                {{ pesan }}
            </p>

            <p
                v-if="pageCancelError"
                role="alert"
                class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800"
            >
                {{ pageCancelError }}
            </p>

            <section
                v-if="voucherAktif.length"
                class="mb-6 rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4 sm:p-5"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-emerald-950">
                        Anda memiliki {{ voucherAktif.length }} voucher kompensasi aktif
                    </h2>
                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">
                        Siap dipakai
                    </span>
                </div>
                <p class="mt-1 text-xs text-emerald-900/80">
                    Voucher bisa langsung Anda terapkan pada pesanan lain di bawah yang sudah berstatus <strong>Sedang diantar</strong> atau <strong>Selesai</strong> dan belum diserahterimakan.
                </p>

                <ul class="mt-3 flex flex-wrap gap-2">
                    <li
                        v-for="v in voucherAktif"
                        :key="v.id"
                        class="rounded-xl border border-emerald-200 bg-white px-3 py-2 text-xs text-slate-700"
                    >
                        <span class="font-bold text-emerald-800">{{ rupiah.format(v.nilai) }}</span>
                        <span class="mx-1.5 text-slate-300">•</span>
                        <span>dari #{{ v.nomor_asal }}</span>
                        <span class="mx-1.5 text-slate-300">•</span>
                        <span>s/d {{ v.berlaku_sampai }} WITA</span>
                    </li>
                </ul>
            </section>

            <p v-if="!pesanan.length"
                class="rounded-2xl border border-slate-200 bg-white p-5 text-slate-600">
                Belum ada pesanan di halaman ini.
            </p>

            <ul v-else class="space-y-4">
                <li v-for="order in pesanan" :key="order.nomor"
                    class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="font-semibold text-slate-900">#{{ order.nomor }}</h2>
                            <p class="mt-1 text-sm text-slate-600">
                                {{ order.layanan || 'Layanan WireShoes' }}
                            </p>
                            <p v-if="order.cabang || order.posisi_label" class="mt-1 text-xs text-slate-500">
                                <span v-if="order.cabang">{{ order.cabang }}</span>
                                <span v-if="order.cabang && order.posisi_label"> · </span>
                                <span v-if="order.posisi_label" class="font-medium text-indigo-700">{{ order.posisi_label }}</span>
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                v-if="order.status !== 'dibatalkan' && order.status !== 'dipesan' && paymentStatuses[order.status_pembayaran]"
                                class="rounded-full px-3 py-1 text-xs font-semibold"
                                :class="paymentStatuses[order.status_pembayaran][1]"
                            >
                                {{ paymentStatuses[order.status_pembayaran][0] }}
                            </span>
                            <span class="rounded-full px-3 py-1 text-xs font-semibold"
                                :class="statuses[order.status][1]">
                                {{ statuses[order.status][0] }}
                            </span>
                        </div>
                    </div>

                    <div v-if="order.sepatu && order.sepatu.length" class="mt-4 space-y-2 border-t border-slate-100 pt-3">
                        <div v-for="(shoe, idx) in order.sepatu" :key="idx"
                            class="rounded-xl bg-slate-50 px-3.5 py-2.5 text-xs">
                            <p class="font-semibold text-slate-800">{{ shoe.label }}</p>
                            <div class="mt-1.5 flex flex-wrap gap-1.5">
                                <span
                                    v-for="t in shoe.treatments"
                                    :key="t.id"
                                    class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-white px-2.5 py-0.5 text-[11px] font-medium text-slate-700"
                                >
                                    <span>{{ t.nama }}</span>
                                    <span class="text-slate-400">·</span>
                                    <span class="font-semibold text-indigo-700">{{ t.status_label }}</span>
                                </span>
                            </div>
                        </div>
                    </div>

                    <dl class="mt-4 grid gap-4 border-t border-slate-100 pt-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-slate-600">Tanggal pesan (WITA)</dt>
                            <dd class="font-semibold text-slate-900">{{ order.dipesan }}</dd>
                        </div>

                        <div v-if="order.diterima">
                            <dt class="text-slate-600">Diterima kasir (WITA)</dt>
                            <dd class="font-semibold text-slate-900">{{ order.diterima }}</dd>
                        </div>

                        <div>
                            <dt class="text-slate-600">Estimasi selesai (WITA)</dt>
                            <dd class="font-semibold text-slate-900">
                                {{ order.estimasi_selesai ?? 'Belum ditetapkan' }}
                            </dd>
                        </div>

                        <div>
                            <dt class="text-slate-600">Cara serah terima</dt>
                            <dd class="font-semibold text-slate-900">
                                {{ methods[order.metode] ?? 'Belum ditetapkan' }}
                            </dd>
                        </div>

                        <div v-if="order.metode === 'antar' && !order.diantar && order.status !== 'dibatalkan'">
                            <dt class="text-slate-600">Estimasi antar (WITA)</dt>
                            <dd class="font-semibold text-slate-900">
                                {{ order.estimasi_antar ?? 'Belum dijadwalkan' }}
                            </dd>
                        </div>
                    </dl>

                    <dl class="mt-4 space-y-2 rounded-xl bg-slate-50 px-4 py-3 text-sm">
                        <div v-if="order.potongan_voucher > 0" class="flex justify-between gap-3 text-slate-600">
                            <dt>Subtotal layanan</dt>
                            <dd>{{ rupiah.format(order.subtotal) }}</dd>
                        </div>

                        <div v-if="order.potongan_voucher > 0" class="flex justify-between gap-3 text-emerald-700">
                            <dt>Potongan voucher</dt>
                            <dd>{{ rupiah.format(-order.potongan_voucher) }}</dd>
                        </div>

                        <div class="flex justify-between gap-3 font-semibold text-slate-900">
                            <dt>{{ order.status === 'dipesan' ? 'Estimasi harga' : 'Total pesanan' }}</dt>
                            <dd>{{ rupiah.format(order.total_harga) }}</dd>
                        </div>

                        <div
                            v-if="order.status_pembayaran === 'lunas'"
                            class="flex flex-wrap justify-between gap-2 border-t border-slate-200/80 pt-2 text-xs text-emerald-800"
                        >
                            <span>Lunas ({{ order.metode_pembayaran_label }})</span>
                            <span v-if="order.dibayar_pada">{{ order.dibayar_pada }} WITA</span>
                        </div>
                    </dl>

                    <div
                        v-if="order.bisa_bayar_online || order.bisa_sinkron_pembayaran"
                        class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-indigo-100 bg-indigo-50/50 px-4 py-3"
                    >
                        <div class="text-xs text-slate-700">
                            <p class="font-semibold text-slate-900">
                                Pembayaran Online (Midtrans · QRIS / VA / E-Wallet)
                            </p>
                            <p v-if="!midtrans.configured" class="mt-0.5 text-amber-800">
                                Gateway Midtrans belum dikonfigurasi di server. Anda tetap dapat membayar langsung ke kasir/kurir.
                            </p>
                            <p v-else class="mt-0.5 text-slate-600">
                                Tagihan: <strong>{{ rupiah.format(order.total_harga) }}</strong>. Jika masih ingin memakai voucher kompensasi pada pesanan yang sudah selesai, terapkan voucher terlebih dahulu sebelum membayar.
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-if="order.bisa_sinkron_pembayaran"
                                type="button"
                                :disabled="syncingOrderId === order.id"
                                class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
                                @click="syncPaymentStatus(order)"
                            >
                                {{ syncingOrderId === order.id ? 'Memeriksa…' : 'Cek Status Pembayaran' }}
                            </button>

                            <button
                                v-if="order.bisa_bayar_online"
                                type="button"
                                :disabled="!midtrans.configured || payingOrderId === order.id"
                                class="rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white transition hover:bg-indigo-800 disabled:cursor-not-allowed disabled:opacity-50"
                                @click="payWithMidtrans(order)"
                            >
                                {{ payingOrderId === order.id ? 'Membuka Midtrans…' : (order.status_pembayaran === 'menunggu' ? 'Lanjutkan Pembayaran' : 'Bayar Online (Midtrans)') }}
                            </button>
                        </div>
                    </div>

                    <section
                        v-if="eligibleVouchersFor(order).length"
                        class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50/70 p-4"
                    >
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0 flex-1">
                                <h3 class="text-sm font-semibold text-emerald-950">
                                    Gunakan voucher kompensasi pada pesanan ini
                                </h3>

                                <select
                                    v-if="eligibleVouchersFor(order).length > 1"
                                    :value="chosenVoucherFor(order)?.id"
                                    aria-label="Pilih voucher kompensasi"
                                    class="mt-2 block w-full rounded-lg border-emerald-300 bg-white text-sm text-slate-800 focus:border-emerald-500 focus:ring-emerald-500"
                                    @change="selectedVoucherByOrder[order.id] = Number($event.target.value)"
                                >
                                    <option
                                        v-for="v in eligibleVouchersFor(order)"
                                        :key="v.id"
                                        :value="v.id"
                                    >
                                        Potongan {{ rupiah.format(v.nilai) }} (dari #{{ v.nomor_asal }} · s/d {{ v.berlaku_sampai }} WITA)
                                    </option>
                                </select>

                                <p v-if="chosenVoucherFor(order)" class="mt-1 text-xs text-emerald-900">
                                    Potongan <strong>{{ rupiah.format(chosenVoucherFor(order).nilai) }}</strong>
                                    <br>
                                    Total bayar menjadi
                                    <strong>{{ rupiah.format(Math.max(0, order.subtotal - chosenVoucherFor(order).nilai)) }}</strong>.
                                </p>
                            </div>

                            <button
                                type="button"
                                :disabled="redeemForm.processing"
                                class="shrink-0 rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-800 disabled:opacity-50"
                                @click="applyVoucher(order)"
                            >
                                {{ redeemForm.processing && activeOrderId === order.id ? 'Menerapkan…' : 'Pakai voucher' }}
                            </button>
                        </div>

                        <p
                            v-if="activeOrderId === order.id && (redeemForm.errors.voucher_id || redeemForm.errors.order_id)"
                            role="alert"
                            class="mt-2 text-xs font-medium text-red-700"
                        >
                            {{ redeemForm.errors.voucher_id || redeemForm.errors.order_id }}
                        </p>
                    </section>

                    <section v-if="order.voucher"
                        class="mt-4 rounded-xl border border-slate-200 bg-white p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="text-sm font-semibold text-slate-900">Voucher kompensasi</h3>
                                <p class="mt-1 text-lg font-bold text-slate-900">
                                    {{ rupiah.format(order.voucher.nilai) }}
                                </p>
                            </div>

                            <span class="rounded-full px-3 py-1 text-xs font-semibold"
                                :class="voucherStatuses[order.voucher.status][1]">
                                {{ voucherStatuses[order.voucher.status][0] }}
                            </span>
                        </div>

                        <p class="mt-2 text-sm text-slate-600">
                            Berlaku sampai {{ order.voucher.berlaku_sampai }} WITA.
                        </p>

                        <p v-if="order.voucher.status === 'terbit'" class="mt-1 text-sm text-slate-600">
                            Voucher ini dapat langsung Anda pakai pada pesanan lain yang sudah berstatus Sedang diantar atau Selesai (sebelum diserahterimakan) di halaman ini, atau dibantu staf saat serah terima.
                        </p>
                    </section>

                    <p v-if="petunjuk(order)" class="mt-4 rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700">
                        {{ petunjuk(order) }}
                    </p>

                    <div v-if="order.bisa_dibatalkan" class="mt-4 flex justify-end">
                        <button
                            type="button"
                            class="rounded-lg border border-red-200 bg-red-50 px-3.5 py-2 text-sm font-semibold text-red-700 transition hover:bg-red-100"
                            @click="openCancelModal(order)"
                        >
                            Batalkan pesanan
                        </button>
                    </div>
                </li>
            </ul>

            <nav v-if="prev || next" aria-label="Halaman pesanan"
                class="mt-5 flex justify-end gap-4 text-sm font-semibold text-red-700">
                <Link v-if="prev" :href="prev">Sebelumnya</Link>
                <Link v-if="next" :href="next">Berikutnya</Link>
            </nav>
        </main>

        <Modal
            :show="isCancelModalOpen"
            max-width="md"
            :closeable="!cancelForm.processing"
            @close="closeCancelModal"
        >
            <div v-if="cancelTarget" class="p-6 text-center sm:p-7">
                <div
                    class="mx-auto mb-5 grid size-16 place-items-center rounded-full bg-amber-100 text-amber-600 ring-8 ring-amber-50"
                    aria-hidden="true"
                >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                        stroke-linecap="round" stroke-linejoin="round" class="size-8">
                        <path d="M12 9v4m0 4h.01M10.29 3.86l-7.5 13A2 2 0 0 0 4.5 20h15a2 2 0 0 0 1.71-3.14l-7.5-13a2 2 0 0 0-3.42 0z" />
                    </svg>
                </div>

                <h2 class="text-xl font-bold tracking-tight text-slate-900">
                    {{
                        canStillCancel
                            ? `Batalkan pesanan #${cancelTarget.nomor}?`
                            : `Pesanan #${cancelTarget.nomor} tidak dapat dibatalkan`
                    }}
                </h2>

                <p v-if="canStillCancel" class="mt-2.5 text-sm leading-relaxed text-slate-600">
                    Pesanan yang sudah dibatalkan tidak dapat diproses kembali. Anda dapat membuat pesanan baru kapan saja melalui menu Layanan.
                </p>

                <p
                    v-else-if="activeCancelOrder && statuses[activeCancelOrder.status]"
                    class="mt-2.5 text-sm leading-relaxed text-slate-600"
                >
                    Status pesanan saat ini:
                    <strong class="font-semibold text-slate-900">
                        {{ statuses[activeCancelOrder.status][0] }}
                    </strong>.
                </p>

                <p
                    v-if="cancelErrorMessage"
                    role="alert"
                    class="mt-3 rounded-xl border border-red-200 bg-red-50 px-3.5 py-2.5 text-sm font-medium text-red-800"
                >
                    {{ cancelErrorMessage }}
                </p>

                <div class="mt-6 flex flex-wrap justify-center gap-3">
                    <button
                        type="button"
                        :disabled="cancelForm.processing"
                        class="min-w-28 rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
                        @click="closeCancelModal"
                    >
                        {{ canStillCancel ? 'Kembali' : 'Tutup' }}
                    </button>

                    <button
                        v-if="canStillCancel"
                        type="button"
                        :disabled="cancelForm.processing"
                        class="min-w-28 rounded-xl bg-red-600 px-6 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-red-700 disabled:opacity-50"
                        @click="confirmCancel"
                    >
                        {{ cancelForm.processing ? 'Membatalkan…' : 'Ya, Batalkan' }}
                    </button>
                </div>
            </div>
        </Modal>

        <ChatbotWidget />
        <SweetAlertModal />
    </div>
</template>
