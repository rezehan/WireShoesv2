<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    options: { type: Object, required: true },
});

function createShoe(index) {
    return {
        label_sepatu: `Sepatu ${index}`,
        warna: '',
        catatan: '',
        service_ids: [],
    };
}

const form = useForm({
    nama: '',
    no_telepon: '',
    alamat: '',
    branch_id: props.options.default_branch_id ? String(props.options.default_branch_id) : '',
    catatan: '',
    sepatu: [createShoe(1)],
});

const rupiah = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
});

const totalEstimasi = computed(() => {
    const priceById = Object.fromEntries(props.options.services.map((s) => [s.id, Number(s.harga)]));

    return form.sepatu.reduce(
        (sum, shoe) => sum + shoe.service_ids.reduce((s, id) => s + (priceById[id] ?? 0), 0),
        0,
    );
});

const totalTreatments = computed(() =>
    form.sepatu.reduce((sum, shoe) => sum + shoe.service_ids.length, 0),
);

function addShoe() {
    if (form.sepatu.length >= 20) return;
    form.sepatu.push(createShoe(form.sepatu.length + 1));
}

function removeShoe(index) {
    if (form.sepatu.length <= 1) return;
    form.sepatu.splice(index, 1);
}

function toggleService(shoeIndex, serviceId) {
    const list = form.sepatu[shoeIndex].service_ids;
    const pos = list.indexOf(serviceId);

    if (pos >= 0) {
        list.splice(pos, 1);
    } else {
        list.push(serviceId);
    }
}

function submit() {
    if (form.processing) return;

    form.transform((data) => ({
        ...data,
        branch_id: data.branch_id ? Number(data.branch_id) : null,
    })).post(props.options.url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('nama', 'no_telepon', 'alamat', 'catatan');
            form.sepatu = [createShoe(1)];
        },
    });
}
</script>

