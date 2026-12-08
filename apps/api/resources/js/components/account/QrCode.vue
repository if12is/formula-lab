<script setup>
/**
 * A QR code drawn in the browser from a text (the otpauth link of the two-step setup), so the secret never goes to an outside service.
 * Always dark on white, in light and dark mode alike: scanners need the contrast, and the white quiet zone is part of the code.
 */
import { computed } from 'vue';
import qrcode from 'qrcode-generator';

const props = defineProps({
    value: { type: String, required: true },
    label: { type: String, required: true },
    size: { type: Number, default: 192 },
});

// type 0 = the smallest version that fits, error correction M. The output is an SVG made of our own data, not user markup.
const svg = computed(() => {
    const code = qrcode(0, 'M');
    code.addData(props.value);
    code.make();

    return code.createSvgTag({ cellSize: 4, margin: 4, scalable: true });
});
</script>

<template>
    <div class="qr-code overflow-hidden rounded-lg border border-line bg-white p-2" :style="{ width: `${size}px`, height: `${size}px` }" role="img" :aria-label="label" data-testid="two-factor-qr" v-html="svg" />
</template>

<style scoped>
.qr-code :deep(svg) {
    display: block;
    width: 100%;
    height: 100%;
}
</style>
