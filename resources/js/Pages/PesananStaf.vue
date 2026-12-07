<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/Components/layout/AdminLayout.vue';
import DashboardForm from '@/Components/layout/DashboardForm.vue';
import DashboardTable from '@/Components/layout/DashboardTable.vue';
import StoreOrderForm from '@/Components/staff/StoreOrderForm.vue';
import { useSweetAlert } from '@/composables/useSweetAlert';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    menu: { type: Object, required: true },
    judul: { type: String, default: 'Pesanan' },
    pesan: { type: String, default: null },
    tabs: { type: Object, default: null },
    tab: { type: String, default: null },
    detail: { type: Object, default: null },
    orderInfo: { type: Object, default: null },
    shoes: { type: Array, default: () => [] },
    locationLogs: { type: Array, default: () => [] },
    payments: { type: Array, default: () => [] },
    teknisiOptions: { type: Object, default: () => ({}) },
    kurirOptions: { type: Object, default: () => ({}) },
    statusPengerjaanOptions: { type: Object, default: () => ({}) },
    urls: { type: Object, default: null },
    urlKembali: { type: String, default: null },
    kolom: { type: Array, default: () => [] },
    baris: { type: Array, default: () => [] },
    prev: { type: String, default: null },
    next: { type: String, default: null },
    forms: { type: Array, default: () => [] },
    filters: { type: Array, default: () => [] },
    filterCepat: { type: String, default: 'semua' },
    urut: { type: String, default: 'deadline_terdekat' },
    quickFilters: { type: Array, default: () => [] },
    storeOrderOptions: { type: Object, default: null },
});

const page = usePage();
const { confirmAction } = useSweetAlert();
const showStoreForm = ref(false);
const expandedLogs = reactive({});
const itemEdits = reactive({});

function initItemEdits(shoes) {
    for (const shoe of shoes ?? []) {
        for (const item of shoe.items ?? []) {
            itemEdits[item.id] = {
                status_pengerjaan: item.status_pengerjaan,
                teknisi_id: item.teknisi_id ? String(item.teknisi_id) : '',
                catatan: '',
            };
        }
    }
}

initItemEdits(props.shoes);
watch(() => props.shoes, (next) => initItemEdits(next), { deep: true });

const filterFields = computed(() => [
    { name: 'tab', type: 'hidden', value: props.tab ?? 'aktif' },
    ...(props.filterCepat && props.filterCepat !== 'semua'
        ? [{ name: 'filter_cepat', type: 'hidden', value: props.filterCepat }]
        : []),
    ...props.filters,
]);

const positionSteps = [
    { key: 'di_cabang_masuk', label: 'Di Cabang Masuk' },
    { key: 'menuju_pusat', label: 'Kurir ke Pusat' },
    { key: 'di_pusat', label: 'Di Pusat Pettarani' },
    { key: 'menuju_cabang', label: 'Kurir ke Cabang' },
    { key: 'di_cabang_siap', label: 'Tiba di Cabang' },
];

const currentStepIndex = computed(() => {
    const idx = positionSteps.findIndex((step) => step.key === props.orderInfo?.posisi_barang);

    return idx >= 0 ? idx : 0;
});

const statusBadgeMap = {
    antre: 'bg-slate-100 text-slate-700',
    dikerjakan: 'bg-indigo-50 text-indigo-700',
    selesai: 'bg-emerald-50 text-emerald-800',
    retur: 'bg-rose-50 text-rose-700',
};

const deadlineBadgeMap = {
    aman: 'bg-emerald-50 text-emerald-800',
    mendekati: 'bg-amber-50 text-amber-800',
    lewat: 'bg-red-50 text-red-700',
};

const paymentBadgeMap = {
    belum_bayar: 'bg-slate-100 text-slate-700',
    menunggu: 'bg-amber-50 text-amber-800',
    lunas: 'bg-emerald-50 text-emerald-800',
    kadaluarsa: 'bg-rose-50 text-rose-700',
    gagal: 'bg-red-50 text-red-700',
};

