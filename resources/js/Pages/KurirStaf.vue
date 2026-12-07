<script setup>
import { reactive, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/Components/layout/AdminLayout.vue';
import { useSweetAlert } from '@/composables/useSweetAlert';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    menu: { type: Object, required: true },
    judul: { type: String, default: 'Tugas Kurir' },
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
const notesByOrder = reactive({});

const positionForm = useForm({
    order_id: '',
    posisi_barang: '',
    aksi: '',
    catatan: '',
});

const filterTabs = [
    { key: 'semua', label: 'Semua Tugas' },
    { key: 'jemput_cabang', label: 'Jemput dari Cabang', countKey: 'jemput_cabang' },
    { key: 'ke_pusat', label: 'Dibawa ke Pusat', countKey: 'ke_pusat' },
    { key: 'antar_cabang', label: 'Siap dari Pusat', countKey: 'antar_cabang' },
    { key: 'menuju_cabang', label: 'Antar ke Cabang', countKey: 'menuju_cabang' },
];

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

function nextActionFor(order) {
    switch (order.posisi_barang) {
        case 'di_cabang_masuk':
            return {
                posisi_barang: 'menuju_pusat',
                aksi: 'kurir_jemput_cabang',
                label: 'Ambil dari Cabang (Bawa ke Pusat)',
                disabled: false,
                style: 'bg-indigo-600 text-white hover:bg-indigo-700',
            };
        case 'menuju_pusat':
            return {
                posisi_barang: 'di_pusat',
                aksi: 'tiba_di_pusat',
                label: 'Serahkan di Pusat Pettarani',
                disabled: false,
                style: 'bg-sky-600 text-white hover:bg-sky-700',
            };
        case 'di_pusat':
            return {
                posisi_barang: 'menuju_cabang',
                aksi: 'kirim_ke_cabang',
                label: 'Ambil dari Pusat (Antar ke Cabang)',
                disabled: !order.semua_selesai,
                style: 'bg-indigo-600 text-white hover:bg-indigo-700',
            };
        case 'menuju_cabang':
            return {
                posisi_barang: 'di_cabang_siap',
                aksi: 'tiba_di_cabang',
                label: 'Konfirmasi Barang Tiba di Cabang',
                disabled: !order.semua_selesai,
                style: 'bg-emerald-600 text-white hover:bg-emerald-700',
            };
        default:
            return null;
    }
}

async function confirmHandover(order) {
    const action = nextActionFor(order);
    if (!action || action.disabled || positionForm.processing) return;

    const ok = await confirmAction({
        title: `${action.label}?`,
        message: `Konfirmasi serah terima untuk pesanan #${order.nomor_pesanan} (${order.cabang}).`,
        type: 'warning',
        confirmText: 'Ya, Konfirmasi',
        confirmVariant: action.posisi_barang === 'di_cabang_siap' ? 'emerald' : 'indigo',
    });
    if (!ok) return;

    positionForm.order_id = order.id;
    positionForm.posisi_barang = action.posisi_barang;
    positionForm.aksi = action.aksi;
    positionForm.catatan = notesByOrder[order.id] ?? '';

    positionForm.post(props.urls.posisi, {
        preserveScroll: true,
        onSuccess: () => {
            notesByOrder[order.id] = '';
        },
    });
}
</script>

<template>
    <div>
        <Head :title="judul" />

        <AdminLayout :menu="menu" bagian="kurir">
            <div class="space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 class="text-2xl font-semibold tracking-tight text-slate-950 sm:text-[28px]">
                            {{ judul }}
                        </h1>
                        <p class="text-sm text-slate-600">
                            Antar-jemput sepatu Cabang ↔ Pusat Pettarani · Urut deadline terdekat.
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

                <p v-if="page.props.errors?.posisi_barang" role="alert"
                    class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
                    {{ page.props.errors.posisi_barang }}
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
                            v-if="tab.countKey"
                            class="rounded-full px-2 py-0.5 text-[11px]"
                            :class="filter === tab.key ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700'"
                        >
                            {{ summary[tab.countKey] ?? 0 }}
                        </span>
                    </button>
                </div>

                <div v-if="!orders.length" class="rounded-2xl border border-slate-200 bg-white p-6 text-sm text-slate-600">
                    Tidak ada tugas kurir pada filter ini.
                </div>

                <div v-else class="grid gap-4 lg:grid-cols-2">
                    <article
                        v-for="order in orders"
                        :key="order.id"
                        class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                    >
                        <div>
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <h2 class="text-base font-bold text-slate-900">#{{ order.nomor_pesanan }}</h2>
                                    <p class="mt-0.5 text-xs text-slate-600">
                                        Cabang: <strong>{{ order.cabang }}</strong>
                                        · Pelanggan: <strong>{{ order.pelanggan }}</strong>
                                    </p>
                                    <p v-if="order.alamat_cabang" class="text-xs text-slate-500">
                                        {{ order.alamat_cabang }}
                                    </p>
                                </div>

                                <div class="flex flex-wrap gap-1.5">
                                    <span
                                        v-if="order.deadline_key"
                                        class="rounded-full px-2.5 py-1 text-xs font-semibold"
                                        :class="deadlineBadgeMap[order.deadline_key]"
                                    >
                                        {{ order.deadline_label }}
                                    </span>
                                    <span class="rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700">
                                        {{ order.posisi_label }}
                                    </span>
                                </div>
                            </div>

                            <div class="mt-3 rounded-xl bg-slate-50 p-3 text-xs text-slate-700">
                                <p>
                                    Muatan: <strong>{{ order.jumlah_sepatu }} sepatu</strong> ·
                                    <strong>{{ order.jumlah_treatment }} treatment</strong>
                                    · Estimasi: <strong>{{ order.estimasi_selesai }} WITA</strong>
                                </p>
                                <p v-if="!order.semua_selesai && order.posisi_barang === 'di_pusat'"
                                    class="mt-1 text-amber-800">
                                    QC belum lengkap: {{ order.belum_selesai_summary }}
                                </p>
                            </div>
                        </div>

                        <div v-if="nextActionFor(order)" class="mt-4 flex flex-col gap-2 border-t border-slate-100 pt-3 sm:flex-row">
                            <input
                                v-model="notesByOrder[order.id]"
                                type="text"
                                maxlength="255"
                                placeholder="Catatan serah terima (opsional)"
                                class="flex-1 rounded-lg border-slate-200 text-xs text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                            />
                            <button
                                type="button"
                                :disabled="positionForm.processing || nextActionFor(order).disabled"
                                class="rounded-lg px-4 py-2 text-xs font-semibold transition disabled:cursor-not-allowed disabled:opacity-50"
                                :class="nextActionFor(order).style"
                                @click="confirmHandover(order)"
                            >
                                {{ nextActionFor(order).label }}
                            </button>
                        </div>
                    </article>
                </div>
            </div>
        </AdminLayout>
    </div>
</template>
