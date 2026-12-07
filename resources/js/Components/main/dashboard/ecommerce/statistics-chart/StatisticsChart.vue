<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import CardHeader from './CardHeader.vue';

const props = defineProps({
    days: { type: Array, required: true },
    month: { type: String, default: '' },
    months: { type: Object, default: () => ({}) },
});

const selectedTab = ref('overview');
const hoveredIndex = ref(null);
const containerRef = ref(null);
const containerWidth = ref(840);
let resizeObserver = null;

onMounted(() => {
    if (!containerRef.value) return;

    const updateWidth = () => {
        if (containerRef.value) {
            containerWidth.value = Math.max(420, Math.round(containerRef.value.clientWidth));
        }
    };

    updateWidth();

    if (typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(updateWidth);
        resizeObserver.observe(containerRef.value);
    }
});

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
});

const channels = [
    { key: 'online', name: 'Online', color: '#465FFF' },
    { key: 'toko', name: 'Toko', color: '#9CB9FF' },
];

const shortDateFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    timeZone: 'Asia/Makassar',
});

const fullDateFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'Asia/Makassar',
});

const numberFormat = new Intl.NumberFormat('id-ID');

const viewBoxHeight = 280;
const pad = { top: 16, right: 16, bottom: 32, left: 36 };
const viewBoxWidth = computed(() => containerWidth.value);
const plotWidth = computed(() => Math.max(200, viewBoxWidth.value - pad.left - pad.right));
const plotHeight = viewBoxHeight - pad.top - pad.bottom;

const visibleChannels = computed(() => channels.filter(
    ({ key }) => selectedTab.value === 'overview' || selectedTab.value === key,
));

const labels = computed(() => props.days.map(({ tanggal }) => {
    const date = new Date(`${tanggal}T00:00:00+08:00`);

    return {
        short: props.days.length > 10 ? shortDateFormat.format(date) : fullDateFormat.format(date),
        full: fullDateFormat.format(date),
    };
}));

const labelStep = computed(() => {
    const count = props.days.length;
    if (count <= 10) return 1;
    if (viewBoxWidth.value >= 760) return 2;

    return 4;
});

const shouldShowLabel = (index) => {
    const last = props.days.length - 1;
    if (index === 0 || index === last) return true;
    if (last - index < labelStep.value) return false;

    return index % labelStep.value === 0;
};

const total = computed(() => visibleChannels.value
    .flatMap(({ key }) => props.days.map((day) => Number(day[key] ?? 0)))
    .reduce((sum, value) => sum + value, 0));

const axis = computed(() => {
    const values = visibleChannels.value.flatMap(({ key }) =>
        props.days.map((day) => Number(day[key] ?? 0)),
    );
    const max = Math.max(1, ...values);
    const step = Math.ceil(max / 4);
    const ticks = Math.ceil(max / step);
    const top = ticks * step;

    return {
        max: top,
        ticks: Array.from({ length: ticks + 1 }, (_, i) => i * step),
    };
});

const xFor = (index) => {
    const count = props.days.length;
    if (count <= 1) return pad.left + plotWidth.value / 2;

    return pad.left + (index / (count - 1)) * plotWidth.value;
};

const yFor = (value) => pad.top + plotHeight - (value / axis.value.max) * plotHeight;

const chartSeries = computed(() => visibleChannels.value.map((channel) => {
    const points = props.days.map((day, index) => {
        const value = Number(day[channel.key] ?? 0);

        return { x: xFor(index), y: yFor(value), value };
    });

    const linePath = points
        .map((pt, i) => `${i === 0 ? 'M' : 'L'} ${pt.x.toFixed(1)} ${pt.y.toFixed(1)}`)
        .join(' ');

    const baseY = (pad.top + plotHeight).toFixed(1);
    const areaPath = points.length
        ? `${linePath} L ${points[points.length - 1].x.toFixed(1)} ${baseY} L ${points[0].x.toFixed(1)} ${baseY} Z`
        : '';

    return { ...channel, points, linePath, areaPath };
}));

const hoveredDay = computed(() => {
    if (hoveredIndex.value === null || !props.days[hoveredIndex.value]) return null;
    const idx = hoveredIndex.value;

    return {
        index: idx,
        label: labels.value[idx].full,
        xPercent: (xFor(idx) / viewBoxWidth.value) * 100,
        items: visibleChannels.value.map((channel) => ({
            ...channel,
            value: Number(props.days[idx][channel.key] ?? 0),
        })),
    };
});

function changeMonth(bulan) {
    hoveredIndex.value = null;
    router.get(route('dashboard'), { bulan }, {
        preserveState: true,
        preserveScroll: true,
        only: ['statistikPesanan', 'bulanStatistik', 'pilihanBulan'],
    });
}
</script>

