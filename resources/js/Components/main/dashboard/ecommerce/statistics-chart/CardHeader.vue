<script setup>
defineProps({
    selectedTab: { type: String, required: true },
    total: { type: Number, required: true },
    month: { type: String, default: '' },
    months: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['tabChange', 'monthChange']);

const tabs = {
    overview: 'Semua',
    online: 'Online',
    toko: 'Toko',
};

const numberFormat = new Intl.NumberFormat('id-ID');
</script>

<template>
    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="font-semibold text-slate-950">Statistik pesanan</h2>
            <p class="mt-1 text-sm text-slate-600">
                {{ numberFormat.format(total) }} pesanan · {{ months[month] || month }} (WITA)
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <select
                v-if="Object.keys(months).length"
                :value="month"
                aria-label="Filter bulan statistik"
                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                @change="emit('monthChange', $event.target.value)"
            >
                <option v-for="(label, key) in months" :key="key" :value="key">
                    {{ label }}
                </option>
            </select>

            <div role="group" aria-label="Sumber pesanan"
                class="inline-flex w-fit gap-1 rounded-lg bg-slate-100 p-1">
                <button v-for="(label, key) in tabs" :key="key" type="button"
                    :aria-pressed="selectedTab === key"
                    class="rounded-md px-3 py-1.5 text-sm font-medium"
                    :class="selectedTab === key ? 'bg-white text-indigo-700 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                    @click="emit('tabChange', key)">
                    {{ label }}
                </button>
            </div>
        </div>
    </div>
</template>
