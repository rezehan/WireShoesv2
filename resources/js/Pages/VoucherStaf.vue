<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Components/layout/AdminLayout.vue';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    menu: { type: Object, required: true },
    judul: { type: String, default: 'Voucher' },
    pesan: { type: String, default: null },
    activeTab: { type: String, default: '' },
    statusFilter: { type: String, default: 'semua' },
    ringkasan: { type: Object, required: true },
    batasMenit: { type: Number, default: 60 },
    tarifPerJam: { type: Number, default: 5000 },
    issueUrl: { type: String, required: true },
    redeemUrl: { type: String, required: true },
    antrean: { type: Object, required: true },
    voucher: { type: Object, required: true },
    voucherAktif: { type: Array, default: () => [] },
    pesananSiapPotong: { type: Array, default: () => [] },
});

const currentTab = ref(props.activeTab || (props.ringkasan.perlu_terbit > 0 ? 'terbit' : 'riwayat'));
const activeRedeemAsal = ref(null);
const selectedTargetByVoucher = reactive({});

const issueForm = useForm({
    nomor: props.antrean.items[0]?.nomor_pesanan ?? '',
    hari: 30,
});

watch(() => props.activeTab, (value) => {
    if (value) {
        currentTab.value = value;
    }
});

watch(() => props.antrean.items, (items) => {
    if (!items.some((item) => item.nomor_pesanan === issueForm.nomor)) {
        issueForm.nomor = items[0]?.nomor_pesanan ?? '';
    }
});

const redeemForm = useForm({
    asal: '',
    tujuan: '',
});

const hariPresets = [14, 30, 60];

const rupiah = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
});

const selectedQueueOrder = computed(() =>
    props.antrean.items.find((item) => item.nomor_pesanan === issueForm.nomor) ?? null,
);

const activeVoucherCards = computed(() => props.voucherAktif
    .map((voucher) => {
        const eligibleOrders = props.pesananSiapPotong.filter((order) =>
            order.customer_id === voucher.customer_id
            && order.nomor_pesanan !== voucher.nomor_asal
            && order.total >= voucher.nilai,
        );

        return { ...voucher, eligibleOrders };
    })
    .sort((a, b) => Number(b.eligibleOrders.length > 0) - Number(a.eligibleOrders.length > 0)));

const readyRedeemCount = computed(() =>
    activeVoucherCards.value.filter((card) => card.eligibleOrders.length > 0).length,
);

const filteredVouchers = computed(() => props.voucher.items);

const hasHistoryAction = computed(() =>
    filteredVouchers.value.some((item) => item.status === 'Terbit'),
);

const statusBadge = {
    Terbit: 'bg-emerald-50 text-emerald-800',
    Terpakai: 'bg-indigo-50 text-indigo-700',
    Kedaluwarsa: 'bg-slate-100 text-slate-700',
};

function chosenTargetFor(card) {
    if (!card.eligibleOrders.length) return null;
    const saved = selectedTargetByVoucher[card.nomor_asal];

    return card.eligibleOrders.find((order) => order.nomor_pesanan === saved) ?? card.eligibleOrders[0];
}

function selectQueueOrder(nomor) {
    issueForm.nomor = nomor;
    issueForm.clearErrors();
    currentTab.value = 'terbit';
}

function openUseTab(nomorAsal) {
    activeRedeemAsal.value = nomorAsal;
    redeemForm.clearErrors();
    currentTab.value = 'pakai';
}

function changeStatusFilter(status) {
    router.get(route('staff.voucher'), { tab: 'riwayat', status }, {
        preserveState: true,
        preserveScroll: true,
        only: ['voucher', 'statusFilter', 'activeTab'],
    });
}

function submitIssue() {
    if (issueForm.processing || !issueForm.nomor) return;

    issueForm.post(props.issueUrl, {
        preserveScroll: true,
        onSuccess: () => {
            issueForm.nomor = props.antrean.items[0]?.nomor_pesanan ?? '';
            issueForm.hari = 30;
            issueForm.clearErrors();
            currentTab.value = 'riwayat';
        },
    });
}

