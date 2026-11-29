<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const isCustomer = computed(() => user.value?.role === 'pelanggan');

const isOpen = ref(false);
const input = ref('');
const loading = ref(false);
const errorMessage = ref('');
const messagesEndRef = ref(null);
const inputRef = ref(null);

const initialMessage = () => ({
    role: 'model',
    text: 'Halo! Saya Asisten AI WireShoes. Ada yang bisa dibantu soal layanan cuci/reparasi sepatu, tarif awal, voucher, atau status pesanan?',
});

const messages = ref([initialMessage()]);

const quickPrompts = computed(() => [
    'Sepatu saya kotor dan sol agak lepas, pilih layanan apa?',
    'Berapa tarif awal layanan WireShoes?',
    'Bagaimana cara dapat dan pakai voucher?',
    ...(isCustomer.value ? ['Cek status pesanan terakhir saya'] : []),
]);

function scrollToBottom() {
    nextTick(() => {
        messagesEndRef.value?.scrollIntoView({ behavior: 'smooth', block: 'end' });
    });
}

function toggleOpen() {
    isOpen.value = !isOpen.value;

    if (isOpen.value) {
        nextTick(() => {
            scrollToBottom();
            inputRef.value?.focus();
        });
    }
}

function resetChat() {
    messages.value = [initialMessage()];
    errorMessage.value = '';
    input.value = '';
}

async function sendMessage(presetText = null) {
    const text = (presetText ?? input.value).trim();

    if (!text || loading.value) return;

    const history = messages.value
        .slice(1)
        .slice(-8)
        .map(({ role, text: content }) => ({ role, text: content }));

    messages.value.push({ role: 'user', text });

    if (presetText === null) {
        input.value = '';
    }

    errorMessage.value = '';
    loading.value = true;
    scrollToBottom();

    try {
        const { data } = await window.axios.post(route('chatbot.reply'), {
            message: text,
            history,
        });

        messages.value.push({
            role: 'model',
            text: data.reply,
        });
    } catch (error) {
        messages.value.pop();

        if (!input.value) {
            input.value = text;
        }

        const status = error.response?.status;

        if (status === 429) {
            errorMessage.value = 'Terlalu banyak pesan dalam waktu singkat. Coba lagi sebentar.';
        } else if (status === 422) {
            errorMessage.value = error.response?.data?.errors?.message?.[0]
                ?? 'Pesan tidak valid. Periksa kembali pertanyaan Anda.';
        } else {
            errorMessage.value = error.response?.data?.message
                ?? 'Maaf, asisten AI sedang tidak dapat dihubungi. Coba lagi nanti.';
        }
    } finally {
        loading.value = false;
        scrollToBottom();
    }
}

function parseSegments(text) {
    const cleaned = String(text ?? '')
        .replace(/\s*\(\/(?:layanan|pesanan-saya)\)/gi, '')
        .replace(/\/pesanan-saya\b/gi, 'menu Pesanan Saya')
        .replace(/\/layanan\b/gi, 'menu Layanan');

    const pattern = /(\*\*[^*]+\*\*|menu\s+Pesanan\s+Saya|menu\s+Layanan)/gi;
    const segments = [];
    let lastIndex = 0;
    let match;

    while ((match = pattern.exec(cleaned)) !== null) {
        if (match.index > lastIndex) {
            segments.push({ type: 'text', value: cleaned.slice(lastIndex, match.index) });
        }

        const token = match[0];

        if (token.startsWith('**') && token.endsWith('**')) {
            segments.push({ type: 'bold', value: token.slice(2, -2) });
        } else if (user.value && !isCustomer.value) {
            segments.push({ type: 'bold', value: token });
        } else if (/pesanan\s+saya/i.test(token)) {
            segments.push({
                type: 'link',
                label: 'Pesanan Saya',
                href: isCustomer.value ? route('orders.mine') : route('login'),
            });
        } else {
            segments.push({
                type: 'link',
                label: 'Layanan',
                href: isCustomer.value ? route('services.index') : route('login'),
            });
        }

        lastIndex = pattern.lastIndex;
    }

    if (lastIndex < cleaned.length) {
        segments.push({ type: 'text', value: cleaned.slice(lastIndex) });
    }

    return segments;
}

function handleKeydown(event) {
    if (event.key === 'Escape' && isOpen.value) {
        isOpen.value = false;
    }
}

