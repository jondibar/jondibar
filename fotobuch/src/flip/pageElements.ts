import type { BookPage } from '../types.ts'

import { translate as t } from '@nextcloud/l10n'
import { formatMonth } from '../format.ts'

export interface PageElement {
	element: HTMLElement
	/** Load the pictures of this page, once */
	load(): void
	/** Drop the pictures again to free memory */
	unload(): void
}

/**
 * Builds the element of one page. Plain DOM, because the flip library moves and
 * clones these elements, which Vue would not survive.
 *
 * @param page What is on the page
 * @param pictureUrl Address of the preview picture of a photo
 */
export function createPageElement(page: BookPage, pictureUrl: (fileId: number) => string): PageElement {
	const element = create('div', `fb-page fb-page--${page.kind}`)
	const pictures: { slot: HTMLElement, fileId: number, name: string }[] = []

	if (page.kind === 'cover' || page.kind === 'back') {
		element.dataset.density = 'hard'
	}
	if (page.kind === 'cover') {
		if (page.coverFileId !== null) {
			const slot = create('div', 'fb-photo')
			element.append(slot)
			pictures.push({ slot, fileId: page.coverFileId, name: '' })
		}
		element.append(create('div', 'fb-title', page.title))
	} else if (page.kind === 'chapter') {
		const { month, year } = formatMonth(page.month)
		const heading = create('div', 'fb-chapter')
		heading.append(create('strong', '', month), create('span', '', year))
		element.append(heading)
	} else if (page.kind === 'photos') {
		for (const { photo, x, y, width, height } of page.slots) {
			const slot = create('div', 'fb-photo')
			slot.dataset.fileId = String(photo.fileId)
			Object.assign(slot.style, { left: percent(x), top: percent(y), width: percent(width), height: percent(height) })
			element.append(slot)
			pictures.push({ slot, fileId: photo.fileId, name: photo.name })
		}
	}

	return {
		element,
		load() {
			for (const { slot, fileId, name } of pictures) {
				if (slot.childElementCount > 0) {
					continue
				}
				const image = document.createElement('img')
				image.alt = name
				image.draggable = false
				image.decoding = 'async'
				image.addEventListener('error', () => slot.replaceChildren(...(name ? [create('div', 'fb-missing', t('fotobuch', 'No preview for {name}', { name }, { escape: false }))] : [])))
				image.src = pictureUrl(fileId)
				slot.append(image)
				// Decode ahead of time, otherwise the first flip stutters
				image.decode?.().catch(() => {})
			}
		},
		unload() {
			for (const { slot } of pictures) {
				// Also stops a download that is still running
				slot.querySelector('img')?.removeAttribute('src')
				slot.replaceChildren()
			}
		},
	}
}

function create(tag: string, className: string, text = ''): HTMLElement {
	const element = document.createElement(tag)
	element.className = className
	element.textContent = text
	return element
}

function percent(share: number): string {
	return `${(share * 100).toFixed(3)}%`
}
