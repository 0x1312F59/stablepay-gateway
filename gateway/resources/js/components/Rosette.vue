<script setup lang="ts">
// A guilloché rosette, the fine-line pattern printed on banknotes and cheques, drawn from
// overlapping hypotrochoids. When `sealed` it becomes the "paid" seal of the payment slip.
import { computed } from 'vue';

const props = withDefaults(defineProps<{ sealed?: boolean; label?: string }>(), { sealed: false, label: 'Paid' });

function gcd(a: number, b: number): number {
    return b === 0 ? a : gcd(b, a % b);
}

/** Path of x = (R−r)cos t + d·cos((R−r)t/r), y = (R−r)sin t − d·sin((R−r)t/r), scaled to `radius`. */
function hypotrochoid(R: number, r: number, d: number, radius: number, rotate = 0): string {
    const turns = r / gcd(R, r);
    const steps = 360 * turns;
    const scale = radius / (R - r + d);
    const points: string[] = [];
    for (let i = 0; i <= steps; i++) {
        const t = (i / steps) * 2 * Math.PI * turns;
        const k = ((R - r) / r) * t;
        const x = (R - r) * Math.cos(t) + d * Math.cos(k);
        const y = (R - r) * Math.sin(t) - d * Math.sin(k);
        const angle = rotate + Math.atan2(y, x);
        const length = Math.hypot(x, y) * scale;
        points.push(`${(length * Math.cos(angle)).toFixed(2)},${(length * Math.sin(angle)).toFixed(2)}`);
    }
    return `M${points.join('L')}Z`;
}

const curves = computed(() => [
    hypotrochoid(15, 4, 6, 96),
    hypotrochoid(15, 4, 6, 96, Math.PI / 15),
    hypotrochoid(12, 7, 5, 70),
    hypotrochoid(9, 4, 3, 44, Math.PI / 9),
]);
</script>

<template>
    <svg class="rosette" :class="{ sealed: props.sealed }" viewBox="-100 -100 200 200" aria-hidden="true">
        <path v-for="(d, i) in curves" :key="i" :d="d" />
        <g v-if="props.sealed" class="rosette-seal">
            <circle r="34" />
            <text y="9">{{ props.label }}</text>
        </g>
    </svg>
</template>
