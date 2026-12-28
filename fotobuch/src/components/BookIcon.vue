<template>
	<svg viewBox="0 0 24 24" aria-hidden="true"><path :d="PATHS[name]" /></svg>
</template>

<script setup lang="ts">
/** Outlines of the Material Design Icons (Apache 2.0) */
const PATHS = {
	prev: 'M15.41 16.58 10.83 12l4.58-4.59L14 6l-6 6 6 6z',
	next: 'M8.59 16.58 13.17 12 8.59 7.41 10 6l6 6-6 6z',
	close: 'M19 6.41 17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z',
	back: 'M20 11v2H8l5.5 5.5-1.42 1.42L4.16 12l7.92-7.92L13.500 5.500 8 11z',
	zoom: 'M9.500 3A6.500 6.500 0 0 1 16 9.500c0 1.610-.590 3.090-1.560 4.230l.270.270h.790l5 5-1.500 1.500-5-5v-.790l-.270-.270A6.516 6.516 0 0 1 9.500 16a6.500 6.500 0 1 1 0-13m0 2C7 5 5 7 5 9.500S7 14 9.500 14 14 12 14 9.500 12 5 9.500 5',
	full: 'M5 5h5v2H7v3H5zm9 0h5v5h-2V7h-3zm3 9h2v5h-5v-2h3zm-7 3v2H5v-5h2v3z',
	leave: 'M14 14h5v2h-3v3h-2zm-9 0h5v5H8v-3H5zm3-9h2v5H5V8h3zm11 3v2h-5V5h2v3z',
	plus: 'M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6z',
	edit: 'M20.710 7.040c.390-.390.390-1.040 0-1.410l-2.340-2.340c-.370-.390-1.020-.390-1.410 0l-1.840 1.830 3.750 3.750M3 17.250V21h3.750L17.810 9.930l-3.750-3.750z',
	delete: 'M19 4h-3.500l-1-1h-5l-1 1H5v2h14M6 19a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V7H6z',
	folder: 'M10 4H4c-1.110 0-2 .890-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-8z',
}

defineProps<{ name: keyof typeof PATHS }>()
</script>

<style scoped>
svg {
	display: block;
	width: 24px;
	height: 24px;
	fill: currentColor;
}
</style>