<template>
    <form class="space-y-5" @submit.prevent="submit">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <label class="block text-sm font-medium text-slate-700">
                <span>Nama pelanggan</span>
                <input
                    v-model="form.nama"
                    type="text"
                    required
                    maxlength="100"
                    class="mt-1.5 block w-full rounded-lg border-slate-200 text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                />
                <span v-if="form.errors.nama" class="mt-1 block text-xs text-red-700" role="alert">
                    {{ form.errors.nama }}
                </span>
            </label>

            <label class="block text-sm font-medium text-slate-700">
                <span>Nomor HP</span>
                <input
                    v-model="form.no_telepon"
                    type="tel"
                    required
                    maxlength="20"
                    class="mt-1.5 block w-full rounded-lg border-slate-200 text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                />
                <span v-if="form.errors.no_telepon" class="mt-1 block text-xs text-red-700" role="alert">
                    {{ form.errors.no_telepon }}
                </span>
            </label>

            <label class="block text-sm font-medium text-slate-700">
                <span>Alamat</span>
                <input
                    v-model="form.alamat"
                    type="text"
                    maxlength="255"
                    class="mt-1.5 block w-full rounded-lg border-slate-200 text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                />
                <span v-if="form.errors.alamat" class="mt-1 block text-xs text-red-700" role="alert">
                    {{ form.errors.alamat }}
                </span>
            </label>

            <label v-if="options.branches.length" class="block text-sm font-medium text-slate-700">
                <span>Cabang penerima</span>
                <select
                    v-model="form.branch_id"
                    class="mt-1.5 block w-full rounded-lg border-slate-200 text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                >
                    <option value="">Otomatis (cabang default)</option>
                    <option v-for="branch in options.branches" :key="branch.id" :value="String(branch.id)">
                        {{ branch.nama }}
                    </option>
                </select>
                <span v-if="form.errors.branch_id" class="mt-1 block text-xs text-red-700" role="alert">
                    {{ form.errors.branch_id }}
                </span>
            </label>
        </div>

        <div class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-semibold text-slate-900">
                    Daftar sepatu &amp; multi-treatment
                </h3>
                <button
                    type="button"
                    class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                    @click="addShoe"
                >
                    + Tambah Sepatu
                </button>
            </div>

            <div
                v-for="(shoe, index) in form.sepatu"
                :key="index"
                class="rounded-xl border border-slate-200 bg-slate-50/70 p-4"
            >
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-600">
                        Item Sepatu #{{ index + 1 }}
                    </span>
                    <button
                        v-if="form.sepatu.length > 1"
                        type="button"
                        class="text-xs font-semibold text-red-700 hover:underline"
                        @click="removeShoe(index)"
                    >
                        Hapus sepatu
                    </button>
                </div>

                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="block text-xs font-medium text-slate-700">
                        <span>Label / jenis sepatu</span>
                        <input
                            v-model="shoe.label_sepatu"
                            type="text"
                            required
                            maxlength="100"
                            placeholder="Contoh: Nike AF1 Putih"
                            class="mt-1 block w-full rounded-lg border-slate-200 bg-white text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                        />
                    </label>

                    <label class="block text-xs font-medium text-slate-700">
                        <span>Warna (opsional)</span>
                        <input
                            v-model="shoe.warna"
                            type="text"
                            maxlength="50"
                            placeholder="Contoh: Putih / Hitam"
                            class="mt-1 block w-full rounded-lg border-slate-200 bg-white text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                        />
                    </label>

                    <label class="block text-xs font-medium text-slate-700">
                        <span>Catatan sepatu (opsional)</span>
                        <input
                            v-model="shoe.catatan"
                            type="text"
                            maxlength="500"
                            placeholder="Noda kuning di midsole"
                            class="mt-1 block w-full rounded-lg border-slate-200 bg-white text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                        />
                    </label>
                </div>

                <div class="mt-3">
                    <p class="mb-2 text-xs font-medium text-slate-700">
                        Pilih treatment (boleh lebih dari 1):
                    </p>
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        <label
                            v-for="service in options.services"
                            :key="service.id"
                            class="flex cursor-pointer items-center gap-2.5 rounded-lg border bg-white px-3 py-2 text-sm transition"
                            :class="shoe.service_ids.includes(service.id)
                                ? 'border-indigo-500 bg-indigo-50/50 ring-1 ring-indigo-500'
                                : 'border-slate-200 hover:border-slate-300'"
                        >
                            <input
                                type="checkbox"
                                :checked="shoe.service_ids.includes(service.id)"
                                class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                @change="toggleService(index, service.id)"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium text-slate-900">{{ service.nama }}</span>
                                <span class="block text-xs text-slate-500">
                                    {{ rupiah.format(service.harga) }} · {{ service.estimasi_hari }} hari
                                </span>
                            </span>
                        </label>
                    </div>
                    <p
                        v-if="form.errors[`sepatu.${index}.service_ids`]"
                        class="mt-1.5 text-xs font-medium text-red-700"
                        role="alert"
                    >
                        {{ form.errors[`sepatu.${index}.service_ids`] }}
                    </p>
                </div>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm font-medium text-slate-700">
                <span>Catatan umum pesanan (opsional)</span>
                <input
                    v-model="form.catatan"
                    type="text"
                    maxlength="1000"
                    class="mt-1.5 block w-full rounded-lg border-slate-200 text-sm text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                />
            </label>

            <div class="flex flex-wrap items-end justify-between gap-3 rounded-xl bg-slate-50 px-4 py-3">
                <div>
                    <p class="text-xs text-slate-600">
                        {{ form.sepatu.length }} sepatu · {{ totalTreatments }} treatment dipilih
                    </p>
                    <p class="text-base font-bold text-slate-900">
                        Estimasi awal: {{ rupiah.format(totalEstimasi) }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing || totalTreatments === 0"
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-indigo-700 disabled:opacity-50"
                >
                    {{ form.processing ? 'Menyimpan…' : 'Simpan pesanan toko' }}
                </button>
            </div>
        </div>
    </form>
</template>
