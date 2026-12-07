<script setup>
import { computed, onUnmounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const props = defineProps({
    repairService: {
        type: Object,
        default: null,
    },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);

const shoeModels = [
    {
        id: 'low_sneaker',
        name: 'Sneakers Low-Top',
        subtitle: 'Ala Court / Dunk / AF1',
        defaultLabel: 'Sneakers Low-Top',
    },
    {
        id: 'high_top',
        name: 'Sneakers High-Top',
        subtitle: 'Ala High-Cut Basket / Retro',
        defaultLabel: 'Sneakers High-Top',
    },
    {
        id: 'runner',
        name: 'Running / Lifestyle',
        subtitle: 'Sporty & Bantalan Empuk',
        defaultLabel: 'Sepatu Running',
    },
    {
        id: 'canvas_skate',
        name: 'Canvas / Skate',
        subtitle: 'Ala Vulcanized / Slip-On',
        defaultLabel: 'Sepatu Canvas / Skate',
    },
];

const soleTypes = [
    {
        id: 'cupsole',
        name: 'Cup Sole Klasik',
        tag: 'Terpopuler',
        description: 'Sol karet kokoh dengan dinding samping rata dan alur jahit keliling.',
        extraDays: 0,
    },
    {
        id: 'vulcanized',
        name: 'Vulcanized Waffle',
        tag: 'Ringkas',
        description: 'Profil ramping dengan toe bumper depan dan foxing tape klasik.',
        extraDays: 0,
    },
    {
        id: 'chunky_eva',
        name: 'Chunky EVA Runner',
        tag: 'Nyaman',
        description: 'Midsole tebal ringan dan ergonomis untuk pemakaian jalan jauh.',
        extraDays: 1,
    },
    {
        id: 'trail_lug',
        name: 'Trail / Vibram Lug',
        tag: 'Anti-Slip',
        description: 'Outsole bergerigi dalam berdaya cengkeram tinggi untuk medan berat.',
        extraDays: 1,
    },
    {
        id: 'gum_retro',
        name: 'Gum / Retro Flat',
        tag: 'Klasik',
        description: 'Tampilan vintage berkarakter karet natural yang tahan gesekan.',
        extraDays: 0,
    },
];

const oldSoleConditions = [
    { id: 'yellowed', label: 'Menguning (Yellowing)' },
    { id: 'cracked', label: 'Retak / Terlepas' },
    { id: 'worn', label: 'Aus & Tipis' },
];

const upperColorPresets = [
    { name: 'Putih Bersih', hex: '#F8FAFC' },
    { name: 'Hitam Matte', hex: '#1E293B' },
    { name: 'Merah Crimson', hex: '#B91C1C' },
    { name: 'Navy', hex: '#1E3A8A' },
    { name: 'Cream / Bone', hex: '#EFECE6' },
    { name: 'Olive', hex: '#4D5D3B' },
    { name: 'Abu-abu', hex: '#64748B' },
    { name: 'Cokelat Suede', hex: '#7C4D30' },
];

const accentColorPresets = [
    { name: 'Hitam', hex: '#0F172A' },
    { name: 'Merah WireShoes', hex: '#B91C1C' },
    { name: 'Putih', hex: '#FFFFFF' },
    { name: 'Abu-abu', hex: '#94A3B8' },
    { name: 'Biru Royal', hex: '#2563EB' },
    { name: 'Emas / Tan', hex: '#B45309' },
];

const midsoleColorPresets = [
    { name: 'Putih Bersih', hex: '#FFFFFF' },
    { name: 'Sail / Vintage', hex: '#F3EAD8' },
    { name: 'Hitam', hex: '#18181B' },
    { name: 'Abu-abu Muda', hex: '#CBD5E1' },
    { name: 'Merah', hex: '#B91C1C' },
];

const outsoleColorPresets = [
    { name: 'Gum Brown', hex: '#B47B44' },
    { name: 'Hitam', hex: '#111827' },
    { name: 'Putih', hex: '#F1F5F9' },
    { name: 'Merah Bata', hex: '#991B1B' },
    { name: 'Ice Blue', hex: '#BAE6FD' },
    { name: 'Abu Gelap', hex: '#475569' },
];

const quickPresets = [
    {
        name: 'Putih + Gum Klasik',
        model: 'low_sneaker',
        sole: 'cupsole',
        upper: '#F8FAFC',
        accent: '#0F172A',
        midsole: '#FFFFFF',
        outsole: '#B47B44',
        stitch: true,
        foxing: false,
    },
    {
        name: 'Retro Sail Vintage',
        model: 'high_top',
        sole: 'cupsole',
        upper: '#EFECE6',
        accent: '#B91C1C',
        midsole: '#F3EAD8',
        outsole: '#111827',
        stitch: true,
        foxing: false,
    },
    {
        name: 'Skate Waffle Hitam',
        model: 'canvas_skate',
        sole: 'vulcanized',
        upper: '#1E293B',
        accent: '#FFFFFF',
        midsole: '#FFFFFF',
        outsole: '#B47B44',
        stitch: false,
        foxing: true,
    },
    {
        name: 'Trail Outdoor Olive',
        model: 'runner',
        sole: 'trail_lug',
        upper: '#4D5D3B',
        accent: '#18181B',
        midsole: '#CBD5E1',
        outsole: '#111827',
        stitch: false,
        foxing: false,
    },
];

const selectedModel = ref('low_sneaker');
const selectedSole = ref('cupsole');
const oldCondition = ref('yellowed');
const upperColor = ref('#F8FAFC');
const accentColor = ref('#B91C1C');
const midsoleColor = ref('#FFFFFF');
const outsoleColor = ref('#B47B44');
const sidewallStitch = ref(true);
const foxingStripe = ref(true);
const customShoeName = ref('');
const compareMode = ref('split'); // 'split' | 'after' | 'before'
const sliderPercent = ref(58);
const uploadedPhotoUrl = ref(null);
const uploadedPhotoName = ref('');
const photoInputRef = ref(null);
const previewSvgRef = ref(null);
const isDownloading = ref(false);

const activeModelObj = computed(() => shoeModels.find((m) => m.id === selectedModel.value) ?? shoeModels[0]);
const activeSoleObj = computed(() => soleTypes.find((s) => s.id === selectedSole.value) ?? soleTypes[0]);

const currency = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
});

