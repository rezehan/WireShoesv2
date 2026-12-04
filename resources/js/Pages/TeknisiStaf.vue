<script setup>
import { reactive, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/Components/layout/AdminLayout.vue';
import { useSweetAlert } from '@/composables/useSweetAlert';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    menu: { type: Object, required: true },
    judul: { type: String, default: 'Kerja Teknisi' },
    pesan: { type: String, default: null },
    filter: { type: String, default: 'semua' },
    q: { type: String, default: '' },
    summary: { type: Object, required: true },
    orders: { type: Array, default: () => [] },
    urls: { type: Object, required: true },
});

const page = usePage();
const { confirmAction } = useSweetAlert();
const searchQuery = ref(props.q ?? '');
const notesByItem = reactive({});
const activeItemId = ref(null);
const activeOrderId = ref(null);

const itemForm = useForm({
    order_item_id: '',
    status_pengerjaan: '',
    catatan: '',
});

const positionForm = useForm({
    order_id: '',
    posisi_barang: '',
    aksi: '',
    catatan: '',
});

const filterTabs = [
    { key: 'semua', label: 'Di Pusat', countKey: 'di_pusat' },
    { key: 'mepet', label: 'Mepet / Lewat Deadline', countKey: 'mepet' },
    { key: 'retur', label: 'Retur', countKey: 'retur' },
    { key: 'siap_kirim', label: 'Siap Kirim ke Cabang', countKey: 'siap_kirim' },
    { key: 'menuju_pusat', label: 'Sedang Menuju Pusat', countKey: 'menuju_pusat' },
];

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

function changeFilter(nextFilter) {
    router.get(props.urls.index, {
        filter: nextFilter,
        ...(searchQuery.value.trim() ? { q: searchQuery.value.trim() } : {}),
    });
}

function submitSearch() {
    changeFilter(props.filter);
}

function setTreatmentStatus(itemId, statusPengerjaan) {
    if (itemForm.processing) return;

    activeItemId.value = itemId;
    itemForm.order_item_id = itemId;
    itemForm.status_pengerjaan = statusPengerjaan;
    itemForm.catatan = notesByItem[itemId] ?? '';

    itemForm.post(props.urls.itemStatus, {
        preserveScroll: true,
        onSuccess: () => {
            notesByItem[itemId] = '';
            activeItemId.value = null;
        },
    });
}

async function confirmPosition(orderId, posisiBarang, aksi) {
    if (positionForm.processing) return;

    const order = props.orders.find((item) => item.id === orderId);
    const labelMap = {
        di_pusat: 'Konfirmasi Tiba di Pusat?',
        di_cabang_siap: 'Konfirmasi Siap Diambil (Pusat)?',
        menuju_cabang: 'Konfirmasi Kirim ke Cabang?',
    };
    const ok = await confirmAction({
        title: labelMap[posisiBarang] ?? 'Konfirmasi Posisi Barang?',
        message: order
            ? `Pesanan #${order.nomor_pesanan} (${order.cabang}) akan diperbarui posisinya.`
            : 'Posisi barang pesanan ini akan diperbarui.',
        type: 'warning',
        confirmText: 'Ya, Konfirmasi',
        confirmVariant: posisiBarang === 'di_pusat' ? 'indigo' : 'emerald',
    });
    if (!ok) return;

    activeOrderId.value = orderId;
    positionForm.order_id = orderId;
    positionForm.posisi_barang = posisiBarang;
    positionForm.aksi = aksi;

    positionForm.post(props.urls.posisi, {
        preserveScroll: true,
        onSuccess: () => {
            activeOrderId.value = null;
        },
    });
}

function latestReturNote(item) {
    const logs = item.logs ?? [];

    for (let i = logs.length - 1; i >= 0; i -= 1) {
        if (logs[i]?.catatan) {
            return logs[i].catatan;
        }
    }

    return null;
}
</script>

