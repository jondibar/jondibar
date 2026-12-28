import type { BookPage, Photo } from '../types.ts'

/**
 * Turns a sorted photo list into book pages. Pure: same input, same book.
 *
 * Stage 1 places one photo per page. Density and chapters follow in stage 3.
 *
 * @param title Title on the cover
 * @param photos Photos in book order
 */
export function paginate(title: string, photos: Photo[]): BookPage[] {
	const pages: BookPage[] = [
		{ kind: 'cover', title, photo: photos[0] ?? null },
		...photos.map((photo): BookPage => ({ kind: 'photos', photos: [photo] })),
	]
	// Front and back cover stand alone, everything between lies in pairs
	if (pages.length % 2 === 0) {
		pages.push({ kind: 'blank' })
	}
	pages.push({ kind: 'back' })
	return pages
}
