<script setup>
import { computed, onMounted, onUnmounted } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import Navbar from '@/Components/Navbar.vue';
import ChatbotWidget from '@/Components/ChatbotWidget.vue';
import BaseAlert from '@/Components/ui/BaseAlert.vue';
import BaseButton from '@/Components/ui/BaseButton.vue';
import BaseInput from '@/Components/ui/BaseInput.vue';
import SweetAlertModal from '@/Components/ui/SweetAlertModal.vue';
import { useSweetAlert } from '@/composables/useSweetAlert';

const props = defineProps({
    services: { type: Array, required: true },
    branches: { type: Array, default: () => [] },
    customer: { type: Object, required: true },
    prefill: { type: Object, default: () => ({}) },
    orderNumber: { type: String, default: null },
});

const { notifySuccessOnce, isPartialWithout } = useSweetAlert();
let removeSuccessListener = null;

function notifyOrderCreated(orderNumber) {
    if (!orderNumber) return;

    notifySuccessOnce(
        'Simpan kode pesanan Anda untuk memantau progres di menu Pesanan Saya.',
        'Pesanan Berhasil Dibuat!',
        {
            detail: `#${orderNumber}`,
            confirmText: 'Mengerti',
            confirmVariant: 'emerald',
        },
    );
}

onMounted(() => {
    notifyOrderCreated(props.orderNumber);
    removeSuccessListener = router.on('success', (event) => {
        if (isPartialWithout('orderNumber')) return;

        notifyOrderCreated(event.detail?.page?.props?.orderNumber);
    });
});

onUnmounted(() => {
    removeSuccessListener?.();
});

function serviceKey(service) {
    return service.id !== null && service.id !== undefined ? `id:${service.id}` : `key:${service.key}`;
}

function createShoe(index, initial = {}) {
    return {
        label_sepatu: initial.label_sepatu || `Sepatu ${index}`,
        warna: initial.warna || '',
        catatan: initial.catatan || '',
        selected_keys: initial.selected_keys ?? [],
    };
}

function resolveInitialSelectedKeys() {
    const target = (props.prefill?.treatment || '').trim().toLowerCase();
    if (!target) return [];

    const matched = props.services.find((s) => s.nama.toLowerCase() === target)
        ?? props.services.find((s) => s.nama.toLowerCase().includes(target) || s.nama.toLowerCase().includes('reparasi'));

    return matched ? [serviceKey(matched)] : [];
}

const hasPrefill = computed(() => Boolean(props.prefill?.catatan || props.prefill?.treatment || props.prefill?.label_sepatu));

const defaultBranch = props.branches.find((b) => !b.is_pusat) ?? props.branches[0] ?? null;

const form = useForm({
    nama: props.customer.name ?? '',
    alamat: props.customer.address ?? '',
    no_telepon: props.customer.phone ?? '',
    branch_id: defaultBranch ? String(defaultBranch.id) : '',
    metode_serah_terima: '',
    catatan: '',
    sepatu: [
        createShoe(1, {
            label_sepatu: props.prefill?.label_sepatu,
            warna: props.prefill?.warna,
            catatan: props.prefill?.catatan,
            selected_keys: resolveInitialSelectedKeys(),
        }),
    ],
});

const serviceByKey = computed(() =>
    Object.fromEntries(props.services.map((service) => [serviceKey(service), service])),
);

const totalTreatments = computed(() =>
    form.sepatu.reduce((sum, shoe) => sum + shoe.selected_keys.length, 0),
);

const totalHarga = computed(() =>
    form.sepatu.reduce(
        (sum, shoe) => sum + shoe.selected_keys.reduce((s, key) => s + Number(serviceByKey.value[key]?.harga ?? 0), 0),
        0,
    ),
);

const maxEstimasiHari = computed(() => {
    let maxHari = 0;

    for (const shoe of form.sepatu) {
        for (const key of shoe.selected_keys) {
            const hari = Number(serviceByKey.value[key]?.estimasi_hari ?? 0);
            if (hari > maxHari) maxHari = hari;
        }
    }

    return maxHari;
});