const gatewayStatusLabel = {
    pending: 'Menunggu',
    paid: 'Lunas',
    expired: 'Kedaluwarsa',
    failed: 'Gagal',
    cancelled: 'Dibatalkan',
};

const cashPayForm = useForm({
    order_id: props.orderInfo?.id ?? '',
});

const syncMidtransForm = useForm({
    order_id: props.orderInfo?.id ?? '',
});

const itemForm = useForm({
    order_item_id: '',
    status_pengerjaan: '',
    teknisi_id: '',
    catatan: '',
});

const positionForm = useForm({
    order_id: props.orderInfo?.id ?? '',
    posisi_barang: '',
    aksi: '',
    kurir_id: '',
    catatan: '',
});

const returForm = useForm({
    order_id: props.orderInfo?.id ?? '',
    item_ids: [],
    alasan: '',
    posisi_tujuan: 'di_cabang_masuk',
});

const activeItemSubmitId = ref(null);
const posisiActions = computed(() => {
    if (!props.orderInfo?.bisa_kelola_operasional) return [];

    const posisi = props.orderInfo.posisi_barang;

    if (posisi === 'di_cabang_masuk') {
        return [
            {
                posisi_barang: 'menuju_pusat',
                aksi: 'kurir_jemput_cabang',
                label: 'Serahkan ke Kurir (Menuju Pusat)',
                needsKurir: true,
                style: 'bg-indigo-600 text-white hover:bg-indigo-700',
            },
            {
                posisi_barang: 'di_pusat',
                aksi: 'tiba_di_pusat',
                label: 'Konfirmasi Tiba di Pusat',
                needsKurir: false,
                style: 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
            },
        ];
    }

    if (posisi === 'menuju_pusat') {
        return [
            {
                posisi_barang: 'di_pusat',
                aksi: 'tiba_di_pusat',
                label: 'Konfirmasi Tiba di Pusat Pettarani',
                needsKurir: false,
                style: 'bg-indigo-600 text-white hover:bg-indigo-700',
            },
        ];
    }

    if (posisi === 'di_pusat') {
        return [
            {
                posisi_barang: 'menuju_cabang',
                aksi: 'kirim_ke_cabang',
                label: 'Konfirmasi Kirim ke Cabang',
                needsKurir: true,
                style: 'bg-indigo-600 text-white hover:bg-indigo-700',
            },
            {
                posisi_barang: 'di_cabang_siap',
                aksi: 'tiba_di_cabang',
                label: 'Konfirmasi Barang Tiba di Cabang',
                needsKurir: false,
                style: 'border border-emerald-300 bg-emerald-50 text-emerald-800 hover:bg-emerald-100',
            },
        ];
    }

    if (posisi === 'menuju_cabang') {
        return [
            {
                posisi_barang: 'di_cabang_siap',
                aksi: 'tiba_di_cabang',
                label: 'Konfirmasi Barang Tiba di Cabang',
                needsKurir: false,
                style: 'bg-emerald-600 text-white hover:bg-emerald-700',
            },
        ];
    }

    return [];
});

function tabUrl(tab) {
    const fields = tab === 'riwayat'
        ? ['q', 'sumber', 'branch_id', 'urut', 'mulai', 'akhir']
        : ['q', 'sumber', 'branch_id', 'urut', 'filter_cepat'];

    const filters = Object.fromEntries(props.filters
        .filter(({ name }) => fields.includes(name))
        .map(({ name, value }) => [name, value]));

    if (tab !== 'riwayat' && props.filterCepat && props.filterCepat !== 'semua') {
        filters.filter_cepat = props.filterCepat;
    }

    return route('staff.pesanan', { tab, ...filters });
}

function applyQuickFilter(key) {
    const currentParams = Object.fromEntries(props.filters
        .filter(({ name, value }) => ['q', 'sumber', 'branch_id', 'urut'].includes(name) && value)
        .map(({ name, value }) => [name, value]));

    router.get(route('staff.pesanan'), {
        tab: 'aktif',
        ...currentParams,
        ...(key !== 'semua' ? { filter_cepat: key } : {}),
    });
}

