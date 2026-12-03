<script setup lang="ts">
import { computed, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        modelValue: number | string | null | undefined;
        max?: number;
        min?: number;
        placeholder?: string;
        inputClass?: string;
        required?: boolean;
    }>(),
    {
        min: 0,
        placeholder: '0',
        inputClass: '',
        required: false,
    }
);

const emit = defineEmits<{
    (e: 'update:modelValue', value: number): void;
    (e: 'input', value: number): void;
}>();

const isFocused = ref(false);

const displayValue = computed(() => {
    const raw = props.modelValue;
    if (raw === null || raw === undefined || raw === '') {
        return '';
    }
    const num = Number(raw);
    if (Number.isNaN(num)) {
        return '';
    }
    if (num === 0 && isFocused.value) {
        return '';
    }
    return Math.trunc(num).toLocaleString('id-ID');
});

const onInput = (event: Event) => {
    const target = event.target as HTMLInputElement;
    const digits = target.value.replace(/[^0-9]/g, '');
    let num = digits === '' ? 0 : parseInt(digits, 10);

    if (props.max !== undefined && num > props.max) {
        num = props.max;
    }

    target.value = num === 0 && digits === '' ? '' : num.toLocaleString('id-ID');
    emit('update:modelValue', num);
    emit('input', num);
};

const onBlur = () => {
    isFocused.value = false;
    const raw = Number(props.modelValue ?? 0);
    if (props.min !== undefined && raw < props.min) {
        emit('update:modelValue', props.min);
        emit('input', props.min);
    }
};
</script>

<template>
    <input
        :value="displayValue"
        type="text"
        inputmode="numeric"
        :required="required"
        :placeholder="placeholder"
        :class="inputClass"
        @focus="isFocused = true"
        @blur="onBlur"
        @input="onInput"
    />
</template>