const canSubmit = computed(() => (
    !form.processing
    && props.services.length > 0
    && totalTreatments.value > 0
    && form.sepatu.every((shoe) => shoe.label_sepatu.trim() !== '' && shoe.selected_keys.length > 0)
    && form.metode_serah_terima !== ''
));

const errorLayanan = computed(() => form.errors.layanan || form.errors.service_id || form.errors.sepatu);

const currency = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
});

function addShoe() {
    if (form.sepatu.length >= 20) return;
    form.sepatu.push(createShoe(form.sepatu.length + 1));
}

function removeShoe(index) {
    if (form.sepatu.length <= 1) return;
    form.sepatu.splice(index, 1);
}

function toggleService(shoeIndex, key) {
    const list = form.sepatu[shoeIndex].selected_keys;
    const idx = list.indexOf(key);

    if (idx >= 0) {
        list.splice(idx, 1);
    } else {
        list.push(key);
    }
}

function submit() {
    if (!canSubmit.value) return;

    form.transform(({ sepatu, branch_id, ...rest }) => ({
        ...rest,
        branch_id: branch_id ? Number(branch_id) : null,
        sepatu: sepatu.map((shoe) => {
            const serviceIds = [];
            const layananKeys = [];

            for (const key of shoe.selected_keys) {
                const svc = serviceByKey.value[key];
                if (!svc) continue;
                if (svc.id !== null && svc.id !== undefined) {
                    serviceIds.push(svc.id);
                } else if (svc.key) {
                    layananKeys.push(svc.key);
                }
            }

            return {
                label_sepatu: shoe.label_sepatu,
                warna: shoe.warna,
                catatan: shoe.catatan,
                ...(serviceIds.length ? { service_ids: serviceIds } : {}),
                ...(layananKeys.length ? { layanan_keys: layananKeys } : {}),
            };
        }),
    })).post(route('orders.store'), {
        onSuccess: () => {
            form.reset('metode_serah_terima', 'catatan');
            form.sepatu = [createShoe(1)];
        },
        preserveScroll: true,
    });
}
</script>