const estimatedPrice = computed(() => Number(props.repairService?.harga ?? 35000));
const estimatedDays = computed(() => Number(props.repairService?.estimasi_hari ?? 5) + activeSoleObj.value.extraDays);

function colorLabel(hex, presets) {
    const normalized = hex.toUpperCase();
    const match = presets.find((p) => p.hex.toUpperCase() === normalized);
    return match ? match.name : `Kustom ${normalized}`;
}

const finishingSummary = computed(() => {
    const parts = [sidewallStitch.value ? 'Jahit keliling' : 'Tanpa jahit keliling'];

    if (selectedSole.value === 'vulcanized' && foxingStripe.value) {
        parts.push('Garis foxing tape');
    }

    return parts.join(' · ');
});

const specNote = computed(() => {
    const parts = [
        `Ganti sole ${activeSoleObj.value.name}`,
        `midsole ${colorLabel(midsoleColor.value, midsoleColorPresets)}`,
        `outsole ${colorLabel(outsoleColor.value, outsoleColorPresets)}`,
    ];

    if (selectedSole.value === 'vulcanized' && foxingStripe.value) {
        parts.push('dengan garis foxing tape');
    }

    parts.push(sidewallStitch.value ? 'dengan jahit keliling' : 'tanpa jahit keliling');

    return `${parts.join(', ')}.`;
});

const orderHref = computed(() => {
    if (user.value) {
        switch (user.value.role) {
            case 'teknisi':
                return route('staff.teknisi');
            case 'kurir':
                return route('staff.kurir');
            case 'pelanggan':
                break;
            default:
                return route('dashboard');
        }
    }

    if (!user.value) {
        return route('register');
    }

    const label = customShoeName.value.trim() || activeModelObj.value.defaultLabel;
    const warna = colorLabel(upperColor.value, upperColorPresets);

    return route('services.index', {
        label_sepatu: label,
        warna,
        catatan: specNote.value,
        treatment: props.repairService?.nama ?? 'Reparasi',
    });
});

const orderButtonLabel = computed(() => {
    if (!user.value) return 'Daftar & Pesan Ini';

    switch (user.value.role) {
        case 'pelanggan':
            return 'Pesan Swap Sole Ini';
        case 'teknisi':
            return 'Buka Kerja Teknisi';
        case 'kurir':
            return 'Buka Tugas Kurir';
        default:
            return 'Buka Dashboard';
    }
});

const afterClipStyle = computed(() => {
    if (compareMode.value === 'after') {
        return { clipPath: 'inset(0 0 0 0)' };
    }
    if (compareMode.value === 'before') {
        return { clipPath: 'inset(0 100% 0 0)' };
    }
    return { clipPath: `inset(0 ${100 - sliderPercent.value}% 0 0)` };
});

function applyPreset(preset) {
    selectedModel.value = preset.model;
    selectedSole.value = preset.sole;
    upperColor.value = preset.upper;
    accentColor.value = preset.accent;
    midsoleColor.value = preset.midsole;
    outsoleColor.value = preset.outsole;
    sidewallStitch.value = preset.stitch;
    foxingStripe.value = preset.foxing;
    compareMode.value = 'split';
}

function handlePhotoUpload(event) {
    const file = event.target.files?.[0];
    if (!file) return;

    if (uploadedPhotoUrl.value) {
        URL.revokeObjectURL(uploadedPhotoUrl.value);
    }

    uploadedPhotoUrl.value = URL.createObjectURL(file);
    uploadedPhotoName.value = file.name;
    event.target.value = '';
}

function clearUploadedPhoto() {
    if (uploadedPhotoUrl.value) {
        URL.revokeObjectURL(uploadedPhotoUrl.value);
    }
    uploadedPhotoUrl.value = null;
    uploadedPhotoName.value = '';
    if (photoInputRef.value) {
        photoInputRef.value.value = '';
    }
}

function darkenHex(hex, amount = 0.18) {
    const clean = hex.replace('#', '');
    if (clean.length !== 6) return '#334155';
    const num = parseInt(clean, 16);
    const r = Math.max(0, Math.round(((num >> 16) & 255) * (1 - amount)));
    const g = Math.max(0, Math.round(((num >> 8) & 255) * (1 - amount)));
    const b = Math.max(0, Math.round((num & 255) * (1 - amount)));
    return `#${((1 << 24) + (r << 16) + (g << 8) + b).toString(16).slice(1)}`;
}

const upperShade = computed(() => darkenHex(upperColor.value, 0.14));
const upperStroke = computed(() => darkenHex(upperColor.value, 0.35));
const midsoleStroke = computed(() => darkenHex(midsoleColor.value, 0.25));
const outsoleStroke = computed(() => darkenHex(outsoleColor.value, 0.32));

const oldMidsoleColor = computed(() => {
    if (oldCondition.value === 'yellowed') return '#D9C382';
    if (oldCondition.value === 'worn') return '#A8A29E';
    return '#D6D3D1';
});

const oldOutsoleColor = computed(() => {
    if (oldCondition.value === 'yellowed') return '#9A7B3E';
    if (oldCondition.value === 'worn') return '#57534E';
    return '#44403C';
});

