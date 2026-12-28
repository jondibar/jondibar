import type { BookPage, BookSettings, Photo, Slot } from '../types.ts'

/** Width divided by height of every page */
export const PAGE_RATIO = 3 / 4
/** Free border around the photos, as a share of the page width */
const MARGIN = 0.05
/** Between two photos, as a share of the page width */
const GAP = 0.03
/** Assumed for photos of unknown size, they are fitted in anyway */
const DEFAULT_RATIO = 3 / 2

/**
 * How many photos share a page, and how far they may shrink for it: at a scale of 1
 * a landscape photo fills the whole width.
 */
const DENSITIES = {
	airy: { photos: 1, minScale: 1 },
	mixed: { photos: 3, minScale: 0.8 },
	dense: { photos: 4, minScale: 0.55 },
}

/** Photos side by side: a single one, or two in portrait format */
type Row = Photo[]

interface Options {
	title: string
	/** In book order */
	photos: Photo[]
	/** null: the first photo */
	coverFileId: number | null
	settings: Pick<BookSettings, 'density' | 'sort'>
}

/**
 * Turns a sorted photo list into book pages. Pure: same input, same book.
 *
 * @param options What to put into the book
 */
export function paginate({ title, photos, coverFileId, settings }: Options): BookPage[] {
	const pages: BookPage[] = [{ kind: 'cover', title, coverFileId: coverFileId ?? photos[0]?.fileId ?? null }]

	if (settings.sort === 'takenAt') {
		for (const chapter of splitByMonth(photos)) {
			pages.push({ kind: 'chapter', month: chapter[0].takenAt.slice(0, 7) }, ...photoPages(chapter, settings.density))
		}
	} else {
		pages.push(...photoPages(photos, settings.density))
	}

	// Front and back cover stand alone, everything between lies in pairs
	if (pages.length % 2 === 0) {
		pages.push({ kind: 'blank' })
	}
	pages.push({ kind: 'back' })
	return pages
}

/**
 * @param photos Sorted by capture time
 */
function splitByMonth(photos: Photo[]): Photo[][] {
	const chapters: Photo[][] = []
	for (const photo of photos) {
		const current = chapters.at(-1)
		if (current?.[0].takenAt.slice(0, 7) === photo.takenAt.slice(0, 7)) {
			current.push(photo)
		} else {
			chapters.push([photo])
		}
	}
	return chapters
}

/**
 * Fill page after page with as many rows as fit
 *
 * @param photos Photos of one chapter
 * @param density How full the pages get
 */
function photoPages(photos: Photo[], density: BookSettings['density']): BookPage[] {
	const limit = DENSITIES[density]
	const pages: Row[][] = []
	for (const row of toRows(photos, limit.photos > 1)) {
		const page = pages.at(-1)
		const fits = page !== undefined
			&& [...page, row].flat().length <= limit.photos
			&& scaleOf([...page, row]) >= limit.minScale
		if (fits) {
			page.push(row)
		} else {
			pages.push([row])
		}
	}
	return pages.map((rows) => ({ kind: 'photos', slots: arrange(rows) }))
}

/**
 * @param photos Photos in book order
 * @param pairs Whether two neighbours in portrait format share a row
 */
function toRows(photos: Photo[], pairs: boolean): Row[] {
	const rows: Row[] = []
	for (const photo of photos) {
		const last = rows.at(-1)
		if (pairs && last?.length === 1 && isPortrait(last[0]) && isPortrait(photo)) {
			last.push(photo)
		} else {
			rows.push([photo])
		}
	}
	return rows
}

function ratioOf(photo: Photo): number {
	return photo.width && photo.height ? photo.width / photo.height : DEFAULT_RATIO
}

function isPortrait(photo: Photo): boolean {
	return ratioOf(photo) < 1
}

/**
 * Height of a row that is as wide as the space between the margins. In page widths, like all sizes here.
 *
 * @param row One or two photos
 */
function heightOf(row: Row): number {
	const ratios = row.reduce((sum, photo) => sum + ratioOf(photo), 0)
	return (1 - 2 * MARGIN - GAP * (row.length - 1)) / ratios
}

/**
 * Common scale at which the rows fit on one page, at most 1
 *
 * @param rows Rows of one page
 */
function scaleOf(rows: Row[]): number {
	const space = 1 / PAGE_RATIO - 2 * MARGIN - GAP * (rows.length - 1)
	return Math.min(1, space / rows.reduce((sum, row) => sum + heightOf(row), 0))
}

/**
 * Place the rows below each other, centred on the page. Every slot has the ratio of its photo, so nothing is cropped.
 *
 * @param rows Rows of one page
 */
function arrange(rows: Row[]): Slot[] {
	const scale = scaleOf(rows)
	const heights = rows.map((row) => heightOf(row) * scale)
	const total = heights.reduce((sum, height) => sum + height, 0) + GAP * (rows.length - 1)

	const slots: Slot[] = []
	let y = (1 / PAGE_RATIO - total) / 2
	rows.forEach((row, index) => {
		const height = heights[index]
		const widths = row.map((photo) => height * ratioOf(photo))
		let x = (1 - widths.reduce((sum, width) => sum + width, 0) - GAP * (row.length - 1)) / 2
		row.forEach((photo, column) => {
			slots.push({ photo, x, y: y * PAGE_RATIO, width: widths[column], height: height * PAGE_RATIO })
			x += widths[column] + GAP
		})
		y += height + GAP
	})
	return slots
}