<template>
    <div>
        <Head title="Pesan Layanan" />
        <Navbar />

        <main class="mx-auto max-w-2xl px-6 pb-16 pt-36">
            <h1 class="mb-4 text-3xl font-bold text-red-800">Pesan layanan</h1>

            <div class="mb-6 flex flex-col gap-3 rounded-2xl border border-red-200 bg-red-50/70 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm font-bold text-red-900">Ingin ganti sole (Swap Sole)?</p>
                    <p class="text-xs text-red-800/80">
                        Coba simulasi model &amp; warna sole baru terlebih dahulu sebelum mengirim pesanan.
                    </p>
                </div>
                <Link
                    :href="route('swapsole.preview')"
                    class="inline-flex shrink-0 items-center justify-center rounded-xl bg-red-700 px-4 py-2 text-xs font-semibold text-white transition hover:bg-red-800"
                >
                    Buka Preview Swap Sole
                </Link>
            </div>

            <div
                v-if="hasPrefill && !orderNumber"
                class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-800"
            >
                Spesifikasi dari <strong>Preview Swap Sole</strong> sudah diisi otomatis pada Sepatu #1 dan masih bisa Anda sesuaikan sebelum dikirim.
            </div>

            <BaseAlert v-if="orderNumber" variant="success" class="mb-6">
                <p>Pesanan berhasil dibuat.</p>
                <p class="mt-2">Kode pesanan</p>
                <p class="font-mono text-2xl font-bold tracking-widest">{{ orderNumber }}</p>
            </BaseAlert>

            <BaseAlert v-if="!services.length" class="mb-6">
                Belum ada layanan aktif yang tersedia saat ini. Silakan coba lagi nanti.
            </BaseAlert>

            <form class="space-y-5" @submit.prevent="submit">
                <BaseInput
                    v-model="form.nama"
                    name="nama"
                    label="Nama pemesan"
                    autocomplete="name"
                    maxlength="100"
                    required
                    :error="form.errors.nama"
                />

                <BaseInput
                    v-model="form.alamat"
                    name="alamat"
                    label="Alamat"
                    type="textarea"
                    autocomplete="street-address"
                    maxlength="255"
                    required
                    :error="form.errors.alamat"
                />

                <BaseInput
                    v-model="form.no_telepon"
                    name="no_telepon"
                    label="Nomor HP"
                    type="tel"
                    autocomplete="tel"
                    maxlength="20"
                    required
                    :error="form.errors.no_telepon"
                />

                <div v-if="branches.length">
                    <label for="branch_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
                        Cabang penerima / pengambilan
                    </label>

                    <select
                        id="branch_id"
                        v-model="form.branch_id"
                        :disabled="form.processing"
                        class="block w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-slate-800 disabled:bg-slate-100"
                    >
                        <option v-for="branch in branches" :key="branch.id" :value="String(branch.id)">
                            {{ branch.nama }}
                        </option>
                    </select>

                    <p v-if="form.errors.branch_id" class="mt-1.5 text-sm text-red-700" role="alert">
                        {{ form.errors.branch_id }}
                    </p>
                </div>

                <div class="space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-800">
                                Sepatu &amp; pilihan treatment
                            </h2>
                            <p class="text-xs text-slate-500">
                                Anda dapat memilih lebih dari satu treatment untuk setiap sepatu atau menambah sepatu lain.
                            </p>
                        </div>

                        <button
                            type="button"
                            class="rounded-lg border border-red-200 bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-700 transition hover:bg-red-100"
                            @click="addShoe"
                        >
                            + Tambah Sepatu
                        </button>
                    </div>

                    <div
                        v-for="(shoe, index) in form.sepatu"
                        :key="index"
                        class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4"
                    >
                        <div class="mb-3 flex items-center justify-between gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-600">
                                Sepatu #{{ index + 1 }}
                            </span>
                            <button
                                v-if="form.sepatu.length > 1"
                                type="button"
                                class="text-xs font-semibold text-red-700 hover:underline"
                                @click="removeShoe(index)"
                            >
                                Hapus
                            </button>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="block text-xs font-semibold text-slate-700">
                                <span>Nama / jenis sepatu</span>
                                <input
                                    v-model="shoe.label_sepatu"
                                    type="text"
                                    required
                                    maxlength="100"
                                    placeholder="Contoh: Nike Dunk / Sepatu Sekolah"
                                    class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800"
                                />
                            </label>

                            <label class="block text-xs font-semibold text-slate-700">
                                <span>Warna (opsional)</span>
                                <input
                                    v-model="shoe.warna"
                                    type="text"
                                    maxlength="50"
                                    placeholder="Contoh: Putih"
                                    class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800"
                                />
                            </label>
                        </div>

                        <div class="mt-3">
                            <label class="block text-xs font-semibold text-slate-700">
                                <span>Catatan khusus sepatu / spesifikasi sole (opsional)</span>
                                <textarea
                                    v-model="shoe.catatan"
                                    rows="2"
                                    maxlength="500"
                                    placeholder="Contoh: Ganti Cup Sole Putih + Gum, dengan jahit keliling"
                                    class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800"
                                />
                            </label>
                        </div>

                        <div class="mt-3">
                            <p class="mb-2 text-xs font-semibold text-slate-700">
                                Pilih treatment:
                            </p>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <label
                                    v-for="service in services"
                                    :key="serviceKey(service)"
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border bg-white p-3 transition"
                                    :class="shoe.selected_keys.includes(serviceKey(service))
                                        ? 'border-red-600 bg-red-50/50 ring-1 ring-red-600'
                                        : 'border-slate-300 hover:border-slate-400'"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="shoe.selected_keys.includes(serviceKey(service))"
                                        :disabled="form.processing"
                                        class="mt-0.5 rounded border-slate-300 text-red-700 focus:ring-red-600"
                                        @change="toggleService(index, serviceKey(service))"
                                    />
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-semibold text-slate-900">{{ service.nama }}</span>
                                        <span class="block text-xs text-slate-600">
                                            Mulai {{ currency.format(service.harga) }} · {{ service.estimasi_hari }} hari
                                        </span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <p
                            v-if="form.errors[`sepatu.${index}.service_ids`]"
                            class="mt-1.5 text-xs font-medium text-red-700"
                            role="alert"
                        >
                            {{ form.errors[`sepatu.${index}.service_ids`] }}
                        </p>
                    </div>

                    <div v-if="totalTreatments > 0" class="rounded-xl bg-slate-100 px-4 py-3 text-sm text-slate-700">
                        <p>
                            Total estimasi awal ({{ form.sepatu.length }} sepatu, {{ totalTreatments }} treatment):
                            <strong class="text-slate-950">{{ currency.format(totalHarga) }}</strong>
                            · estimasi sekitar {{ maxEstimasiHari }} hari.
                        </p>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Harga final dan estimasi jam selesai ditentukan kasir setelah sepatu diperiksa.
                        </p>
                    </div>

                    <p v-if="errorLayanan" class="mt-1.5 text-sm text-red-700" role="alert">
                        {{ errorLayanan }}
                    </p>
                </div>

                <fieldset>
                    <legend class="mb-1.5 block text-sm font-semibold text-slate-700">
                        Cara serah terima
                    </legend>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <label
                            class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition"
                            :class="form.metode_serah_terima === 'ambil'
                                ? 'border-red-600 bg-red-50/60 ring-1 ring-red-600'
                                : 'border-slate-300 bg-white hover:border-slate-400'"
                        >
                            <input
                                v-model="form.metode_serah_terima"
                                type="radio"
                                name="metode_serah_terima"
                                value="ambil"
                                required
                                :disabled="form.processing"
                                class="mt-0.5 border-slate-300 text-red-700 focus:ring-red-600"
                            />
                            <span class="block">
                                <span class="block text-sm font-semibold text-slate-900">Ambil di toko</span>
                                <span class="mt-0.5 block text-xs text-slate-600">
                                    Ambil langsung di toko setelah pesanan selesai.
                                </span>
                            </span>
                        </label>

                        <label
                            class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition"
                            :class="form.metode_serah_terima === 'antar'
                                ? 'border-red-600 bg-red-50/60 ring-1 ring-red-600'
                                : 'border-slate-300 bg-white hover:border-slate-400'"
                        >
                            <input
                                v-model="form.metode_serah_terima"
                                type="radio"
                                name="metode_serah_terima"
                                value="antar"
                                required
                                :disabled="form.processing"
                                class="mt-0.5 border-slate-300 text-red-700 focus:ring-red-600"
                            />
                            <span class="block">
                                <span class="block text-sm font-semibold text-slate-900">Diantar kurir</span>
                                <span class="mt-0.5 block text-xs text-slate-600">
                                    Sepatu diantarkan oleh kurir ke alamat Anda.
                                </span>
                            </span>
                        </label>
                    </div>

                    <p v-if="form.errors.metode_serah_terima" class="mt-1.5 text-sm text-red-700" role="alert">
                        {{ form.errors.metode_serah_terima }}
                    </p>
                </fieldset>

                <BaseInput
                    v-model="form.catatan"
                    name="catatan"
                    label="Catatan (opsional)"
                    type="textarea"
                    maxlength="1000"
                    :error="form.errors.catatan"
                />

                <BaseButton type="submit" block :disabled="!canSubmit" :loading="form.processing">
                    Kirim pesanan
                </BaseButton>
            </form>
        </main>

        <ChatbotWidget />
        <SweetAlertModal />
    </div>
</template>