function submitItemStatus(itemId) {
    if (!props.urls?.itemStatus || itemForm.processing) return;

    const draft = itemEdits[itemId];
    activeItemSubmitId.value = itemId;
    itemForm.order_item_id = itemId;
    itemForm.status_pengerjaan = draft.status_pengerjaan;
    itemForm.teknisi_id = draft.teknisi_id ? Number(draft.teknisi_id) : null;
    itemForm.catatan = draft.catatan;

    itemForm.post(props.urls.itemStatus, {
        preserveScroll: true,
        onSuccess: () => {
            if (itemEdits[itemId]) {
                itemEdits[itemId].catatan = '';
            }
            activeItemSubmitId.value = null;
        },
    });
}

async function submitPosition(action) {
    if (!props.urls?.posisi || !props.orderInfo || positionForm.processing) return;

    const ok = await confirmAction({
        title: `${action.label}?`,
        message: `Pesanan #${props.orderInfo.nomor_pesanan} akan diperbarui status posisinya.`,
        type: 'warning',
        confirmText: 'Ya, Konfirmasi',
        confirmVariant: action.posisi_barang === 'di_cabang_siap' ? 'emerald' : 'indigo',
    });
    if (!ok) return;

    positionForm.order_id = props.orderInfo.id;
    positionForm.posisi_barang = action.posisi_barang;
    positionForm.aksi = action.aksi;

    positionForm.transform((data) => ({
        ...data,
        kurir_id: data.kurir_id ? Number(data.kurir_id) : null,
    })).post(props.urls.posisi, {
        preserveScroll: true,
        onSuccess: () => {
            positionForm.reset('catatan');
        },
    });
}

function toggleReturItem(itemId) {
    const idx = returForm.item_ids.indexOf(itemId);
    if (idx >= 0) {
        returForm.item_ids.splice(idx, 1);
    } else {
        returForm.item_ids.push(itemId);
    }
}

async function confirmCashPayment() {
    if (!props.urls?.bayarTunai || !props.orderInfo || cashPayForm.processing) return;

    const ok = await confirmAction({
        title: 'Konfirmasi Pembayaran Tunai?',
        message: `Pesanan #${props.orderInfo.nomor_pesanan} akan ditandai Lunas (Tunai di Kasir).`,
        type: 'warning',
        confirmText: 'Ya, Tandai Lunas',
        confirmVariant: 'emerald',
    });
    if (!ok) return;

    cashPayForm.order_id = props.orderInfo.id;
    cashPayForm.post(props.urls.bayarTunai, {
        preserveScroll: true,
    });
}

function syncMidtransPayment() {
    if (!props.urls?.sinkronMidtrans || !props.orderInfo || syncMidtransForm.processing) return;

    syncMidtransForm.order_id = props.orderInfo.id;
    syncMidtransForm.post(props.urls.sinkronMidtrans, {
        preserveScroll: true,
    });
}

async function submitRetur() {
    if (!props.urls?.retur || !props.orderInfo || returForm.processing) return;

    const ok = await confirmAction({
        title: 'Kembalikan ke Pusat (Retur)?',
        message: `Pesanan #${props.orderInfo.nomor_pesanan} akan dikembalikan ke Pusat Pettarani dan status treatment terpilih dibuka kembali menjadi Retur.`,
        type: 'warning',
        confirmText: 'Ya, Kembalikan ke Pusat',
        confirmVariant: 'red',
    });
    if (!ok) return;

    returForm.order_id = props.orderInfo.id;
    returForm.post(props.urls.retur, {
        preserveScroll: true,
        onSuccess: () => {
            returForm.reset('item_ids', 'alasan');
        },
    });
}
</script>

