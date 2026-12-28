<template>
	<div class="demo">
		<header>
			<div class="demo__sizes">
				<button
					v-for="size in [24, 2000]"
					:key="size"
					type="button"
					:aria-pressed="count === size"
					@click="count = size">
					{{ size }} Fotos
				</button>
			</div>
			<output>{{ result }}</output>
		</header>
		<BookView
			:key="count"
			class="demo__book"
			title="Sommer in den Bergen"
			:pages="pages"
			:picture-url="pictureUrl" />
	</div>
</template>

<script setup lang="ts">
import type { Photo } from '../../src/types.ts'

import { computed, onMounted, ref } from 'vue'
import BookView from '../../src/components/BookView.vue'
import { paginate } from '../../src/layout/paginate.ts'

const PICTURES = 24

const count = ref(24)
const result = ref('Blättere, um die Bildrate zu messen')

/** Sizes of the pictures 1 to 24 */
const PORTRAITS = [3, 6, 9, 12, 15, 18]

const pages = computed(() => paginate({
	title: 'Sommer in den Bergen',
	coverFileId: null,
	settings: { density: 'mixed', sort: 'takenAt' },
	photos: Array.from({ length: count.value }, (_, i): Photo => {
		const portrait = PORTRAITS.includes(i % PICTURES + 1)
		return {
			fileId: i + 1,
			name: `Beispielbild ${i + 1}`,
			takenAt: new Date(Date.UTC(2026, 5, 20 + i, 12)).toISOString().slice(0, 19),
			width: 3,
			height: portrait ? 4 : 2,
		}
	}),
}))

/**
 * @param fileId Number of the photo
 */
function pictureUrl(fileId: number): string {
	return `photos/${(fileId - 1) % PICTURES + 1}.jpg`
}

onMounted(() => {
	// The library shows a shadow exactly while a page moves
	let times: number[] = []
	const measure = (time: number) => {
		const moving = [...document.querySelectorAll<HTMLElement>('.stf__outerShadow, .stf__hardShadow')]
			.some((shadow) => shadow.style.display === 'block')
		if (moving) {
			times.push(time)
		} else if (times.length > 0) {
			if (times.length > 5) {
				const gaps = times.slice(1).map((value, i) => value - times[i])
				const rate = Math.round(1000 * gaps.length / (times.at(-1)! - times[0]))
				result.value = `${rate} Bilder/s, längste Pause ${Math.round(Math.max(...gaps))} ms`
			}
			times = []
		}
		requestAnimationFrame(measure)
	}
	requestAnimationFrame(measure)
})
</script>

<style scoped>
.demo {
	display: flex;
	flex-direction: column;
	height: 100%;
}

.demo__book {
	flex: 1;
}

header {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 4px 16px;
	padding: 8px 16px 0;
}

output {
	font-size: 14px;
	font-variant-numeric: tabular-nums;
}

.demo__sizes {
	display: flex;
}

button {
	min-height: 44px;
	padding: 0 12px;
	border: 0;
	border-bottom: 2px solid transparent;
	background: none;
	color: inherit;
	font: inherit;
	cursor: pointer;
}

button[aria-pressed=true] {
	border-color: currentColor;
	font-weight: 600;
}
</style>
