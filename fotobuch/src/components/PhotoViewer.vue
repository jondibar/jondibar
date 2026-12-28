<template>
	<dialog
		ref="dialog"
		class="viewer"
		:aria-label="photo.name"
		@close="emit('close', photo.fileId)"
		@keydown="onKeydown"
		@pointerdown="onPointerDown"
		@pointerup="onPointerUp">
		<p v-if="failed" class="viewer__missing">
			{{ t('fotobuch', 'No preview for {name}', { name: photo.name }, { escape: false }) }}
		</p>
		<img
			v-else
			:key="photo.fileId"
			:src="pictureUrl(photo.fileId)"
			:alt="photo.name"
			draggable="false"
			@error="failed = true">
		<footer>
			<strong>{{ photo.name }}</strong>
			<span>{{ formatTakenAt(photo.takenAt) }}</span>
		</footer>
		<button
			v-if="index > 0"
			type="button"
			class="viewer__prev"
			:aria-label="t('fotobuch', 'Previous photo')"
			@click="go(-1)">
			<BookIcon name="prev" />
		</button>
		<button
			v-if="index < photos.length - 1"
			type="button"
			class="viewer__next"
			:aria-label="t('fotobuch', 'Next photo')"
			@click="go(1)">
			<BookIcon name="next" />
		</button>
		<button
			type="button"
			class="viewer__close"
			:aria-label="t('fotobuch', 'Close')"
			@click="dialog?.close()">
			<BookIcon name="close" />
		</button>
	</dialog>
</template>

<script setup lang="ts">
import type { Photo } from '../types.ts'

import { translate as t } from '@nextcloud/l10n'
import { computed, onMounted, ref, useTemplateRef, watch } from 'vue'
import BookIcon from './BookIcon.vue'
import { formatTakenAt } from '../format.ts'

const props = defineProps<{
	photos: Photo[]
	start: number
	pictureUrl: (fileId: number) => string
}>()

const emit = defineEmits<{
	/** With the photo that was shown last */
	close: [fileId: number]
}>()

const SWIPE = 40

const dialog = useTemplateRef('dialog')
const index = ref(Math.max(0, props.photos.findIndex(({ fileId }) => fileId === props.start)))
const photo = computed(() => props.photos[index.value])
const failed = ref(false)
let pressX: number | null = null

/**
 * @param step 1 or -1
 */
function go(step: number) {
	index.value = Math.min(Math.max(index.value + step, 0), props.photos.length - 1)
}

watch(index, () => {
	failed.value = false
	for (const neighbour of [props.photos[index.value + 1], props.photos[index.value - 1]]) {
		if (neighbour) {
			new Image().src = props.pictureUrl(neighbour.fileId)
		}
	}
}, { immediate: true })

/**
 * @param event Any key press in the dialog
 */
function onKeydown(event: KeyboardEvent) {
	const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key]
	if (step) {
		event.preventDefault()
		go(step)
	} else if (event.key === 'Escape') {
		// Within Nextcloud the browser does not close the dialog on its own
		event.preventDefault()
		event.stopPropagation()
		dialog.value?.close()
	}
}

/**
 * @param event Start of a possible swipe
 */
function onPointerDown(event: PointerEvent) {
	pressX = event.isPrimary ? event.clientX : null
}

/**
 * @param event End of a possible swipe
 */
function onPointerUp(event: PointerEvent) {
	const moved = pressX === null ? 0 : event.clientX - pressX
	pressX = null
	if (Math.abs(moved) > SWIPE) {
		go(moved < 0 ? 1 : -1)
	}
}

onMounted(() => dialog.value?.showModal())
</script>

<style scoped>
.viewer {
	position: fixed;
	inset: 0;
	width: 100%;
	height: 100%;
	max-width: none;
	max-height: none;
	margin: 0;
	padding: 0;
	border: 0;
	background: #111;
	color: #fff;
	overflow: hidden;
	user-select: none;
	-webkit-user-select: none;
	touch-action: pan-y pinch-zoom;
}

.viewer img {
	display: block;
	width: 100%;
	height: calc(100% - 56px);
	object-fit: contain;
}

.viewer__missing {
	display: grid;
	place-items: center;
	height: calc(100% - 56px);
	margin: 0;
	padding: 24px;
	overflow-wrap: anywhere;
}

.viewer footer {
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 0 16px;
	height: 56px;
	padding: 0 16px;
	font-size: 14px;
	line-height: 1.3;
}

.viewer footer strong {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.viewer footer span {
	flex: none;
}

.viewer button {
	position: absolute;
	display: grid;
	place-items: center;
	width: 48px;
	height: 48px;
	min-height: 0;
	margin: 0;
	padding: 0;
	border: 0;
	border-radius: 50%;
	background: rgb(0 0 0 / 50%);
	color: #fff;
	cursor: pointer;
}

.viewer button:hover,
.viewer button:focus-visible {
	background: rgb(0 0 0 / 80%);
	outline: 2px solid #fff;
}

.viewer__prev {
	left: 12px;
	top: calc(50% - 52px);
}

.viewer__next {
	right: 12px;
	top: calc(50% - 52px);
}

.viewer__close {
	right: 12px;
	top: 12px;
}
</style>