<template>
    <div>
        <Head :title="judul" />

        <AdminLayout :menu="menu" bagian="teknisi">
            <div class="space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 class="text-2xl font-semibold tracking-tight text-slate-950 sm:text-[28px]">
                            {{ judul }}
                        </h1>
                        <p class="text-sm text-slate-600">
                            Workshop Pusat Pettarani · Urut berdasarkan deadline terdekat.
                        </p>
                    </div>

                    <form class="flex gap-2" @submit.prevent="submitSearch">
                        <input
                            v-model="searchQuery"
                            type="search"
                            maxlength="30"
                            placeholder="Cari nomor pesanan…"
                            class="rounded-xl border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                        />
                        <button
                            type="submit"
                            class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800"
                        >
                            Cari
                        </button>
                    </form>
                </div>

                <p v-if="pesan" role="status"
                    class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
                    {{ pesan }}
                </p>

                <p v-if="page.props.errors?.posisi_barang || page.props.errors?.status_pengerjaan" role="alert"
                    class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
                    {{ page.props.errors.posisi_barang || page.props.errors.status_pengerjaan }}
                </p>

                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="tab in filterTabs"
                        :key="tab.key"
                        type="button"
                        class="inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition"
                        :class="filter === tab.key
                            ? 'border-indigo-600 bg-indigo-600 text-white'
                            : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
                        @click="changeFilter(tab.key)"
                    >
                        <span>{{ tab.label }}</span>
                        <span
                            class="rounded-full px-2 py-0.5 text-[11px]"
                            :class="filter === tab.key ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700'"
                        >
                            {{ summary[tab.countKey] ?? 0 }}
                        </span>
                    </button>
                </div>

                <div v-if="!orders.length" class="rounded-2xl border border-slate-200 bg-white p-6 text-sm text-slate-600">
                    Tidak ada pesanan pada filter ini.
                </div>

                <div v-else class="space-y-4">
                    <article
                        v-for="order in orders"
                        :key="order.id"
                        class="rounded-2xl border bg-white p-5 shadow-xs"
                        :class="order.ada_retur
                            ? 'border-rose-300'
                            : order.deadline_key === 'lewat'
                                ? 'border-red-300'
                                : 'border-slate-200'"
                    >
                        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-base font-bold text-slate-900">#{{ order.nomor_pesanan }}</h2>
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                                        {{ order.cabang }}
                                    </span>
                                    <span v-if="order.ada_retur"
                                        class="rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-semibold text-rose-800">
                                        Ada Retur
                                    </span>
                                </div>
                                <p class="mt-1 text-xs text-slate-600">
                                    Pelanggan: <strong>{{ order.pelanggan }}</strong>
                                    · Estimasi selesai: <strong>{{ order.estimasi_selesai }} WITA</strong>
                                    · Status order: <strong>{{ order.status_label }}</strong>
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    v-if="order.deadline_key"
                                    class="rounded-full px-3 py-1 text-xs font-semibold"
                                    :class="deadlineBadgeMap[order.deadline_key]"
                                >
                                    {{ order.deadline_label }}
                                </span>
                                <span class="rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700">
                                    {{ order.posisi_label }}
                                </span>
                            </div>
                        </div>

                        <div class="mt-4 space-y-3">
                            <div v-for="shoe in order.shoes" :key="shoe.id ?? shoe.label"
                                class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                                <p class="mb-2 text-xs font-bold uppercase tracking-wider text-slate-600">
                                    {{ shoe.label }}
                                    <span v-if="shoe.warna" class="font-normal">({{ shoe.warna }})</span>
                                </p>

                                <div class="space-y-2.5">
                                    <div v-for="item in shoe.items" :key="item.id"
                                        class="flex flex-col gap-2.5 rounded-lg border border-slate-200 bg-white p-3 lg:flex-row lg:items-center lg:justify-between">
                                        <div>
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="text-sm font-semibold text-slate-900">{{ item.service_nama }}</span>
                                                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                                    :class="statusBadgeMap[item.status_pengerjaan] || 'bg-slate-100 text-slate-700'">
                                                    {{ item.status_label }}
                                                </span>
                                            </div>
                                            <p class="mt-0.5 text-xs text-slate-500">
                                                Teknisi: {{ item.teknisi_nama }}
                                                <template v-if="item.tanggal_selesai !== '—'">
                                                    · Selesai {{ item.tanggal_selesai }} WITA
                                                </template>
                                            </p>
                                            <p v-if="item.status_pengerjaan === 'retur' && latestReturNote(item)"
                                                class="mt-1.5 rounded-md border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-medium text-rose-800">
                                                {{ latestReturNote(item) }}
                                            </p>
                                        </div>

                                        <div v-if="order.bisa_update_treatment" class="flex flex-wrap items-center gap-2">
                                            <input
                                                v-model="notesByItem[item.id]"
                                                type="text"
                                                maxlength="255"
                                                placeholder="Catatan (opsional)"
                                                class="w-44 rounded-lg border-slate-200 text-xs text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                                            />
                                            <button
                                                v-for="opt in [
                                                    { key: 'antre', label: 'Antre' },
                                                    { key: 'dikerjakan', label: 'Dikerjakan' },
                                                    { key: 'selesai', label: 'Selesai' },
                                                ]"
                                                :key="opt.key"
                                                type="button"
                                                :disabled="itemForm.processing"
                                                class="rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition disabled:opacity-50"
                                                :class="item.status_pengerjaan === opt.key
                                                    ? 'border-indigo-600 bg-indigo-600 text-white'
                                                    : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-100'"
                                                @click="setTreatmentStatus(item.id, opt.key)"
                                            >
                                                {{ opt.label }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
                            <p v-if="order.posisi_barang === 'di_pusat' && !order.siap_kirim"
                                class="text-xs text-amber-800">
                                {{ order.cabang_is_pusat ? 'Belum siap diambil:' : 'Belum siap dikirim ke cabang:' }}
                                <strong>{{ order.belum_selesai_summary }}</strong>
                            </p>
                            <p v-else class="text-xs text-emerald-800">
                                {{
                                    order.posisi_barang === 'di_pusat'
                                        ? (order.cabang_is_pusat
                                            ? 'Semua treatment selesai. Siap ditandai siap diambil di cabang pusat.'
                                            : 'Semua treatment selesai. Siap diserahkan ke kurir.')
                                        : 'Sedang menuju Pusat Pettarani.'
                                }}
                            </p>

                            <button
                                v-if="order.posisi_barang === 'menuju_pusat'"
                                type="button"
                                :disabled="positionForm.processing"
                                class="rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"
                                @click="confirmPosition(order.id, 'di_pusat', 'tiba_di_pusat')"
                            >
                                Konfirmasi Tiba di Pusat
                            </button>

                            <button
                                v-else-if="order.posisi_barang === 'di_pusat' && order.cabang_is_pusat"
                                type="button"
                                :disabled="positionForm.processing || !order.siap_kirim"
                                class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                                @click="confirmPosition(order.id, 'di_cabang_siap', 'siap_di_pusat')"
                            >
                                Konfirmasi Siap Diambil (Pusat)
                            </button>

                            <button
                                v-else-if="order.posisi_barang === 'di_pusat'"
                                type="button"
                                :disabled="positionForm.processing || !order.siap_kirim"
                                class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                                @click="confirmPosition(order.id, 'menuju_cabang', 'kirim_ke_cabang')"
                            >
                                Konfirmasi Kirim ke Cabang
                            </button>
                        </div>
                    </article>
                </div>
            </div>
        </AdminLayout>
    </div>
</template>
