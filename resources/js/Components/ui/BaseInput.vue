<script setup>
import { computed, ref } from 'vue';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    modelValue: { type: [String, Number], default: '' },
    label: { type: String, default: '' },
    // text | email | password | textarea | ...
    type: { type: String, default: 'text' },
    name: { type: String, default: '' },
    error: { type: String, default: '' },
    hint: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue']);

const inputEl = ref(null);
const showPassword = ref(false);

const fieldId = computed(() => (props.name ? `field-${props.name}` : undefined));
const isPassword = computed(() => props.type === 'password');
const resolvedType = computed(() => (isPassword.value && showPassword.value ? 'text' : props.type));

const fieldClass = computed(() => [
    'block w-full rounded-xl border bg-white px-4 py-3 text-slate-800 placeholder:text-slate-400',
    'transition focus:outline-none focus:ring-2',
    isPassword.value ? 'pr-12' : '',
    props.error
        ? 'border-red-500 focus:border-red-600 focus:ring-red-200'
        : 'border-slate-300 focus:border-red-700 focus:ring-red-200',
]);

const onInput = (event) => emit('update:modelValue', event.target.value);

defineExpose({ focus: () => inputEl.value?.focus() });
</script>

<template>
    <div>
        <label
            v-if="label"
            :for="fieldId"
            class="mb-1.5 block text-sm font-semibold text-slate-700"
        >
            {{ label }}
        </label>

        <textarea
            v-if="type === 'textarea'"
            ref="inputEl"
            v-bind="$attrs"
            :id="fieldId"
            :name="name"
            :value="modelValue"
            :class="fieldClass"
            :aria-invalid="!!error"
            rows="3"
            @input="onInput"
        />

        <div v-else class="relative">
            <input
                ref="inputEl"
                v-bind="$attrs"
                :id="fieldId"
                :name="name"
                :type="resolvedType"
                :value="modelValue"
                :class="fieldClass"
                :aria-invalid="!!error"
                @input="onInput"
            />

            <button
                v-if="isPassword"
                type="button"
                :aria-label="showPassword ? 'Sembunyikan password' : 'Lihat password'"
                :aria-pressed="showPassword"
                class="absolute inset-y-0 right-0 flex items-center px-3.5 text-slate-400 transition hover:text-slate-700 focus:outline-none focus-visible:text-red-700"
                @click="showPassword = !showPassword"
            >
                <svg
                    v-if="!showPassword"
                    class="h-5 w-5"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                    <circle cx="12" cy="12" r="3" />
                </svg>

                <svg
                    v-else
                    class="h-5 w-5"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="m3 3 18 18" />
                    <path d="M10.584 10.587a2 2 0 0 0 2.828 2.83" />
                    <path d="M9.363 5.365A9.466 9.466 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
                    <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
                </svg>
            </button>
        </div>

        <p v-if="hint && !error" class="mt-1.5 text-sm text-slate-500">{{ hint }}</p>
        <p v-if="error" class="mt-1.5 text-sm font-medium text-red-600" role="alert">
            {{ error }}
        </p>
    </div>
</template>