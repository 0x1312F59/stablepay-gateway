<script setup lang="ts">
import type { InvoiceStatus } from '../lib/api';
import { statusLabel } from '../lib/format';

defineProps<{ status: InvoiceStatus }>();
</script>

<template>
    <span class="status" :class="`status-${status}`">{{ statusLabel[status] }}</span>
</template>
