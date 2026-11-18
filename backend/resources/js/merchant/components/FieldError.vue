<template>
    <span v-if="errors?.length" class="mt-1 block text-xs font-medium leading-5 text-brand-700">{{ errors[0] }}</span>
</template>

<script setup>
defineProps({ errors: { type: Array, default: () => [] } });
</script>