async function downloadPreviewPng() {
    if (!previewSvgRef.value || isDownloading.value) return;
    isDownloading.value = true;
    let url = null;

    try {
        const clonedSvg = previewSvgRef.value.cloneNode(true);
        clonedSvg.removeAttribute('style');
        clonedSvg.removeAttribute('class');
        clonedSvg.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        clonedSvg.setAttribute('width', '1040');
        clonedSvg.setAttribute('height', '540');

        const serializer = new XMLSerializer();
        const svgString = serializer.serializeToString(clonedSvg);
        const svgBlob = new Blob([svgString], { type: 'image/svg+xml;charset=utf-8' });
        url = URL.createObjectURL(svgBlob);

        const img = new Image();
        await new Promise((resolve, reject) => {
            img.onload = resolve;
            img.onerror = reject;
            img.src = url;
        });

        const canvas = document.createElement('canvas');
        canvas.width = 1200;
        canvas.height = 760;
        const ctx = canvas.getContext('2d');

        // Background
        ctx.fillStyle = '#FFFFFF';
        ctx.fillRect(0, 0, canvas.width, canvas.height);

        // Subtle header bar
        ctx.fillStyle = '#B91C1C';
        ctx.fillRect(0, 0, canvas.width, 74);
        ctx.fillStyle = '#FFFFFF';
        ctx.font = 'bold 28px sans-serif';
        ctx.fillText('WIRESHOES — Preview Swap Sole', 40, 47);

        // Draw SVG shoe preview
        ctx.drawImage(img, 80, 95, 1040, 540);

        // Footer specs
        ctx.fillStyle = '#F8FAFC';
        ctx.fillRect(0, 650, canvas.width, 110);
        ctx.fillStyle = '#0F172A';
        ctx.font = 'bold 22px sans-serif';
        ctx.fillText(
            `${activeModelObj.value.name}  •  Sole Baru: ${activeSoleObj.value.name}`,
            40,
            695,
        );
        ctx.fillStyle = '#475569';
        ctx.font = '18px sans-serif';
        ctx.fillText(
            `Midsole: ${colorLabel(midsoleColor.value, midsoleColorPresets)}   |   Outsole: ${colorLabel(outsoleColor.value, outsoleColorPresets)}   |   Jahit Keliling: ${sidewallStitch.value ? 'Ya' : 'Tidak'}`,
            40,
            728,
        );

        const pngUrl = canvas.toDataURL('image/png');
        const a = document.createElement('a');
        a.href = pngUrl;
        a.download = `wireshoes-swapsole-${selectedSole.value}.png`;
        a.click();
    } catch (error) {
        console.error('Gagal mengunduh preview PNG:', error);
    } finally {
        if (url) {
            URL.revokeObjectURL(url);
        }
        isDownloading.value = false;
    }
}

onUnmounted(() => {
    if (uploadedPhotoUrl.value) {
        URL.revokeObjectURL(uploadedPhotoUrl.value);
    }
});
</script>