function submitRedeem(card) {
    const target = chosenTargetFor(card);
    if (!target || redeemForm.processing) return;

    activeRedeemAsal.value = card.nomor_asal;
    redeemForm.asal = card.nomor_asal;
    redeemForm.tujuan = target.nomor_pesanan;

    redeemForm.post(props.redeemUrl, {
        preserveScroll: true,
        onSuccess: () => {
            redeemForm.reset();
            activeRedeemAsal.value = null;
            currentTab.value = 'riwayat';
        },
    });
}
</script>

<template>
    <div>
        <Head :title="judul" />

        <AdminLayout :menu="menu" bagian="voucher">
            <div class="space-y-5">
                <div class="flex flex-col gap-1">
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-950 sm:text-[28px]">
                        Voucher Kompensasi
                    </h1>
                    <p class="text-sm text-slate-600">
                        Kompensasi otomatis <strong>{{ rupiah.format(tarifPerJam) }} per jam</strong> keterlambatan (minimal {{ batasMenit }} menit) yang bisa dipotongkan pada pesanan pelanggan berikutnya.
                    </p>
                </div>

                <p
                    v-if="pesan"
                    role="status"
                    class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900"
                >
                    {{ pesan }}
                </p>

                <dl class="grid gap-4 sm:grid-cols-3">
                    <div class="rounded-2xl border border-slate-200 bg-white p-5">
                        <dt class="text-sm text-slate-600">Menunggu diterbitkan</dt>
                        <dd class="mt-2 text-3xl font-bold tracking-tight text-amber-700 tabular-nums">
                            {{ ringkasan.perlu_terbit }}
                        </dd>
                        <p class="mt-1 text-xs text-slate-500">Pesanan terlambat ≥ {{ batasMenit }} menit</p>
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-white p-5">
                        <dt class="text-sm text-slate-600">Voucher aktif</dt>
                        <dd class="mt-2 text-3xl font-bold tracking-tight text-emerald-700 tabular-nums">
                            {{ ringkasan.aktif }}
                        </dd>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ readyRedeemCount }} siap langsung dipotongkan sekarang
                        </p>
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-white p-5">
                        <dt class="text-sm text-slate-600">Sudah terpakai</dt>
                        <dd class="mt-2 text-3xl font-bold tracking-tight text-indigo-700 tabular-nums">
                            {{ ringkasan.terpakai }}
                        </dd>
                        <p class="mt-1 text-xs text-slate-500">Total voucher yang telah digunakan</p>
                    </div>
                </dl>

                <nav
                    aria-label="Langkah pengelolaan voucher"
                    class="flex flex-wrap gap-1.5 rounded-xl border border-slate-200 bg-white p-1.5"
                >
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition-colors"
                        :class="currentTab === 'terbit' ? 'bg-indigo-50 text-indigo-700' : 'text-slate-600 hover:bg-slate-100'"
                        @click="currentTab = 'terbit'"
                    >
                        <span>Terbitkan Voucher</span>
                        <span
                            v-if="ringkasan.perlu_terbit > 0"
                            class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-bold text-amber-800"
                        >
                            {{ ringkasan.perlu_terbit }}
                        </span>
                    </button>

                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition-colors"
                        :class="currentTab === 'pakai' ? 'bg-indigo-50 text-indigo-700' : 'text-slate-600 hover:bg-slate-100'"
                        @click="currentTab = 'pakai'"
                    >
                        <span>Gunakan Voucher</span>
                        <span
                            v-if="readyRedeemCount > 0"
                            class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-800"
                        >
                            {{ readyRedeemCount }} siap
                        </span>
                    </button>

                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition-colors"
                        :class="currentTab === 'riwayat' ? 'bg-indigo-50 text-indigo-700' : 'text-slate-600 hover:bg-slate-100'"
                        @click="currentTab = 'riwayat'"
                    >
                        <span>Riwayat Voucher</span>
                    </button>
                </nav>

                <!-- TAB 1: TERBITKAN VOUCHER (OTOMATIS Rp5.000/JAM) -->
                <div v-if="currentTab === 'terbit'" class="grid gap-5 lg:grid-cols-12">
                    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white lg:col-span-7">
                        <header class="border-b border-slate-100 px-5 py-4">
                            <h2 class="font-semibold text-slate-950">Pesanan terlambat menunggu voucher</h2>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Nominal dihitung otomatis <strong>{{ rupiah.format(tarifPerJam) }} × jumlah jam terlambat</strong>. Klik <strong>Pilih</strong> untuk menerbitkan.
                            </p>
                        </header>

                        <div v-if="antrean.items.length" class="overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="bg-slate-50 text-xs font-semibold text-slate-600">
                                    <tr>
                                        <th class="px-5 py-3">Pesanan</th>
                                        <th class="px-5 py-3">Pelanggan</th>
                                        <th class="px-5 py-3">Terlambat</th>
                                        <th class="px-5 py-3">Kompensasi</th>
                                        <th class="px-5 py-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr
                                        v-for="item in antrean.items"
                                        :key="item.id"
                                        class="transition-colors hover:bg-slate-50"
                                        :class="{ 'bg-indigo-50/50': issueForm.nomor === item.nomor_pesanan }"
                                    >
                                        <td class="px-5 py-3.5">
                                            <Link
                                                :href="item.url_pesanan"
                                                class="font-semibold text-indigo-700 hover:underline"
                                            >
                                                #{{ item.nomor_pesanan }}
                                            </Link>
                                            <p class="text-xs text-slate-500">Selesai {{ item.siap }} WITA</p>
                                        </td>
                                        <td class="px-5 py-3.5 text-slate-700">{{ item.pelanggan }}</td>
                                        <td class="px-5 py-3.5">
                                            <span class="inline-flex rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800">
                                                {{ item.keterlambatan }}
                                            </span>
                                        </td>
                                        <td class="px-5 py-3.5">
                                            <p class="font-semibold text-emerald-700">{{ rupiah.format(item.nilai_kompensasi) }}</p>
                                            <p class="text-xs text-slate-500">{{ item.jam_terlambat }} jam × {{ rupiah.format(tarifPerJam) }}</p>
                                        </td>
                                        <td class="px-5 py-3.5 text-right">
                                            <button
                                                type="button"
                                                class="rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors"
                                                :class="issueForm.nomor === item.nomor_pesanan
                                                    ? 'bg-indigo-600 text-white'
                                                    : 'border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100'"
                                                @click="selectQueueOrder(item.nomor_pesanan)"
                                            >
                                                {{ issueForm.nomor === item.nomor_pesanan ? 'Terpilih' : 'Pilih' }}
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div v-else class="px-5 py-10 text-center">
                            <p class="text-sm font-medium text-slate-700">
                                Tidak ada pesanan terlambat yang menunggu voucher.
                            </p>
                            <p class="mt-1 text-xs text-slate-500">
                                Pesanan yang selesai terlambat ≥ {{ batasMenit }} menit akan otomatis muncul di sini.
                            </p>
                        </div>

                        <nav
                            v-if="antrean.prev || antrean.next"
                            aria-label="Halaman antrean voucher"
                            class="flex justify-end gap-2 border-t border-slate-100 px-5 py-3 text-sm font-medium text-slate-700"
                        >
                            <Link v-if="antrean.prev" :href="antrean.prev" class="rounded-lg border border-slate-200 px-3 py-1.5 hover:bg-slate-50">
                                Sebelumnya
                            </Link>
                            <Link v-if="antrean.next" :href="antrean.next" class="rounded-lg border border-slate-200 px-3 py-1.5 hover:bg-slate-50">
                                Berikutnya
                            </Link>
                        </nav>
                    </section>

                    <section class="rounded-2xl border border-slate-200 bg-white p-5 lg:col-span-5">
                        <h2 class="font-semibold text-slate-950">Formulir terbitkan voucher</h2>
                        <p class="mt-1 text-xs text-slate-500">
                            Nominal kompensasi otomatis dihitung <strong>{{ rupiah.format(tarifPerJam) }}/jam</strong> keterlambatan.
                        </p>

                        <form class="mt-4 space-y-4" @submit.prevent="submitIssue">
                            <div>
                                <label for="issue-nomor" class="block text-sm font-medium text-slate-700">
                                    Nomor pesanan terlambat
                                </label>
                                <input
                                    id="issue-nomor"
                                    v-model="issueForm.nomor"
                                    type="text"
                                    placeholder="Pilih dari tabel atau ketik 8 digit nomor"
                                    :aria-invalid="!!issueForm.errors.nomor"
                                    class="mt-1.5 block w-full rounded-lg border-slate-200 text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                                />
                                <p v-if="issueForm.errors.nomor" class="mt-1 text-xs text-red-700" role="alert">
                                    {{ issueForm.errors.nomor }}
                                </p>
                            </div>

                            <div
                                v-if="selectedQueueOrder"
                                class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 text-sm"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-700">Pelanggan</span>
                                    <span class="font-semibold text-slate-950">{{ selectedQueueOrder.pelanggan }}</span>
                                </div>
                                <div class="mt-1.5 flex items-center justify-between gap-2">
                                    <span class="text-slate-700">Keterlambatan</span>
                                    <span class="font-medium text-amber-800">
                                        {{ selectedQueueOrder.keterlambatan }} ({{ selectedQueueOrder.jam_terlambat }} jam)
                                    </span>
                                </div>
                                <div class="mt-2 flex items-center justify-between gap-2 border-t border-emerald-200/70 pt-2">
                                    <span class="font-medium text-emerald-950">Nilai voucher otomatis</span>
                                    <span class="text-base font-bold text-emerald-800">
                                        {{ rupiah.format(selectedQueueOrder.nilai_kompensasi) }}
                                    </span>
                                </div>
                            </div>

                            <div>
                                <label for="issue-hari" class="block text-sm font-medium text-slate-700">
                                    Masa berlaku (hari)
                                </label>
                                <input
                                    id="issue-hari"
                                    v-model="issueForm.hari"
                                    type="number"
                                    min="1"
                                    max="3650"
                                    :aria-invalid="!!issueForm.errors.hari"
                                    class="mt-1.5 block w-full rounded-lg border-slate-200 text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                                />
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    <button
                                        v-for="hari in hariPresets"
                                        :key="hari"
                                        type="button"
                                        class="rounded-full border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:border-indigo-300 hover:bg-indigo-50 hover:text-indigo-700"
                                        @click="issueForm.hari = hari"
                                    >
                                        {{ hari }} hari
                                    </button>
                                </div>
                                <p v-if="issueForm.errors.hari" class="mt-1 text-xs text-red-700" role="alert">
                                    {{ issueForm.errors.hari }}
                                </p>
                            </div>

                            <button
                                type="submit"
                                :disabled="issueForm.processing || !issueForm.nomor"
                                class="w-full rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {{ issueForm.processing ? 'Menerbitkan…' : 'Terbitkan voucher' }}
                            </button>
                        </form>
                    </section>
                </div>

                <!-- TAB 2: GUNAKAN VOUCHER (DAFTAR KARTU LANGSUNG 1 KLIK) -->
                <div v-if="currentTab === 'pakai'" class="space-y-4">
                    <div class="rounded-xl border border-slate-200 bg-white px-5 py-3.5 text-xs text-slate-600">
                        Voucher aktif yang sudah punya pesanan berstatus <strong>Sedang diantar</strong> atau <strong>Selesai</strong> (belum serah terima & total ≥ nilai voucher) ditampilkan di paling atas dan bisa langsung dipotongkan dengan 1 klik. Pelanggan online juga dapat memakai vouchernya sendiri di halaman <strong>Pesanan Saya</strong>.
                    </div>

                    <div
                        v-if="!activeVoucherCards.length"
                        class="rounded-2xl border border-slate-200 bg-white px-5 py-10 text-center"
                    >
                        <p class="text-sm font-medium text-slate-700">Belum ada voucher aktif saat ini.</p>
                        <p class="mt-1 text-xs text-slate-500">
                            Terbitkan voucher dari tab <strong>1. Terbitkan Voucher</strong> bila ada pesanan yang terlambat.
                        </p>
                    </div>

                    <div v-else class="grid gap-4 md:grid-cols-2">
                        <article
                            v-for="card in activeVoucherCards"
                            :key="card.id"
                            class="flex flex-col justify-between rounded-2xl border bg-white p-5 transition-shadow"
                            :class="[
                                card.eligibleOrders.length ? 'border-emerald-200 shadow-xs' : 'border-slate-200',
                                activeRedeemAsal === card.nomor_asal ? 'ring-2 ring-indigo-500/40' : '',
                            ]"
                        >
                            <div>
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <h2 class="font-semibold text-slate-950">{{ card.pelanggan }}</h2>
                                        <p class="mt-0.5 text-xs text-slate-500">
                                            Asal #{{ card.nomor_asal }} · Berlaku s/d {{ card.berlaku_sampai }} WITA
                                        </p>
                                    </div>
                                    <span class="shrink-0 rounded-xl bg-emerald-50 px-3 py-1.5 text-sm font-bold text-emerald-800">
                                        {{ rupiah.format(card.nilai) }}
                                    </span>
                                </div>

                                <div v-if="card.eligibleOrders.length" class="mt-4 space-y-3 border-t border-slate-100 pt-4">
                                    <div>
                                        <label
                                            :for="`target-${card.id}`"
                                            class="block text-xs font-semibold text-slate-700"
                                        >
                                            Pesanan penerima potongan
                                        </label>

                                        <select
                                            v-if="card.eligibleOrders.length > 1"
                                            :id="`target-${card.id}`"
                                            :value="chosenTargetFor(card)?.nomor_pesanan"
                                            class="mt-1.5 block w-full rounded-lg border-slate-200 text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                                            @change="selectedTargetByVoucher[card.nomor_asal] = $event.target.value"
                                        >
                                            <option
                                                v-for="order in card.eligibleOrders"
                                                :key="order.id"
                                                :value="order.nomor_pesanan"
                                            >
                                                #{{ order.nomor_pesanan }} · {{ order.layanan }} ({{ rupiah.format(order.total) }})
                                            </option>
                                        </select>

                                        <p v-else class="mt-1 text-sm font-medium text-slate-900">
                                            #{{ chosenTargetFor(card).nomor_pesanan }} · {{ chosenTargetFor(card).layanan }}
                                        </p>
                                    </div>

                                    <dl v-if="chosenTargetFor(card)" class="space-y-1 rounded-xl bg-slate-50 px-3.5 py-2.5 text-xs">
                                        <div class="flex justify-between text-slate-600">
                                            <dt>Total awal pesanan</dt>
                                            <dd>{{ rupiah.format(chosenTargetFor(card).total) }}</dd>
                                        </div>
                                        <div class="flex justify-between text-emerald-700">
                                            <dt>Potongan voucher</dt>
                                            <dd>- {{ rupiah.format(card.nilai) }}</dd>
                                        </div>
                                        <div class="flex justify-between border-t border-slate-200 pt-1 font-bold text-slate-950">
                                            <dt>Total akhir dibayar</dt>
                                            <dd>{{ rupiah.format(Math.max(0, chosenTargetFor(card).total - card.nilai)) }}</dd>
                                        </div>
                                    </dl>
                                </div>

                                <div v-else class="mt-4 rounded-xl bg-slate-50 px-3.5 py-3 text-xs text-slate-600">
                                    Belum ada pesanan lain milik <strong>{{ card.pelanggan }}</strong> yang berstatus <strong>Sedang diantar</strong> atau <strong>Selesai</strong>, belum diserahterimakan, dan totalnya minimal <strong>{{ rupiah.format(card.nilai) }}</strong>.
                                </div>

                                <p
                                    v-if="activeRedeemAsal === card.nomor_asal && (redeemForm.errors.asal || redeemForm.errors.tujuan)"
                                    role="alert"
                                    class="mt-2 text-xs font-medium text-red-700"
                                >
                                    {{ redeemForm.errors.asal || redeemForm.errors.tujuan }}
                                </p>
                            </div>

                            <div v-if="card.eligibleOrders.length" class="mt-4">
                                <button
                                    type="button"
                                    :disabled="redeemForm.processing"
                                    class="w-full rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-emerald-800 disabled:opacity-50"
                                    @click="submitRedeem(card)"
                                >
                                    {{ redeemForm.processing && activeRedeemAsal === card.nomor_asal
                                        ? 'Menerapkan…'
                                        : `Terapkan potongan ${rupiah.format(card.nilai)}` }}
                                </button>
                            </div>
                        </article>
                    </div>
                </div>

                <!-- TAB 3: RIWAYAT VOUCHER -->
                <section v-if="currentTab === 'riwayat'" class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div>
                            <h2 class="font-semibold text-slate-950">Riwayat voucher</h2>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Semua voucher yang pernah diterbitkan beserta status pemakaiannya.
                            </p>
                        </div>

                        <div role="group" aria-label="Filter status voucher" class="inline-flex gap-1 rounded-lg bg-slate-100 p-1 text-xs font-medium">
                            <button
                                v-for="(label, key) in { semua: 'Semua', terbit: 'Terbit', terpakai: 'Terpakai', kedaluwarsa: 'Kedaluwarsa' }"
                                :key="key"
                                type="button"
                                class="rounded-md px-2.5 py-1 transition-colors"
                                :class="statusFilter === key ? 'bg-white text-indigo-700 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                                @click="changeStatusFilter(key)"
                            >
                                {{ label }}
                            </button>
                        </div>
                    </header>

                    <div v-if="filteredVouchers.length" class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-slate-50 text-xs font-semibold text-slate-600">
                                <tr>
                                    <th class="px-5 py-3">Pelanggan</th>
                                    <th class="px-5 py-3">Pesanan asal</th>
                                    <th class="px-5 py-3">Nilai</th>
                                    <th class="px-5 py-3">Berlaku sampai (WITA)</th>
                                    <th class="px-5 py-3">Dipakai di pesanan</th>
                                    <th class="px-5 py-3">Status</th>
                                    <th v-if="hasHistoryAction" class="px-5 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="item in filteredVouchers" :key="item.id" class="hover:bg-slate-50/80">
                                    <td class="px-5 py-3.5 font-semibold text-slate-900">{{ item.pelanggan }}</td>
                                    <td class="px-5 py-3.5">
                                        <Link :href="item.url_asal" class="font-medium text-indigo-700 hover:underline">
                                            #{{ item.nomor_asal }}
                                        </Link>
                                    </td>
                                    <td class="px-5 py-3.5 font-medium text-slate-800">{{ rupiah.format(item.nilai) }}</td>
                                    <td class="px-5 py-3.5 text-slate-600">{{ item.berlaku_sampai }}</td>
                                    <td class="px-5 py-3.5">
                                        <Link
                                            v-if="item.url_tujuan"
                                            :href="item.url_tujuan"
                                            class="font-medium text-indigo-700 hover:underline"
                                        >
                                            #{{ item.nomor_tujuan }}
                                        </Link>
                                        <span v-else class="text-slate-400">—</span>
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span
                                            class="inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold"
                                            :class="statusBadge[item.status] || 'bg-slate-100 text-slate-700'"
                                        >
                                            {{ item.status }}
                                        </span>
                                    </td>
                                    <td v-if="hasHistoryAction" class="px-5 py-3.5 text-right">
                                        <button
                                            v-if="item.status === 'Terbit'"
                                            type="button"
                                            class="rounded-lg bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 transition-colors hover:bg-indigo-100"
                                            @click="openUseTab(item.nomor_asal)"
                                        >
                                            Gunakan →
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <p v-else class="px-5 py-10 text-center text-sm text-slate-600">
                        Belum ada voucher untuk ditampilkan pada filter ini.
                    </p>

                    <nav
                        v-if="voucher.prev || voucher.next"
                        aria-label="Halaman daftar voucher"
                        class="flex justify-end gap-2 border-t border-slate-100 px-5 py-3 text-sm font-medium text-slate-700"
                    >
                        <Link v-if="voucher.prev" :href="voucher.prev" class="rounded-lg border border-slate-200 px-3 py-1.5 hover:bg-slate-50">
                            Sebelumnya
                        </Link>
                        <Link v-if="voucher.next" :href="voucher.next" class="rounded-lg border border-slate-200 px-3 py-1.5 hover:bg-slate-50">
                            Berikutnya
                        </Link>
                    </nav>
                </section>
            </div>
        </AdminLayout>
    </div>
</template>