<template>
    <div>
        <Head :title="judul" />

        <AdminLayout :menu="menu" bagian="pesanan">
            <div class="space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-950 sm:text-[28px]">
                        {{ judul }}
                    </h1>

                    <button
                        v-if="!detail && storeOrderOptions"
                        type="button"
                        class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700"
                        @click="showStoreForm = !showStoreForm"
                    >
                        {{ showStoreForm ? 'Tutup Form Pesanan Toko' : '+ Buat Pesanan Toko' }}
                    </button>
                </div>

                <p v-if="pesan" role="status"
                    class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
                    {{ pesan }}
                </p>

                <p v-if="page.props.errors?.status || page.props.errors?.order_id || (page.props.errors?.posisi_barang && !positionForm.errors.posisi_barang)"
                    role="alert"
                    class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
                    {{ page.props.errors.status || page.props.errors.order_id || page.props.errors.posisi_barang }}
                </p>

                <section v-if="!detail && storeOrderOptions && showStoreForm"
                    class="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 class="mb-4 text-base font-semibold text-slate-900">
                        Input Pesanan Toko (Multi-Sepatu &amp; Multi-Treatment)
                    </h2>
                    <StoreOrderForm :options="storeOrderOptions" />
                </section>

                <nav v-if="tabs" aria-label="Bagian pesanan"
                    class="flex flex-wrap gap-1 rounded-xl border border-slate-200 bg-white p-1.5">
                    <Link v-for="(label, key) in tabs" :key="key" :href="tabUrl(key)"
                        :aria-current="tab === key ? 'page' : undefined"
                        class="rounded-lg px-4 py-2 text-sm font-semibold transition-colors"
                        :class="tab === key ? 'bg-indigo-50 text-indigo-700' : 'text-slate-600 hover:bg-slate-100'">
                        {{ label }}
                    </Link>
                </nav>

                <div v-if="!detail && quickFilters.length" class="flex flex-wrap gap-2">
                    <button
                        v-for="qf in quickFilters"
                        :key="qf.key"
                        type="button"
                        class="inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition"
                        :class="filterCepat === qf.key
                            ? 'border-indigo-600 bg-indigo-600 text-white'
                            : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
                        @click="applyQuickFilter(qf.key)"
                    >
                        <span>{{ qf.label }}</span>
                        <span
                            class="rounded-full px-2 py-0.5 text-[11px]"
                            :class="filterCepat === qf.key ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700'"
                        >
                            {{ qf.count }}
                        </span>
                    </button>
                </div>

                <section v-if="filters.length" class="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 class="mb-4 font-semibold">Filter &amp; urutkan pesanan</h2>

                    <DashboardForm
                        :key="JSON.stringify(filterFields)"
                        :fields="filterFields"
                        :url="route('staff.pesanan')"
                        method="get"
                        label="Terapkan filter"
                    />

                    <Link :href="route('staff.pesanan', { tab })"
                        class="mt-3 inline-block text-sm font-semibold text-indigo-700 hover:underline">
                        Reset filter
                    </Link>
                </section>

                <section v-if="detail" class="rounded-2xl border border-slate-200 bg-white p-5">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <Link :href="urlKembali || route('staff.pesanan')"
                            class="inline-flex text-sm font-semibold text-indigo-700 hover:underline">
                            ← Kembali ke daftar
                        </Link>

                        <div v-if="orderInfo" class="flex flex-wrap items-center gap-2">
                            <span
                                v-if="orderInfo.deadline_key"
                                class="rounded-full px-3 py-1 text-xs font-semibold"
                                :class="deadlineBadgeMap[orderInfo.deadline_key]"
                            >
                                {{ orderInfo.deadline_label }}
                            </span>
                            <span class="rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700">
                                {{ orderInfo.posisi_label }}
                            </span>
                            <span
                                v-if="orderInfo.status_pembayaran"
                                class="rounded-full px-3 py-1 text-xs font-semibold"
                                :class="paymentBadgeMap[orderInfo.status_pembayaran] ?? 'bg-slate-100 text-slate-700'"
                            >
                                {{ orderInfo.status_pembayaran_label }}
                            </span>
                        </div>
                    </div>

                    <dl class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                        <div v-for="(value, label) in detail" :key="label" class="min-w-0">
                            <dt class="text-sm text-slate-600">{{ label }}</dt>
                            <dd class="mt-1 wrap-break-word text-sm font-semibold">
                                {{ value === '' || value == null ? '—' : value }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <!-- Detail Sepatu & Status Per Treatment -->
                <section v-if="detail && shoes.length" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-base font-semibold text-slate-900">
                                Daftar Sepatu &amp; Status Per Treatment
                            </h2>
                            <p class="text-xs text-slate-600">
                                Setiap treatment diperbarui terpisah dan tidak tertimpa saat status pesanan berubah.
                            </p>
                        </div>

                        <span
                            v-if="orderInfo"
                            class="rounded-full px-3 py-1 text-xs font-semibold"
                            :class="orderInfo.semua_selesai ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800'"
                        >
                            {{ orderInfo.semua_selesai ? 'QC Lengkap: Semua Treatment Selesai' : 'Masih Ada Treatment Belum Selesai' }}
                        </span>
                    </div>

                    <div v-if="orderInfo && !orderInfo.semua_selesai && orderInfo.belum_selesai_summary"
                        class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
                        <strong>Belum selesai:</strong> {{ orderInfo.belum_selesai_summary }}
                    </div>

                    <div v-for="shoe in shoes" :key="shoe.id ?? shoe.label"
                        class="rounded-xl border border-slate-200 bg-slate-50/50 p-4">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2.5">
                            <div>
                                <h3 class="text-sm font-semibold text-slate-900">
                                    {{ shoe.label }}
                                    <span v-if="shoe.warna" class="font-normal text-slate-600">({{ shoe.warna }})</span>
                                </h3>
                                <p v-if="shoe.catatan" class="text-xs text-slate-600">{{ shoe.catatan }}</p>
                            </div>
                            <span class="text-xs font-medium text-slate-500">
                                {{ shoe.items.length }} treatment
                            </span>
                        </div>

                        <div class="space-y-3">
                            <div v-for="item in shoe.items" :key="item.id"
                                class="rounded-xl border border-slate-200 bg-white p-3.5">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-semibold text-slate-900">{{ item.service_nama }}</span>
                                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                                :class="statusBadgeMap[item.status_pengerjaan] || 'bg-slate-100 text-slate-700'">
                                                {{ item.status_label }}
                                            </span>
                                        </div>
                                        <p class="mt-1 text-xs text-slate-600">
                                            Harga: <strong>{{ item.harga_format }}</strong>
                                            · Teknisi: <strong>{{ item.teknisi_nama }}</strong>
                                            · Selesai: <strong>{{ item.tanggal_selesai }}</strong>
                                        </p>
                                    </div>

                                    <button
                                        v-if="item.logs && item.logs.length"
                                        type="button"
                                        class="text-xs font-semibold text-indigo-700 hover:underline"
                                        @click="expandedLogs[item.id] = !expandedLogs[item.id]"
                                    >
                                        {{ expandedLogs[item.id] ? 'Tutup riwayat' : `Riwayat (${item.logs.length})` }}
                                    </button>
                                </div>

                                <div v-if="orderInfo?.bisa_update_treatment && itemEdits[item.id]"
                                    class="mt-3 grid gap-2.5 border-t border-slate-100 pt-3 sm:grid-cols-4">
                                    <label class="block text-xs font-medium text-slate-700">
                                        <span>Status treatment</span>
                                        <select
                                            v-model="itemEdits[item.id].status_pengerjaan"
                                            class="mt-1 block w-full rounded-lg border-slate-200 text-xs text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                                        >
                                            <option v-for="(label, val) in statusPengerjaanOptions" :key="val" :value="val">
                                                {{ label }}
                                            </option>
                                        </select>
                                    </label>

                                    <label class="block text-xs font-medium text-slate-700">
                                        <span>Teknisi</span>
                                        <select
                                            v-model="itemEdits[item.id].teknisi_id"
                                            class="mt-1 block w-full rounded-lg border-slate-200 text-xs text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                                        >
                                            <option v-for="(label, val) in teknisiOptions" :key="val" :value="String(val)">
                                                {{ label }}
                                            </option>
                                        </select>
                                    </label>

                                    <label class="block text-xs font-medium text-slate-700">
                                        <span>Catatan progres (opsional)</span>
                                        <input
                                            v-model="itemEdits[item.id].catatan"
                                            type="text"
                                            maxlength="255"
                                            placeholder="Catatan teknisi/QC"
                                            class="mt-1 block w-full rounded-lg border-slate-200 text-xs text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                                        />
                                    </label>

                                    <div class="flex items-end">
                                        <button
                                            type="button"
                                            :disabled="itemForm.processing"
                                            class="w-full rounded-lg bg-indigo-600 px-3 py-2 text-xs font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"
                                            @click="submitItemStatus(item.id)"
                                        >
                                            {{ itemForm.processing && activeItemSubmitId === item.id ? 'Menyimpan…' : 'Simpan treatment' }}
                                        </button>
                                    </div>
                                </div>

                                <p v-if="activeItemSubmitId === item.id && itemForm.errors.status_pengerjaan"
                                    role="alert"
                                    class="mt-2 text-xs font-medium text-red-700">
                                    {{ itemForm.errors.status_pengerjaan }}
                                </p>

                                <ul v-if="expandedLogs[item.id] && item.logs?.length"
                                    class="mt-3 space-y-1.5 border-t border-slate-100 pt-2.5 text-xs text-slate-600">
                                    <li v-for="log in item.logs" :key="log.id" class="flex flex-wrap justify-between gap-2">
                                        <span>
                                            <strong>{{ log.status }}</strong> · {{ log.oleh }}
                                            <template v-if="log.catatan"> — {{ log.catatan }}</template>
                                        </span>
                                        <span class="text-slate-500">{{ log.waktu }} WITA</span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Pelacakan Posisi Barang & Konfirmasi Serah Terima + Retur -->
                <section v-if="detail && orderInfo" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">
                            Pelacakan Posisi Barang (Cabang ↔ Kurir ↔ Pusat)
                        </h2>
                        <p class="text-xs text-slate-600">
                            Posisi logistik internal terpisah dari status pengerjaan treatment dan metode serah terima ke pelanggan.
                        </p>
                    </div>

                    <ol class="grid gap-2 sm:grid-cols-5">
                        <li
                            v-for="(step, idx) in positionSteps"
                            :key="step.key"
                            class="rounded-xl border px-3 py-2.5 text-xs font-semibold"
                            :class="idx < currentStepIndex
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                                : idx === currentStepIndex
                                    ? 'border-indigo-500 bg-indigo-50 text-indigo-800 ring-1 ring-indigo-500'
                                    : 'border-slate-200 bg-slate-50 text-slate-500'"
                        >
                            <span class="block text-[10px] uppercase tracking-wider opacity-75">Tahap {{ idx + 1 }}</span>
                            <span>{{ step.label }}</span>
                        </li>
                    </ol>

                    <p v-if="orderInfo.status === 'dipesan'"
                        class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-medium text-amber-900">
                        Terima pesanan terlebih dahulu melalui form <strong>Terima pesanan</strong> di bawah sebelum memindahkan posisi barang atau memperbarui status treatment.
                    </p>

                    <div v-if="posisiActions.length" class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                        <h3 class="mb-3 text-sm font-semibold text-slate-900">Konfirmasi Serah Terima &amp; Perpindahan</h3>

                        <div class="mb-3 grid gap-3 sm:grid-cols-2">
                            <label v-if="posisiActions.some((a) => a.needsKurir)" class="block text-xs font-medium text-slate-700">
                                <span>Kurir yang membawa (opsional)</span>
                                <select
                                    v-model="positionForm.kurir_id"
                                    class="mt-1 block w-full rounded-lg border-slate-200 bg-white text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                                >
                                    <option v-for="(label, val) in kurirOptions" :key="val" :value="String(val)">
                                        {{ label }}
                                    </option>
                                </select>
                            </label>

                            <label class="block text-xs font-medium text-slate-700">
                                <span>Catatan serah terima (opsional)</span>
                                <input
                                    v-model="positionForm.catatan"
                                    type="text"
                                    maxlength="255"
                                    placeholder="Contoh: Kondisi fisik sudah dicek lengkap"
                                    class="mt-1 block w-full rounded-lg border-slate-200 bg-white text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                                />
                            </label>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="act in posisiActions"
                                :key="act.aksi"
                                type="button"
                                :disabled="positionForm.processing"
                                class="rounded-lg px-4 py-2 text-xs font-semibold transition disabled:opacity-50"
                                :class="act.style"
                                @click="submitPosition(act)"
                            >
                                {{ act.label }}
                            </button>
                        </div>

                        <p v-if="positionForm.errors.posisi_barang" role="alert"
                            class="mt-2 text-xs font-medium text-red-700">
                            {{ positionForm.errors.posisi_barang }}
                        </p>
                    </div>

                    <!-- Retur ke Pusat -->
                    <div v-if="orderInfo.bisa_retur" class="rounded-xl border border-rose-200 bg-rose-50/50 p-4">
                        <h3 class="text-sm font-semibold text-rose-950">
                            Kembalikan ke Pusat (Retur)
                        </h3>
                        <p class="mt-1 text-xs text-rose-900/80">
                            Jika ditemukan treatment terlewat atau hasil kurang rapi saat tiba di cabang, pilih treatment terkait untuk dikembalikan ke Pusat Pettarani.
                        </p>

                        <div class="mt-3 space-y-2">
                            <div v-for="shoe in shoes" :key="`retur-${shoe.label}`" class="space-y-1.5">
                                <p class="text-xs font-semibold text-slate-700">{{ shoe.label }}</p>
                                <div class="flex flex-wrap gap-2">
                                    <label
                                        v-for="item in shoe.items"
                                        :key="`retur-item-${item.id}`"
                                        class="flex cursor-pointer items-center gap-2 rounded-lg border bg-white px-3 py-1.5 text-xs"
                                        :class="returForm.item_ids.includes(item.id) ? 'border-rose-500 ring-1 ring-rose-500' : 'border-slate-200'"
                                    >
                                        <input
                                            type="checkbox"
                                            :checked="returForm.item_ids.includes(item.id)"
                                            class="rounded border-slate-300 text-rose-600 focus:ring-rose-500"
                                            @change="toggleReturItem(item.id)"
                                        />
                                        <span>{{ item.service_nama }} ({{ item.status_label }})</span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            <label class="block text-xs font-medium text-slate-700">
                                <span>Alasan retur</span>
                                <input
                                    v-model="returForm.alasan"
                                    type="text"
                                    maxlength="255"
                                    placeholder="Contoh: Bagian repaint di tumit belum merata"
                                    class="mt-1 block w-full rounded-lg border-slate-200 bg-white text-sm text-slate-900 focus:border-rose-500 focus:ring-rose-500"
                                />
                            </label>

                            <label class="block text-xs font-medium text-slate-700">
                                <span>Posisi pengembalian</span>
                                <select
                                    v-model="returForm.posisi_tujuan"
                                    class="mt-1 block w-full rounded-lg border-slate-200 bg-white text-sm text-slate-900 focus:border-rose-500 focus:ring-rose-500"
                                >
                                    <option value="di_cabang_masuk">Di Cabang – Menunggu Kurir ke Pusat</option>
                                    <option value="menuju_pusat">Langsung Dibawa Kurir ke Pusat</option>
                                </select>
                            </label>
                        </div>

                        <p v-if="returForm.errors.item_ids || returForm.errors.alasan" role="alert"
                            class="mt-2 text-xs font-medium text-red-700">
                            {{ returForm.errors.item_ids || returForm.errors.alasan }}
                        </p>

                        <div class="mt-3">
                            <button
                                type="button"
                                :disabled="returForm.processing || !returForm.item_ids.length"
                                class="rounded-lg bg-rose-700 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-800 disabled:opacity-50"
                                @click="submitRetur"
                            >
                                {{ returForm.processing ? 'Memproses retur…' : 'Kembalikan ke Pusat (Retur)' }}
                            </button>
                        </div>
                    </div>

                    <div v-if="locationLogs.length" class="border-t border-slate-100 pt-3">
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Log Perpindahan Barang
                        </h3>
                        <ul class="space-y-2 text-xs text-slate-700">
                            <li v-for="log in locationLogs" :key="log.id"
                                class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2">
                                <span>
                                    <template v-if="log.posisi_dari">
                                        {{ log.posisi_dari }} →
                                    </template>
                                    <strong>{{ log.posisi_ke }}</strong>
                                    · oleh <strong>{{ log.oleh }}</strong>
                                    <template v-if="log.kurir"> (Kurir: {{ log.kurir }})</template>
                                    <template v-if="log.catatan"> — {{ log.catatan }}</template>
                                </span>
                                <span class="text-slate-500">{{ log.waktu }} WITA</span>
                            </li>
                        </ul>
                    </div>
                </section>

                <!-- Pembayaran -->
                <section
                    v-if="detail && orderInfo && (orderInfo.bisa_konfirmasi_tunai || orderInfo.bisa_sinkron_midtrans || payments.length)"
                    class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5"
                >
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-base font-semibold text-slate-900">Pembayaran Pesanan</h2>
                            <p class="text-xs text-slate-600">
                                Status saat ini: <strong>{{ orderInfo.status_pembayaran_label }}</strong>
                                <template v-if="orderInfo.metode_pembayaran_label && orderInfo.metode_pembayaran_label !== '—'">
                                    · Metode: <strong>{{ orderInfo.metode_pembayaran_label }}</strong>
                                </template>
                            </p>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <button
                                v-if="orderInfo.bisa_sinkron_midtrans"
                                type="button"
                                :disabled="syncMidtransForm.processing"
                                class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
                                @click="syncMidtransPayment"
                            >
                                {{ syncMidtransForm.processing ? 'Memeriksa…' : 'Cek Status Midtrans' }}
                            </button>

                            <button
                                v-if="orderInfo.bisa_konfirmasi_tunai"
                                type="button"
                                :disabled="cashPayForm.processing"
                                class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-emerald-700 disabled:opacity-50"
                                @click="confirmCashPayment"
                            >
                                {{ cashPayForm.processing ? 'Menyimpan…' : 'Konfirmasi Lunas (Tunai)' }}
                            </button>
                        </div>
                    </div>

                    <p
                        v-if="cashPayForm.errors.payment || syncMidtransForm.errors.payment"
                        role="alert"
                        class="text-xs font-medium text-red-700"
                    >
                        {{ cashPayForm.errors.payment || syncMidtransForm.errors.payment }}
                    </p>

                    <div v-if="payments.length" class="border-t border-slate-100 pt-3">
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Riwayat Transaksi Pembayaran
                        </h3>
                        <ul class="space-y-2 text-xs text-slate-700">
                            <li
                                v-for="pay in payments"
                                :key="pay.id"
                                class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                            >
                                <span>
                                    <strong class="font-mono">{{ pay.gateway_order_id }}</strong>
                                    · {{ pay.payment_type_label }}
                                    · <strong>{{ pay.gross_amount_format }}</strong>
                                    · {{ gatewayStatusLabel[pay.status] ?? pay.status }}
                                    <template v-if="pay.dicatat_oleh"> · oleh {{ pay.dicatat_oleh }}</template>
                                </span>
                                <span class="text-slate-500">{{ pay.paid_at !== '—' ? pay.paid_at : pay.created_at }} WITA</span>
                            </li>
                        </ul>
                    </div>
                </section>

                <section v-for="form in forms" :key="JSON.stringify(form)"
                    class="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 class="mb-4 font-semibold">{{ form.judul }}</h2>
                    <DashboardForm :fields="form.fields" :url="form.url" />
                </section>

                <DashboardTable v-if="kolom.length"
                    :title="tabs?.[tab] ?? 'Daftar pesanan'"
                    :kolom="kolom"
                    :baris="baris"
                    :prev="prev"
                    :next="next"
                />
            </div>
        </AdminLayout>
    </div>
</template>