<template>
    <div class="grid gap-8 lg:grid-cols-12">
        <!-- Left / Preview Stage -->
        <div class="space-y-5 lg:col-span-7">
            <div class="overflow-hidden rounded-3xl border border-red-100 bg-white shadow-sm">
                <!-- Top Toolbar -->
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-slate-50/70 px-5 py-3.5">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-2.5 w-2.5 rounded-full bg-red-600" />
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-700">
                            Studio Preview Swap Sole
                        </span>
                    </div>

                    <div class="inline-flex rounded-xl border border-slate-200 bg-white p-1 text-xs font-semibold">
                        <button
                            type="button"
                            class="rounded-lg px-3 py-1.5 transition"
                            :class="compareMode === 'before' ? 'bg-slate-800 text-white' : 'text-slate-600 hover:text-slate-900'"
                            @click="compareMode = 'before'"
                        >
                            Sebelum
                        </button>
                        <button
                            type="button"
                            class="rounded-lg px-3 py-1.5 transition"
                            :class="compareMode === 'split' ? 'bg-red-700 text-white' : 'text-slate-600 hover:text-slate-900'"
                            @click="compareMode = 'split'"
                        >
                            Bandingkan
                        </button>
                        <button
                            type="button"
                            class="rounded-lg px-3 py-1.5 transition"
                            :class="compareMode === 'after' ? 'bg-emerald-700 text-white' : 'text-slate-600 hover:text-slate-900'"
                            @click="compareMode = 'after'"
                        >
                            Sole Baru
                        </button>
                    </div>
                </div>

                <!-- Interactive Before/After Shoe Stage -->
                <div class="relative select-none bg-gradient-to-b from-slate-50 via-white to-red-50/30 p-4 sm:p-6">
                    <div class="relative mx-auto aspect-[16/10] w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-inner">
                        <!-- Subtle Studio Grid -->
                        <div
                            class="pointer-events-none absolute inset-0 opacity-40"
                            style="background-image: radial-gradient(#cbd5e1 1px, transparent 1px); background-size: 20px 20px;"
                        />

                        <!-- BEFORE LAYER (Old / Worn Sole) -->
                        <svg
                            viewBox="0 0 640 380"
                            class="absolute inset-0 h-full w-full"
                            aria-label="Preview kondisi sole lama"
                        >
                            <ellipse cx="325" cy="332" rx="225" ry="18" fill="#0F172A" fill-opacity="0.09" />

                            <!-- Upper Silhouette (shared) -->
                            <g :fill="upperColor" :stroke="upperStroke" stroke-width="2.5" stroke-linejoin="round">
                                <!-- Low Sneaker Upper -->
                                <template v-if="selectedModel === 'low_sneaker'">
                                    <path d="M128,255 L118,176 C126,160 152,165 166,184 C188,210 232,196 266,154 L318,136 C360,178 416,204 490,214 C525,220 544,238 542,256 Z" />
                                    <path d="M118,176 C124,205 132,235 128,255 L205,255 C208,225 194,195 168,184 Z" :fill="upperShade" />
                                    <path d="M362,165 L490,214 C462,226 420,224 388,205 Z" :fill="upperShade" />
                                </template>

                                <!-- High-Top Upper -->
                                <template v-else-if="selectedModel === 'high_top'">
                                    <path d="M126,255 L118,104 C132,96 176,100 198,118 L244,140 L312,136 C358,178 418,204 492,214 C526,220 544,238 542,256 Z" />
                                    <path d="M118,104 L126,255 L202,255 L196,158 C178,138 144,126 118,104 Z" :fill="upperShade" />
                                    <path d="M120,136 L206,144 L206,162 L120,152 Z" :fill="accentColor" />
                                </template>

                                <!-- Runner Upper -->
                                <template v-else-if="selectedModel === 'runner'">
                                    <path d="M120,252 L114,174 C128,162 152,172 170,188 C204,210 238,184 268,144 L316,134 C362,174 422,202 504,214 C534,220 546,236 540,252 Z" />
                                    <path d="M114,174 L122,252 L212,252 C202,212 174,186 138,172 Z" :fill="upperShade" />
                                    <path d="M380,178 C430,196 476,208 522,220 L540,252 L428,252 C412,222 396,198 380,178 Z" :fill="upperShade" />
                                </template>

                                <!-- Canvas / Skate Upper -->
                                <template v-else>
                                    <path d="M126,255 L118,172 C136,162 162,172 184,192 C214,210 248,192 274,154 L316,144 C358,182 418,208 492,218 C524,224 542,238 540,255 Z" />
                                    <path d="M448,210 C492,216 534,226 540,255 L458,255 C454,238 452,224 448,210 Z" fill="#F8FAFC" />
                                </template>

                                <!-- Accent Side Panel / Swoosh -->
                                <path
                                    d="M214,222 C264,234 328,224 388,188 C394,184 398,190 392,196 C340,236 270,250 206,236 Z"
                                    :fill="accentColor"
                                    stroke="none"
                                />
                                <!-- Tongue & Laces -->
                                <path d="M262,150 L292,118 C306,112 324,120 330,136 L316,154 Z" :fill="upperShade" />
                                <g stroke="#FFFFFF" stroke-width="4" stroke-linecap="round">
                                    <line x1="286" y1="152" x2="314" y2="144" />
                                    <line x1="306" y1="168" x2="334" y2="158" />
                                    <line x1="328" y1="184" x2="356" y2="174" />
                                    <line x1="352" y1="198" x2="378" y2="188" />
                                </g>
                            </g>

                            <!-- OLD / WORN SOLE -->
                            <g>
                                <path
                                    d="M124,254 L544,254 C548,274 542,292 522,296 L142,296 C126,294 120,274 124,254 Z"
                                    :fill="oldMidsoleColor"
                                    stroke="#78716C"
                                    stroke-width="2.5"
                                />
                                <path
                                    d="M126,294 L536,294 C534,308 524,314 504,314 L144,314 C130,312 126,304 126,294 Z"
                                    :fill="oldOutsoleColor"
                                    stroke="#44403C"
                                    stroke-width="2"
                                />
                                <!-- Wear / crack marks on old sole -->
                                <g v-if="oldCondition === 'cracked'" stroke="#44403C" stroke-width="2.2" fill="none">
                                    <path d="M240,255 L248,276 L238,295" />
                                    <path d="M368,255 L358,280 L370,298" />
                                    <path d="M446,294 L468,313" />
                                    <path d="M165,254 Q230,264 295,254" stroke-dasharray="4 3" />
                                </g>
                                <g v-else-if="oldCondition === 'worn'" fill="#292524" fill-opacity="0.22">
                                    <ellipse cx="188" cy="306" rx="45" ry="7" />
                                    <ellipse cx="470" cy="306" rx="52" ry="6" />
                                </g>
                                <g v-else fill="#92400E" fill-opacity="0.16">
                                    <rect x="145" y="264" width="380" height="20" rx="8" />
                                </g>
                            </g>
                        </svg>

                        <!-- AFTER LAYER (New Swap Sole) -->
                        <svg
                            ref="previewSvgRef"
                            viewBox="0 0 640 380"
                            class="absolute inset-0 h-full w-full"
                            :style="afterClipStyle"
                            aria-label="Preview hasil Swap Sole baru"
                        >
                            <ellipse cx="325" cy="336" rx="228" ry="18" fill="#0F172A" fill-opacity="0.11" />

                            <!-- Upper Silhouette (shared) -->
                            <g :fill="upperColor" :stroke="upperStroke" stroke-width="2.5" stroke-linejoin="round">
                                <template v-if="selectedModel === 'low_sneaker'">
                                    <path d="M128,255 L118,176 C126,160 152,165 166,184 C188,210 232,196 266,154 L318,136 C360,178 416,204 490,214 C525,220 544,238 542,256 Z" />
                                    <path d="M118,176 C124,205 132,235 128,255 L205,255 C208,225 194,195 168,184 Z" :fill="upperShade" />
                                    <path d="M362,165 L490,214 C462,226 420,224 388,205 Z" :fill="upperShade" />
                                </template>

                                <template v-else-if="selectedModel === 'high_top'">
                                    <path d="M126,255 L118,104 C132,96 176,100 198,118 L244,140 L312,136 C358,178 418,204 492,214 C526,220 544,238 542,256 Z" />
                                    <path d="M118,104 L126,255 L202,255 L196,158 C178,138 144,126 118,104 Z" :fill="upperShade" />
                                    <path d="M120,136 L206,144 L206,162 L120,152 Z" :fill="accentColor" />
                                </template>

                                <template v-else-if="selectedModel === 'runner'">
                                    <path d="M120,252 L114,174 C128,162 152,172 170,188 C204,210 238,184 268,144 L316,134 C362,174 422,202 504,214 C534,220 546,236 540,252 Z" />
                                    <path d="M114,174 L122,252 L212,252 C202,212 174,186 138,172 Z" :fill="upperShade" />
                                    <path d="M380,178 C430,196 476,208 522,220 L540,252 L428,252 C412,222 396,198 380,178 Z" :fill="upperShade" />
                                </template>

                                <template v-else>
                                    <path d="M126,255 L118,172 C136,162 162,172 184,192 C214,210 248,192 274,154 L316,144 C358,182 418,208 492,218 C524,224 542,238 540,255 Z" />
                                    <path d="M448,210 C492,216 534,226 540,255 L458,255 C454,238 452,224 448,210 Z" fill="#F8FAFC" />
                                </template>

                                <path
                                    d="M214,222 C264,234 328,224 388,188 C394,184 398,190 392,196 C340,236 270,250 206,236 Z"
                                    :fill="accentColor"
                                    stroke="none"
                                />
                                <path d="M262,150 L292,118 C306,112 324,120 330,136 L316,154 Z" :fill="upperShade" />
                                <g stroke="#FFFFFF" stroke-width="4" stroke-linecap="round">
                                    <line x1="286" y1="152" x2="314" y2="144" />
                                    <line x1="306" y1="168" x2="334" y2="158" />
                                    <line x1="328" y1="184" x2="356" y2="174" />
                                    <line x1="352" y1="198" x2="378" y2="188" />
                                </g>
                            </g>

                            <!-- NEW SWAP SOLE: 1. Cup Sole Klasik -->
                            <g v-if="selectedSole === 'cupsole'">
                                <path
                                    d="M122,253 L546,253 C552,272 548,292 528,298 L138,298 C122,294 118,274 122,253 Z"
                                    :fill="midsoleColor"
                                    :stroke="midsoleStroke"
                                    stroke-width="2.5"
                                />
                                <path
                                    d="M126,296 L538,296 C536,312 524,318 504,318 L144,318 C130,318 124,308 126,296 Z"
                                    :fill="outsoleColor"
                                    :stroke="outsoleStroke"
                                    stroke-width="2.2"
                                />
                                <!-- Sidewall stitch groove -->
                                <path
                                    v-if="sidewallStitch"
                                    d="M132,265 L536,265"
                                    :stroke="accentColor"
                                    stroke-width="2"
                                    stroke-dasharray="7 5"
                                    stroke-linecap="round"
                                />
                                <path
                                    d="M136,288 L528,288"
                                    :stroke="midsoleStroke"
                                    stroke-width="1.4"
                                    stroke-opacity="0.55"
                                />
                                <!-- Tread ticks -->
                                <g :stroke="outsoleStroke" stroke-width="2">
                                    <line x1="168" y1="304" x2="168" y2="316" />
                                    <line x1="214" y1="304" x2="214" y2="316" />
                                    <line x1="260" y1="304" x2="260" y2="316" />
                                    <line x1="390" y1="304" x2="390" y2="316" />
                                    <line x1="438" y1="304" x2="438" y2="316" />
                                    <line x1="484" y1="304" x2="484" y2="316" />
                                </g>
                            </g>

                            <!-- NEW SWAP SOLE: 2. Vulcanized Waffle -->
                            <g v-else-if="selectedSole === 'vulcanized'">
                                <path
                                    d="M122,253 L546,253 C550,270 546,288 532,294 L134,294 C122,290 118,272 122,253 Z"
                                    :fill="midsoleColor"
                                    :stroke="midsoleStroke"
                                    stroke-width="2.5"
                                />
                                <!-- Toe Bumper -->
                                <path
                                    d="M482,253 L546,253 C550,268 548,286 534,294 L492,294 C488,280 484,266 482,253 Z"
                                    :fill="midsoleColor"
                                    :stroke="midsoleStroke"
                                    stroke-width="2"
                                />
                                <!-- Foxing Stripe -->
                                <path
                                    v-if="foxingStripe"
                                    d="M123,263 L546,263"
                                    :stroke="accentColor"
                                    stroke-width="3.2"
                                />
                                <path
                                    d="M126,294 L538,294 C536,306 524,312 504,312 L142,312 C128,312 124,304 126,294 Z"
                                    :fill="outsoleColor"
                                    :stroke="outsoleStroke"
                                    stroke-width="2"
                                />
                                <path
                                    v-if="sidewallStitch"
                                    d="M134,279 L534,279"
                                    :stroke="midsoleStroke"
                                    stroke-width="1.6"
                                    stroke-dasharray="5 5"
                                />
                            </g>

                            <!-- NEW SWAP SOLE: 3. Chunky EVA Runner -->
                            <g v-else-if="selectedSole === 'chunky_eva'">
                                <path
                                    d="M112,252 L548,252 C558,266 554,294 522,304 C440,308 330,302 225,308 C164,312 122,308 110,294 C102,280 104,264 112,252 Z"
                                    :fill="midsoleColor"
                                    :stroke="midsoleStroke"
                                    stroke-width="2.5"
                                />
                                <!-- Aerodynamic EVA Sculpt Lines -->
                                <path
                                    d="M128,274 Q220,290 315,272 Q420,256 532,276"
                                    fill="none"
                                    :stroke="accentColor"
                                    stroke-width="2.8"
                                    stroke-opacity="0.7"
                                />
                                <path
                                    d="M122,304 C180,314 235,310 315,306 C410,302 475,308 532,298 C538,312 520,322 492,322 L144,322 C126,322 118,314 122,304 Z"
                                    :fill="outsoleColor"
                                    :stroke="outsoleStroke"
                                    stroke-width="2.2"
                                />
                                <path
                                    v-if="sidewallStitch"
                                    d="M122,258 L540,258"
                                    :stroke="accentColor"
                                    stroke-width="1.8"
                                    stroke-dasharray="6 4"
                                />
                            </g>

                            <!-- NEW SWAP SOLE: 4. Trail / Vibram Lug -->
                            <g v-else-if="selectedSole === 'trail_lug'">
                                <path
                                    d="M120,252 L546,252 C550,270 544,288 524,292 L138,292 C122,288 116,272 120,252 Z"
                                    :fill="midsoleColor"
                                    :stroke="midsoleStroke"
                                    stroke-width="2.5"
                                />
                                <!-- Deep Lug Outsole -->
                                <path
                                    d="M122,290 L538,290 L534,306 L516,306 L510,322 L488,322 L482,308 L462,308 L456,322 L434,322 L428,308 L408,308 L402,322 L380,322 L374,308 L352,308 L346,322 L322,322 L316,308 L294,308 L288,322 L264,322 L258,308 L236,308 L230,322 L206,322 L200,308 L178,308 L172,322 L148,322 L142,308 L124,308 Z"
                                    :fill="outsoleColor"
                                    :stroke="outsoleStroke"
                                    stroke-width="2"
                                    stroke-linejoin="round"
                                />
                                <path
                                    v-if="sidewallStitch"
                                    d="M130,264 L536,264"
                                    :stroke="accentColor"
                                    stroke-width="2"
                                    stroke-dasharray="6 4"
                                />
                            </g>

                            <!-- NEW SWAP SOLE: 5. Gum / Retro Flat -->
                            <g v-else>
                                <path
                                    d="M124,253 L544,253 C548,266 544,280 530,284 L136,284 C124,280 120,266 124,253 Z"
                                    :fill="midsoleColor"
                                    :stroke="midsoleStroke"
                                    stroke-width="2.2"
                                />
                                <path
                                    d="M124,282 L542,282 C542,302 528,314 506,314 L142,314 C128,314 122,300 124,282 Z"
                                    :fill="outsoleColor"
                                    :stroke="outsoleStroke"
                                    stroke-width="2.4"
                                />
                                <path
                                    v-if="sidewallStitch"
                                    d="M132,292 L532,292"
                                    :stroke="midsoleColor"
                                    stroke-width="1.8"
                                    stroke-dasharray="7 5"
                                />
                            </g>
                        </svg>

                        <!-- Split Divider Line -->
                        <div
                            v-if="compareMode === 'split'"
                            class="pointer-events-none absolute inset-y-0 z-10 w-0.5 bg-red-600 shadow"
                            :style="{ left: `${sliderPercent}%` }"
                        >
                            <div class="absolute top-1/2 left-1/2 flex h-9 w-9 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border-2 border-red-600 bg-white text-xs font-bold text-red-700 shadow-md">
                                ↔
                            </div>
                        </div>

                        <!-- Corner Labels -->
                        <span
                            v-if="compareMode !== 'before'"
                            class="pointer-events-none absolute top-3 left-3 rounded-full bg-emerald-700/90 px-3 py-1 text-[11px] font-bold text-white shadow-sm"
                        >
                            SESUDAH · {{ activeSoleObj.name }}
                        </span>
                        <span
                            v-if="compareMode !== 'after'"
                            class="pointer-events-none absolute top-3 right-3 rounded-full bg-slate-800/85 px-3 py-1 text-[11px] font-bold text-white shadow-sm"
                        >
                            SEBELUM · Sole Lama
                        </span>
                    </div>

                    <!-- Comparison Range Slider & Before Condition -->
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-4">
                        <div v-if="compareMode === 'split'" class="flex min-w-[220px] flex-1 items-center gap-3">
                            <span class="text-xs font-semibold text-slate-500">Geser Perbandingan</span>
                            <input
                                v-model.number="sliderPercent"
                                type="range"
                                min="5"
                                max="95"
                                aria-label="Slider perbandingan sebelum dan sesudah"
                                class="h-2 flex-1 cursor-pointer accent-red-700"
                            />
                        </div>

                        <div v-if="compareMode !== 'after'" class="flex items-center gap-2 text-xs">
                            <span class="font-semibold text-slate-500">Kondisi sole lama:</span>
                            <select
                                v-model="oldCondition"
                                class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700"
                            >
                                <option v-for="cond in oldSoleConditions" :key="cond.id" :value="cond.id">
                                    {{ cond.label }}
                                </option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Quick Presets -->
                <div class="border-t border-slate-100 bg-white px-5 py-4">
                    <p class="mb-2.5 text-xs font-bold uppercase tracking-wider text-slate-500">
                        Inspirasi Kombinasi Populer
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="preset in quickPresets"
                            :key="preset.name"
                            type="button"
                            class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-slate-50 px-3.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:border-red-300 hover:bg-red-50 hover:text-red-700"
                            @click="applyPreset(preset)"
                        >
                            <span class="flex -space-x-1">
                                <span
                                    class="h-3 w-3 rounded-full border border-slate-300"
                                    :style="{ backgroundColor: preset.upper }"
                                />
                                <span
                                    class="h-3 w-3 rounded-full border border-slate-300"
                                    :style="{ backgroundColor: preset.midsole }"
                                />
                                <span
                                    class="h-3 w-3 rounded-full border border-slate-300"
                                    :style="{ backgroundColor: preset.outsole }"
                                />
                            </span>
                            {{ preset.name }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Optional Photo Reference Card -->
            <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">
                            Foto Sepatu Anda (Referensi Opsional)
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Unggah foto sepatu Anda agar lebih mudah mencocokkan warna upper dan tipe sole yang pas.
                        </p>
                    </div>

                    <div class="flex items-center gap-2">
                        <label class="cursor-pointer rounded-xl border border-red-200 bg-red-50 px-3.5 py-2 text-xs font-semibold text-red-700 transition hover:bg-red-100">
                            <span>{{ uploadedPhotoUrl ? 'Ganti Foto' : '+ Pilih Foto Sepatu' }}</span>
                            <input
                                ref="photoInputRef"
                                type="file"
                                accept="image/*"
                                class="hidden"
                                @change="handlePhotoUpload"
                            />
                        </label>
                        <button
                            v-if="uploadedPhotoUrl"
                            type="button"
                            class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50"
                            @click="clearUploadedPhoto"
                        >
                            Hapus
                        </button>
                    </div>
                </div>

                <div v-if="uploadedPhotoUrl" class="mt-4 flex flex-col gap-4 rounded-2xl border border-slate-100 bg-slate-50 p-3 sm:flex-row sm:items-center">
                    <img
                        :src="uploadedPhotoUrl"
                        :alt="uploadedPhotoName || 'Foto sepatu customer'"
                        class="h-32 w-full rounded-xl object-cover sm:w-44"
                    />
                    <div class="space-y-1.5 text-xs text-slate-600">
                        <p class="font-semibold text-slate-900">{{ uploadedPhotoName }}</p>
                        <p>
                            Cocokkan warna upper pada panel kanan dengan warna sepatu di foto Anda, lalu pilih model sole baru untuk melihat simulasinya.
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right / Customization & Order Summary -->
        <div class="space-y-5 lg:col-span-5">
            <div class="space-y-5 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <!-- 1. Shoe Silhouette -->
                <div>
                    <label class="mb-2 block text-xs font-bold uppercase tracking-wider text-slate-500">
                        1. Bentuk Sepatu Anda
                    </label>
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            v-for="model in shoeModels"
                            :key="model.id"
                            type="button"
                            class="rounded-2xl border p-3 text-left transition"
                            :class="selectedModel === model.id
                                ? 'border-red-600 bg-red-50/70 ring-1 ring-red-600'
                                : 'border-slate-200 bg-white hover:border-slate-300'"
                            @click="selectedModel = model.id"
                        >
                            <span class="block text-sm font-bold text-slate-900">{{ model.name }}</span>
                            <span class="block text-[11px] text-slate-500">{{ model.subtitle }}</span>
                        </button>
                    </div>
                </div>

                <!-- 2. New Sole Model -->
                <div>
                    <label class="mb-2 block text-xs font-bold uppercase tracking-wider text-slate-500">
                        2. Pilih Model Sole Baru (Swap Sole)
                    </label>
                    <div class="space-y-2">
                        <button
                            v-for="sole in soleTypes"
                            :key="sole.id"
                            type="button"
                            class="flex w-full items-start justify-between gap-3 rounded-2xl border p-3 text-left transition"
                            :class="selectedSole === sole.id
                                ? 'border-red-600 bg-red-50/70 ring-1 ring-red-600'
                                : 'border-slate-200 bg-white hover:border-slate-300'"
                            @click="selectedSole = sole.id"
                        >
                            <div>
                                <span class="block text-sm font-bold text-slate-900">{{ sole.name }}</span>
                                <span class="mt-0.5 block text-xs text-slate-600">{{ sole.description }}</span>
                            </div>
                            <span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-700">
                                {{ sole.tag }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- 3. Color Customization -->
                <div class="space-y-4 border-t border-slate-100 pt-4">
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">
                        3. Kustomisasi Warna
                    </p>

                    <!-- Upper Color -->
                    <div>
                        <div class="mb-1.5 flex items-center justify-between text-xs">
                            <span class="font-semibold text-slate-700">Warna Upper Sepatu</span>
                            <span class="font-mono text-slate-500">{{ upperColor }}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-for="c in upperColorPresets"
                                :key="c.hex"
                                type="button"
                                :title="c.name"
                                class="h-7 w-7 rounded-full border transition"
                                :class="upperColor.toUpperCase() === c.hex.toUpperCase() ? 'scale-110 border-red-700 ring-2 ring-red-200' : 'border-slate-300'"
                                :style="{ backgroundColor: c.hex }"
                                @click="upperColor = c.hex"
                            />
                            <label class="inline-flex cursor-pointer items-center gap-1 rounded-full border border-slate-200 px-2.5 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50">
                                <span>Lainnya</span>
                                <input v-model="upperColor" type="color" class="h-4 w-4 cursor-pointer border-0 bg-transparent p-0" />
                            </label>
                        </div>
                    </div>

                    <!-- Accent Color -->
                    <div>
                        <div class="mb-1.5 flex items-center justify-between text-xs">
                            <span class="font-semibold text-slate-700">Warna Aksen / Logo / Jahitan</span>
                            <span class="font-mono text-slate-500">{{ accentColor }}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-for="c in accentColorPresets"
                                :key="c.hex"
                                type="button"
                                :title="c.name"
                                class="h-7 w-7 rounded-full border transition"
                                :class="accentColor.toUpperCase() === c.hex.toUpperCase() ? 'scale-110 border-red-700 ring-2 ring-red-200' : 'border-slate-300'"
                                :style="{ backgroundColor: c.hex }"
                                @click="accentColor = c.hex"
                            />
                            <label class="inline-flex cursor-pointer items-center gap-1 rounded-full border border-slate-200 px-2.5 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50">
                                <span>Lainnya</span>
                                <input v-model="accentColor" type="color" class="h-4 w-4 cursor-pointer border-0 bg-transparent p-0" />
                            </label>
                        </div>
                    </div>

                    <!-- Midsole Color -->
                    <div>
                        <div class="mb-1.5 flex items-center justify-between text-xs">
                            <span class="font-semibold text-slate-700">Warna Midsole Baru</span>
                            <span class="font-mono text-slate-500">{{ midsoleColor }}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-for="c in midsoleColorPresets"
                                :key="c.hex"
                                type="button"
                                :title="c.name"
                                class="h-7 w-7 rounded-full border transition"
                                :class="midsoleColor.toUpperCase() === c.hex.toUpperCase() ? 'scale-110 border-red-700 ring-2 ring-red-200' : 'border-slate-300'"
                                :style="{ backgroundColor: c.hex }"
                                @click="midsoleColor = c.hex"
                            />
                            <label class="inline-flex cursor-pointer items-center gap-1 rounded-full border border-slate-200 px-2.5 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50">
                                <span>Lainnya</span>
                                <input v-model="midsoleColor" type="color" class="h-4 w-4 cursor-pointer border-0 bg-transparent p-0" />
                            </label>
                        </div>
                    </div>

                    <!-- Outsole Color -->
                    <div>
                        <div class="mb-1.5 flex items-center justify-between text-xs">
                            <span class="font-semibold text-slate-700">Warna Outsole Baru</span>
                            <span class="font-mono text-slate-500">{{ outsoleColor }}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-for="c in outsoleColorPresets"
                                :key="c.hex"
                                type="button"
                                :title="c.name"
                                class="h-7 w-7 rounded-full border transition"
                                :class="outsoleColor.toUpperCase() === c.hex.toUpperCase() ? 'scale-110 border-red-700 ring-2 ring-red-200' : 'border-slate-300'"
                                :style="{ backgroundColor: c.hex }"
                                @click="outsoleColor = c.hex"
                            />
                            <label class="inline-flex cursor-pointer items-center gap-1 rounded-full border border-slate-200 px-2.5 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50">
                                <span>Lainnya</span>
                                <input v-model="outsoleColor" type="color" class="h-4 w-4 cursor-pointer border-0 bg-transparent p-0" />
                            </label>
                        </div>
                    </div>

                    <!-- Detail Toggles -->
                    <div class="flex flex-wrap gap-4 pt-1">
                        <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-slate-700">
                            <input
                                v-model="sidewallStitch"
                                type="checkbox"
                                class="rounded border-slate-300 text-red-700 focus:ring-red-600"
                            />
                            Jahit Keliling (Sidewall Stitch)
                        </label>
                        <label
                            v-if="selectedSole === 'vulcanized'"
                            class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-slate-700"
                        >
                            <input
                                v-model="foxingStripe"
                                type="checkbox"
                                class="rounded border-slate-300 text-red-700 focus:ring-red-600"
                            />
                            Garis Foxing Tape
                        </label>
                    </div>
                </div>

                <!-- 4. Custom Shoe Name & Summary -->
                <div class="space-y-3 border-t border-slate-100 pt-4">
                    <label class="block text-xs font-semibold text-slate-700">
                        <span>Nama / Seri Sepatu Anda (opsional)</span>
                        <input
                            v-model="customShoeName"
                            type="text"
                            maxlength="100"
                            placeholder="Contoh: Nike Dunk Low Panda"
                            class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800"
                        />
                    </label>

                    <div class="rounded-2xl border border-red-100 bg-red-50/50 p-4 text-xs text-slate-700">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-slate-600">Estimasi Tarif Jasa</span>
                            <span class="text-base font-extrabold text-red-800">
                                Mulai {{ currency.format(estimatedPrice) }}
                            </span>
                        </div>
                        <div class="mt-1 flex items-center justify-between gap-2">
                            <span class="font-semibold text-slate-600">Estimasi Pengerjaan</span>
                            <span class="font-bold text-slate-900">± {{ estimatedDays }} hari</span>
                        </div>
                        <div class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 border-t border-red-100 pt-3 text-[11px]">
                            <div>
                                <span class="block text-slate-500">Model Sole</span>
                                <span class="font-semibold text-slate-800">{{ activeSoleObj.name }}</span>
                            </div>
                            <div>
                                <span class="block text-slate-500">Finishing</span>
                                <span class="font-semibold text-slate-800">{{ finishingSummary }}</span>
                            </div>
                            <div>
                                <span class="block text-slate-500">Midsole</span>
                                <span class="inline-flex items-center gap-1.5 font-semibold text-slate-800">
                                    <span
                                        class="h-2.5 w-2.5 shrink-0 rounded-full border border-slate-300"
                                        :style="{ backgroundColor: midsoleColor }"
                                    />
                                    <span>{{ colorLabel(midsoleColor, midsoleColorPresets) }}</span>
                                </span>
                            </div>
                            <div>
                                <span class="block text-slate-500">Outsole</span>
                                <span class="inline-flex items-center gap-1.5 font-semibold text-slate-800">
                                    <span
                                        class="h-2.5 w-2.5 shrink-0 rounded-full border border-slate-300"
                                        :style="{ backgroundColor: outsoleColor }"
                                    />
                                    <span>{{ colorLabel(outsoleColor, outsoleColorPresets) }}</span>
                                </span>
                            </div>
                        </div>
                        <p class="mt-2.5 text-[11px] text-slate-500">
                            * Harga final swap sole menyesuaikan jenis material &amp; ketersediaan sole setelah dicek kasir/teknisi.
                        </p>
                    </div>

                    <div class="flex flex-col gap-2.5 sm:flex-row">
                        <button
                            type="button"
                            :disabled="isDownloading"
                            class="inline-flex flex-1 items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-60"
                            @click="downloadPreviewPng"
                        >
                            {{ isDownloading ? 'Menyimpan...' : 'Unduh Preview PNG' }}
                        </button>

                        <Link
                            :href="orderHref"
                            class="inline-flex flex-1 items-center justify-center rounded-xl bg-red-700 px-4 py-3 text-center text-sm font-semibold text-white transition hover:bg-red-800"
                        >
                            {{ orderButtonLabel }}
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
