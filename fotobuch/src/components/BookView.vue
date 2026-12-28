<template>
	<section class="book-view" :aria-label="title">
		<div class="book-view__stage">
			<FlipBook
				ref="book"
				:pages="pages"
				:picture-url="pictureUrl"
				@change="visible = $event" />
		</div>
		<nav class="book-view__bar" :aria-label="t('fotobuch', 'Pages')">
			<button
				type="button"
				:disabled="visible[0] === 0"
				:aria-label="t('fotobuch', 'Previous page')"
				@click="book?.prev()">
				<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15.400 7.400 14 6l-6 6 6 6 1.400-1.400L10.800 12z" /></svg>
			</button>
			<span aria-live="polite">{{ position }}</span>
			<button
				type="button"
				:disabled="visible.at(-1) === pages.length - 1"
				:aria-label="t('fotobuch', 'Next page')"
				@click="book?.next()">
				<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8.600 7.400 10 6l6 6-6 6-1.400-1.400L13.200 12z" /></svg>
			</button>
		</nav>
	</section>
</template>

<script setup lang="ts">
import type { BookPage, Photo } from '../types.ts'

import { translate as t } from '@nextcloud/l10n'
import { computed, onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue'
import FlipBook from './FlipBook.vue'

const props = defineProps<{
	title: string
	pages: BookPage[]
	pictureUrl: (photo: Photo) => string
}>()

const book = useTemplateRef('book')
const visible = ref<number[]>([0])

const position = computed(() => t('fotobuch', '{page} of {total}', {
	page: visible.value.map((index) => index + 1).join('–'),
	total: props.pages.length,
}))

/**
 * @param event Any key press on the page
 */
function onKeydown(event: KeyboardEvent) {
	const target = event.target as HTMLElement
	if (event.altKey || event.ctrlKey || event.metaKey || target.closest?.('input, textarea, select, [contenteditable]')) {
		return
	}
	const actions: Record<string, () => void> = {
		ArrowRight: () => book.value?.next(),
		ArrowLeft: () => book.value?.prev(),
		Home: () => book.value?.goTo(0),
		End: () => book.value?.goTo(props.pages.length - 1),
	}
	if (event.key in actions) {
		event.preventDefault()
		actions[event.key]()
	}
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))
</script>

<style scoped>
.book-view {
	display: flex;
	flex-direction: column;
	height: 100%;
	min-height: 0;
	background: var(--color-background-dark, #dcdad5);
}

.book-view__stage {
	flex: 1;
	min-height: 0;
	padding: 16px 16px 0;
	overflow: hidden;
}

.book-view__bar {
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 12px;
	padding: 8px 16px;
	font-variant-numeric: tabular-nums;
}

.book-view__bar span {
	min-width: 8em;
	text-align: center;
}

.book-view__bar button {
	display: grid;
	place-items: center;
	width: 44px;
	height: 44px;
	margin: 0;
	padding: 0;
	border: 0;
	border-radius: 50%;
	background: transparent;
	color: inherit;
	cursor: pointer;
}

.book-view__bar button:hover:not(:disabled) {
	background: rgb(127 127 127 / 20%);
}

.book-view__bar button:focus-visible {
	outline: 2px solid currentColor;
}

.book-view__bar button:disabled {
	opacity: .3;
	cursor: default;
}

.book-view__bar svg {
	width: 28px;
	height: 28px;
	fill: currentColor;
}
</style>