<template>
    <section class="w-full rounded-2xl border border-slate-200 bg-white p-4 sm:p-6" aria-label="Statistik pesanan">
        <CardHeader
            :selected-tab="selectedTab"
            :total="total"
            :month="month"
            :months="months"
            @tab-change="selectedTab = $event"
            @month-change="changeMonth"
        />

        <div class="w-full overflow-x-auto">
            <div ref="containerRef" class="relative w-full min-w-[420px] sm:min-w-0" @mouseleave="hoveredIndex = null">
                <svg
                    :viewBox="`0 0 ${viewBoxWidth} ${viewBoxHeight}`"
                    class="block h-[280px] w-full"
                    role="img"
                    aria-label="Grafik pesanan bulanan"
                >
                    <defs>
                        <linearGradient
                            v-for="series in chartSeries"
                            :id="`grad-${series.key}`"
                            :key="series.key"
                            x1="0"
                            y1="0"
                            x2="0"
                            y2="1"
                        >
                            <stop offset="0%" :stop-color="series.color" stop-opacity="0.45" />
                            <stop offset="100%" :stop-color="series.color" stop-opacity="0" />
                        </linearGradient>
                    </defs>

                    <g v-for="tick in axis.ticks" :key="tick">
                        <line
                            :x1="pad.left"
                            :x2="viewBoxWidth - pad.right"
                            :y1="yFor(tick)"
                            :y2="yFor(tick)"
                            stroke="#E2E8F0"
                            stroke-width="1"
                        />
                        <text
                            :x="pad.left - 8"
                            :y="yFor(tick) + 4"
                            text-anchor="end"
                            class="fill-slate-500 text-[11px]"
                        >
                            {{ numberFormat.format(tick) }}
                        </text>
                    </g>

                    <g v-for="series in chartSeries" :key="series.key">
                        <path v-if="series.areaPath" :d="series.areaPath" :fill="`url(#grad-${series.key})`" />
                        <path
                            v-if="series.linePath"
                            :d="series.linePath"
                            fill="none"
                            :stroke="series.color"
                            stroke-width="2"
                            stroke-linejoin="round"
                            stroke-linecap="round"
                        />
                    </g>

                    <line
                        v-if="hoveredDay"
                        :x1="xFor(hoveredDay.index)"
                        :x2="xFor(hoveredDay.index)"
                        :y1="pad.top"
                        :y2="pad.top + plotHeight"
                        stroke="#94A3B8"
                        stroke-dasharray="4 4"
                        stroke-width="1"
                    />

                    <g v-for="series in chartSeries" :key="`pts-${series.key}`">
                        <circle
                            v-for="(pt, idx) in series.points"
                            :key="idx"
                            :cx="pt.x"
                            :cy="pt.y"
                            :r="hoveredIndex === idx ? 4.5 : 0"
                            :fill="series.color"
                            stroke="#FFFFFF"
                            stroke-width="2"
                        />
                    </g>

                    <g v-for="(label, idx) in labels" :key="idx">
                        <text
                            v-if="shouldShowLabel(idx)"
                            :x="xFor(idx)"
                            :y="viewBoxHeight - 8"
                            text-anchor="middle"
                            class="fill-slate-500 text-[11px]"
                        >
                            {{ label.short }}
                        </text>
                        <rect
                            :x="xFor(idx) - (plotWidth / Math.max(1, days.length)) / 2"
                            :y="pad.top"
                            :width="plotWidth / Math.max(1, days.length)"
                            :height="plotHeight"
                            fill="transparent"
                            @mouseenter="hoveredIndex = idx"
                        />
                    </g>
                </svg>

                <div
                    v-if="hoveredDay"
                    class="pointer-events-none absolute top-2 z-10 rounded-lg border border-slate-200 bg-white/95 px-3 py-2 text-xs shadow-md"
                    :style="{
                        left: `${Math.min(Math.max(hoveredDay.xPercent, 14), 84)}%`,
                        transform: 'translateX(-50%)',
                    }"
                >
                    <p class="mb-1 font-semibold text-slate-900">{{ hoveredDay.label }}</p>
                    <div
                        v-for="item in hoveredDay.items"
                        :key="item.key"
                        class="flex items-center justify-between gap-4 text-slate-700"
                    >
                        <span class="flex items-center gap-1.5">
                            <span class="h-2 w-2 rounded-full" :style="{ backgroundColor: item.color }" />
                            {{ item.name }}
                        </span>
                        <span class="font-medium text-slate-900">
                            {{ numberFormat.format(item.value) }} pesanan
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-3 flex items-center justify-center gap-5 text-xs text-slate-600">
            <span v-for="channel in visibleChannels" :key="channel.key" class="inline-flex items-center gap-1.5">
                <span class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: channel.color }" />
                {{ channel.name }}
            </span>
        </div>
    </section>
</template>