onMounted(() => window.addEventListener('keydown', handleKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', handleKeydown));
</script>

<template>
    <div class="fixed bottom-5 right-5 z-50 flex flex-col items-end">
        <section
            v-if="isOpen"
            role="dialog"
            aria-label="Asisten AI WireShoes"
            class="mb-3 flex h-[32rem] max-h-[75vh] w-[calc(100vw-2.5rem)] flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl sm:w-96"
        >
            <header class="flex items-center justify-between bg-red-700 px-4 py-3 text-white">
                <div class="flex items-center gap-2.5">
                    <span class="grid size-8 place-items-center rounded-full bg-white/15" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                            stroke-linecap="round" stroke-linejoin="round" class="size-4">
                            <path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3z" />
                            <path d="M5 18l.8 1.8L7.6 20.6l-1.8.8L5 23l-.8-1.6-1.8-.8 1.8-.8L5 18z" />
                        </svg>
                    </span>
                    <div>
                        <h2 class="text-sm font-semibold leading-tight">Asisten WireShoes</h2>
                        <p class="text-[11px] text-red-100">Tanya layanan, tarif awal, atau pesanan</p>
                    </div>
                </div>

                <div class="flex items-center gap-1">
                    <button
                        v-if="messages.length > 1"
                        type="button"
                        class="rounded-lg px-2 py-1 text-xs font-medium text-red-100 transition hover:bg-white/15 hover:text-white"
                        @click="resetChat"
                    >
                        Reset
                    </button>
                    <button
                        type="button"
                        aria-label="Tutup asisten AI"
                        class="rounded-lg p-1.5 text-red-100 transition hover:bg-white/15 hover:text-white"
                        @click="isOpen = false"
                    >
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" class="size-4">
                            <path d="M18 6L6 18M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </header>

            <div
                role="log"
                aria-live="polite"
                class="flex-1 space-y-3 overflow-y-auto bg-slate-50 px-4 py-3 text-sm"
            >
                <div
                    v-for="(msg, index) in messages"
                    :key="index"
                    class="flex"
                    :class="msg.role === 'user' ? 'justify-end' : 'justify-start'"
                >
                    <div
                        class="max-w-[85%] whitespace-pre-line rounded-2xl px-3.5 py-2.5 leading-relaxed shadow-xs"
                        :class="msg.role === 'user'
                            ? 'rounded-br-sm bg-red-700 text-white'
                            : 'rounded-bl-sm border border-slate-200 bg-white text-slate-800'"
                    >
                        <template v-if="msg.role === 'user'">
                            {{ msg.text }}
                        </template>
                        <template v-else>
                            <template v-for="(seg, sIdx) in parseSegments(msg.text)" :key="sIdx">
                                <strong v-if="seg.type === 'bold'" class="font-semibold text-slate-900">{{ seg.value }}</strong>
                                <Link
                                    v-else-if="seg.type === 'link'"
                                    :href="seg.href"
                                    class="font-semibold text-red-700 underline decoration-red-300 underline-offset-2 hover:text-red-800"
                                    @click="isOpen = false"
                                >
                                    menu {{ seg.label }}
                                </Link>
                                <template v-else>{{ seg.value }}</template>
                            </template>
                        </template>
                    </div>
                </div>

                <div v-if="messages.length === 1 && !loading" class="flex flex-wrap gap-1.5 pt-1">
                    <button
                        v-for="prompt in quickPrompts"
                        :key="prompt"
                        type="button"
                        class="rounded-full border border-red-200 bg-white px-3 py-1.5 text-left text-xs font-medium text-red-800 transition hover:border-red-300 hover:bg-red-50"
                        @click="sendMessage(prompt)"
                    >
                        {{ prompt }}
                    </button>
                </div>

                <div v-if="loading" class="flex justify-start">
                    <div class="inline-flex items-center gap-1 rounded-2xl rounded-bl-sm border border-slate-200 bg-white px-3.5 py-2.5 text-slate-500">
                        <span class="size-1.5 animate-bounce rounded-full bg-slate-400 [animation-delay:-0.2s]" />
                        <span class="size-1.5 animate-bounce rounded-full bg-slate-400 [animation-delay:-0.1s]" />
                        <span class="size-1.5 animate-bounce rounded-full bg-slate-400" />
                    </div>
                </div>

                <p
                    v-if="errorMessage"
                    role="alert"
                    class="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700"
                >
                    {{ errorMessage }}
                </p>

                <div ref="messagesEndRef" />
            </div>

            <form
                class="flex items-center gap-2 border-t border-slate-200 bg-white p-3"
                @submit.prevent="sendMessage()"
            >
                <input
                    ref="inputRef"
                    v-model="input"
                    type="text"
                    maxlength="500"
                    :disabled="loading"
                    placeholder="Tulis pertanyaan Anda..."
                    aria-label="Pertanyaan untuk Asisten AI WireShoes"
                    class="min-w-0 flex-1 rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:border-red-600 focus:outline-none focus:ring-2 focus:ring-red-600/20 disabled:bg-slate-100"
                >
                <button
                    type="submit"
                    :disabled="loading || !input.trim()"
                    class="inline-flex shrink-0 items-center justify-center rounded-xl bg-red-700 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-red-800 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    Kirim
                </button>
            </form>
        </section>

        <button
            type="button"
            :aria-expanded="isOpen"
            aria-label="Buka Asisten AI WireShoes"
            class="inline-flex items-center gap-2 rounded-full bg-red-700 px-4 py-3 text-sm font-semibold text-white shadow-lg transition hover:bg-red-800 focus:outline-none focus:ring-4 focus:ring-red-700/30"
            @click="toggleOpen"
        >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round" class="size-5" aria-hidden="true">
                <path v-if="isOpen" d="M18 6L6 18M6 6l12 12" />
                <path v-else d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z" />
            </svg>
            <span>{{ isOpen ? 'Tutup' : 'Tanya AI' }}</span>
        </button>
    </div>
</template>