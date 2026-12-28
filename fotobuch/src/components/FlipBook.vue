<template>
	<div ref="host" class="fb-host" />
</template>

<script setup lang="ts">
import type { FlipEngine } from '../flip/FlipEngine.ts'
import type { PageElement } from '../flip/pageElements.ts'
import type { BookPage } from '../types.ts'

import { onBeforeUnmount, onMounted, useTemplateRef } from 'vue'
import { createPageElement } from '../flip/pageElements.ts'
import { createPageFlipEngine } from '../flip/pageFlipEngine.ts'
import { PAGE_RATIO } from '../layout/paginate.ts'

/*
 * The pages are handed over once. For another book, mount a new component via :key.
 */
const props = defineProps<{
	pages: BookPage[]
	pictureUrl: (fileId: number) => string
	startPage?: number
}>()

const emit = defineEmits<{
	change: [visible: number[]]
	/** A photo was tapped */
	open: [fileId: number]
}>()

defineExpose({
	next: () => engine?.next(),
	prev: () => engine?.prev(),
	goTo: (page: number) => engine?.goTo(page),
})

/** Two double pages before and after the visible one */
const PRELOAD = 4
/** Pictures further away than this are dropped from memory */
const KEEP = 12

const host = useTemplateRef('host')
let engine: FlipEngine | null = null
let elements: PageElement[] = []

/** Pages that are on screen for less than this, while a key is held down, load nothing */
const PASSING_MS = 150

let lastChange = -Infinity
let loadTimer: number | undefined

/**
 * @param visible Indexes of the pages on screen
 */
function onChange(visible: number[]) {
	window.clearTimeout(loadTimer)
	const now = performance.now()
	if (now - lastChange > PASSING_MS) {
		loadAround(visible)
	} else {
		loadTimer = window.setTimeout(() => loadAround(visible), PASSING_MS)
	}
	lastChange = now
	emit('change', visible)
}

/**
 * @param visible Indexes of the pages on screen
 */
function loadAround(visible: number[]) {
	const first = visible[0]
	const last = visible.at(-1)!
	elements.forEach((page, index) => {
		if (index >= first - PRELOAD && index <= last + PRELOAD) {
			page.load()
		} else if (index < first - KEEP || index > last + KEEP) {
			page.unload()
		}
	})
}

onMounted(() => {
	elements = props.pages.map((page) => createPageElement(page, props.pictureUrl))
	const motion = window.matchMedia('(prefers-reduced-motion: reduce)')
	engine = createPageFlipEngine({
		host: host.value!,
		pages: elements.map(({ element }) => element),
		startPage: props.startPage ?? 0,
		pageRatio: PAGE_RATIO,
		singlePageBelow: 600,
		reducedMotion: () => motion.matches,
		onChange,
		onTap(target) {
			const photo = target.closest<HTMLElement>('[data-file-id]')
			if (photo) {
				emit('open', Number(photo.dataset.fileId))
			}
			return photo !== null
		},
	})
})

onBeforeUnmount(() => {
	window.clearTimeout(loadTimer)
	engine?.destroy()
	engine = null
	elements = []
})
</script>

<style>
/* Not scoped: the page elements are created outside of Vue */
.fb-host {
	width: 100%;
	height: 100%;
	cursor: pointer;
	user-select: none;
	-webkit-user-select: none;
	-webkit-touch-callout: none;
	/* Sideways gestures belong to the book */
	touch-action: pan-y pinch-zoom;
}

.fb-host .stf__parent {
	touch-action: inherit;
}

.fb-page {
	box-sizing: border-box;
	overflow: hidden;
	background: #fdfcf9;
	color: #2b2925;
}

.fb-page .fb-photo {
	position: absolute;
	display: flex;
	align-items: center;
	justify-content: center;
}

.fb-page--photos .fb-photo {
	cursor: zoom-in;
}

.fb-page .fb-photo img {
	display: block;
	width: 100%;
	height: 100%;
	object-fit: contain;
}

/* Fold in the middle */
.fb-page.--left {
	box-shadow: inset -24px 0 24px -24px rgb(0 0 0 / 45%);
}

.fb-page.--right {
	box-shadow: inset 24px 0 24px -24px rgb(0 0 0 / 45%);
}

.fb-page--cover,
.fb-page--back {
	background: #38413f;
	color: #fdfcf9;
}

.fb-page--cover .fb-photo {
	inset: 12% 12% 30%;
}

.fb-page--cover .fb-title {
	position: absolute;
	inset: 74% 8% auto;
	text-align: center;
	font-size: clamp(20px, 3vmin, 34px);
	line-height: 1.2;
	overflow-wrap: anywhere;
}

/* Sizes in container units: the page is as large as the window allows */
.fb-page--chapter {
	container-type: size;
}

.fb-chapter {
	position: absolute;
	inset: 38% 10% auto;
	text-align: center;
	line-height: 1.15;
}

.fb-chapter strong {
	display: block;
	font-size: 11cqw;
	font-weight: 600;
}

.fb-chapter span {
	font-size: 6cqw;
	opacity: .7;
}

.fb-page .fb-missing {
	box-sizing: border-box;
	max-width: 100%;
	padding: 16px;
	border: 1px dashed currentColor;
	border-radius: 4px;
	font-size: 14px;
	overflow-wrap: anywhere;
	opacity: .7;
}
</style>
