<template>
	<section
		ref="root"
		class="book-view"
		:class="{ 'book-view--full': full }"
		:aria-label="title">
		<div class="book-view__stage">
			<FlipBook
				ref="book"
				:pages="pages"
				:picture-url="(fileId) => pictureUrl(fileId, PAGE_SIZE)"
				@change="visible = $event"
				@open="opened = $event" />
		</div>
		<nav class="book-view__bar" :aria-label="t('fotobuch', 'Pages')">
			<div class="book-view__side">
				<slot v-if="!full" />
			</div>
			<button
				type="button"
				:disabled="visible[0] === 0"
				:aria-label="t('fotobuch', 'Previous page')"
				@click="book?.prev()">
				<BookIcon name="prev" />
			</button>
			<span aria-live="polite">{{ position }}</span>
			<button
				type="button"
				:disabled="visible.at(-1) === pages.length - 1"
				:aria-label="t('fotobuch', 'Next page')"
				@click="book?.next()">
				<BookIcon name="next" />
			</button>
			<div class="book-view__side book-view__side--end">
				<button
					type="button"
					:disabled="firstVisiblePhoto === undefined"
					:title="t('fotobuch', 'View photo')"
					:aria-label="t('fotobuch', 'View photo')"
					@click="opened = firstVisiblePhoto ?? null">
					<BookIcon name="zoom" />
				</button>
				<button
					type="button"
					:title="full ? t('fotobuch', 'Leave full screen') : t('fotobuch', 'Full screen')"
					:aria-label="full ? t('fotobuch', 'Leave full screen') : t('fotobuch', 'Full screen')"
					@click="setFull(!full)">
					<BookIcon :name="full ? 'leave' : 'full'" />
				</button>
			</div>
		</nav>
		<PhotoViewer
			v-if="opened !== null"
			:photos="photos"
			:start="opened"
			:picture-url="(fileId) => pictureUrl(fileId, VIEWER_SIZE)"
			@close="onViewerClosed" />
	</section>
</template>

<script setup lang="ts">
import type { BookPage } from '../types.ts'

import { translate as t } from '@nextcloud/l10n'
import { computed, onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue'
import BookIcon from './BookIcon.vue'
import FlipBook from './FlipBook.vue'
import PhotoViewer from './PhotoViewer.vue'

const props = defineProps<{
	title: string
	pages: BookPage[]
	pictureUrl: (fileId: number, size: number) => string
}>()

const PAGE_SIZE = 1024
const VIEWER_SIZE = 2048

const root = useTemplateRef('root')
const book = useTemplateRef('book')
const visible = ref<number[]>([0])
const opened = ref<number | null>(null)
const full = ref(false)

const slotsOf = (page: BookPage) => page.kind === 'photos' ? page.slots : []
const photos = computed(() => props.pages.flatMap(slotsOf).map(({ photo }) => photo))
const firstVisiblePhoto = computed(() => visible.value.flatMap((index) => slotsOf(props.pages[index]))[0]?.photo.fileId)

const position = computed(() => t('fotobuch', '{page} of {total}', {
	page: visible.value.map((index) => index + 1).join('–'),
	total: props.pages.length,
}))

/**
 * Continue in the book where the viewer was left
 *
 * @param fileId Photo that was shown last
 */
function onViewerClosed(fileId: number) {
	opened.value = null
	const page = props.pages.findIndex((page) => slotsOf(page).some(({ photo }) => photo.fileId === fileId))
	if (page >= 0 && !visible.value.includes(page)) {
		book.value?.goTo(page)
	}
}

/**
 * Safari on the iPhone has no full screen for pages, there the book at least covers the Nextcloud header
 *
 * @param value On or off
 */
async function setFull(value: boolean) {
	full.value = value
	if (value) {
		await root.value?.requestFullscreen?.().catch(() => {})
	} else if (document.fullscreenElement) {
		await document.exitFullscreen()
	}
}

function onFullscreenChange() {
	if (!document.fullscreenElement) {
		full.value = false
	}
}

/**
 * @param event Any key press on the page
 */
function onKeydown(event: KeyboardEvent) {
	const target = event.target as HTMLElement
	if (opened.value !== null || event.altKey || event.ctrlKey || event.metaKey
		|| target.closest?.('input, textarea, select, dialog, [role=dialog], [contenteditable]')) {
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
	} else if (event.key === 'Escape' && full.value) {
		setFull(false)
	}
}

onMounted(() => {
	window.addEventListener('keydown', onKeydown)
	document.addEventListener('fullscreenchange', onFullscreenChange)
})
onBeforeUnmount(() => {
	window.removeEventListener('keydown', onKeydown)
	document.removeEventListener('fullscreenchange', onFullscreenChange)
})
</script>

<style scoped>
.book-view {
	display: flex;
	flex-direction: column;
	height: 100%;
	min-height: 0;
	background: var(--color-background-dark, #dcdad5);
}

.book-view--full {
	position: fixed;
	inset: 0;
	z-index: 9000;
	height: auto;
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
	gap: 4px;
	padding: 8px;
	font-variant-numeric: tabular-nums;
}

.book-view__bar > span {
	min-width: 6.5em;
	text-align: center;
	white-space: nowrap;
}

.book-view__side {
	display: flex;
	flex: 1;
	min-width: 0;
}

.book-view__side--end {
	justify-content: flex-end;
}

.book-view__bar :deep(button) {
	display: grid;
	flex: none;
	place-items: center;
	width: 44px;
	height: 44px;
	min-height: 0;
	margin: 0;
	padding: 0;
	border: 0;
	border-radius: 50%;
	background: transparent;
	color: inherit;
	cursor: pointer;
}

.book-view__bar :deep(button:hover:not(:disabled)) {
	background: rgb(127 127 127 / 20%);
}

.book-view__bar :deep(button:focus-visible) {
	outline: 2px solid currentColor;
}

.book-view__bar :deep(button:disabled) {
	opacity: .3;
	cursor: default;
}
</style>
