import type { BookPage, Photo } from '../types.ts'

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
export function createPageElement(page: BookPage, pictureUrl: (photo: Photo) => string): PageElement {
	const element = document.createElement('div')
	element.className = `fb-page fb-page--${page.kind}`
	if (page.kind === 'cover' || page.kind === 'back') {
		element.dataset.density = 'hard'
	}

	const slots: { slot: HTMLElement, photo: Photo }[] = []
	const addSlot = (photo: Photo) => {
		const slot = document.createElement('div')
		slot.className = 'fb-photo'
		element.append(slot)
		slots.push({ slot, photo })
	}

	if (page.kind === 'photos') {
		page.photos.forEach(addSlot)
	} else if (page.kind === 'cover') {
		if (page.photo) {
			addSlot(page.photo)
		}
		const title = document.createElement('div')
		title.className = 'fb-title'
		title.textContent = page.title
		element.append(title)
	}

	return {
		element,
		load() {
			for (const { slot, photo } of slots) {
				if (slot.childElementCount > 0) {
					continue
				}
				const image = document.createElement('img')
				image.alt = photo.name
				image.draggable = false
				image.decoding = 'async'
				image.addEventListener('error', () => {
					const note = document.createElement('div')
					note.className = 'fb-missing'
					note.textContent = photo.name
					slot.replaceChildren(note)
				})
				image.src = pictureUrl(photo)
				slot.append(image)
				// Decode ahead of time, otherwise the first flip stutters
				image.decode?.().catch(() => {})
			}
		},
		unload() {
			for (const { slot } of slots) {
				slot.replaceChildren()
			}
		},
	}
}
