import type { BookPage, BookSettings, Photo } from '../../src/types.ts'

import { describe, expect, test } from 'vitest'
import { PAGE_RATIO, paginate } from '../../src/layout/paginate.ts'

type Density = BookSettings['density']

const SIZES = { L: [4, 3], l: [3, 2], P: [3, 4], S: [1, 1], W: [4, 1], T: [1, 3], x: [null, null] } as const

/** One letter per photo, see SIZES. All in the same month. */
function photos(formats: string, month = '2026-07'): Photo[] {
	return [...formats].map((format, i) => {
		const [width, height] = SIZES[format as keyof typeof SIZES]
		return { fileId: i + 1, name: `${i + 1}.jpg`, takenAt: `${month}-01T12:00:00`, width, height }
	})
}

function book(list: Photo[], density: Density = 'mixed', sort: BookSettings['sort'] = 'name'): BookPage[] {
	return paginate({ title: 'Ferien', photos: list, coverFileId: null, settings: { density, sort } })
}

const slotsOf = (page: BookPage) => page.kind === 'photos' ? page.slots : []

/** Photos per page as formats, for example ["L", "PP"] */
function layout(formats: string, density: Density): string[] {
	return book(photos(formats), density)
		.filter((page) => page.kind === 'photos')
		.map((page) => slotsOf(page).map(({ photo }) => formats[photo.fileId - 1]).join(''))
}

/** Same long random looking list every time */
const MANY = Array.from({ length: 2000 }, (_, i) => 'LlPSPWTxPL'[(i * i + 7 * i) % 10]).join('')

describe('every density', () => {
	test.each([['airy', 1], ['mixed', 3], ['dense', 4]] as const)('%s: at most %i per page, nothing lost, cropped or overlapping', (density, max) => {
		const list = photos(MANY)
		const pages = book(list, density)
		expect(pages.flatMap(slotsOf).map(({ photo }) => photo)).toEqual(list)

		for (const page of pages) {
			const slots = slotsOf(page)
			expect(slots.length).toBeLessThanOrEqual(max)
			slots.forEach((slot, i) => {
				expect(slot.x).toBeGreaterThan(0.049)
				expect(slot.y).toBeGreaterThan(0.049 * PAGE_RATIO)
				expect(slot.x + slot.width).toBeLessThan(0.951)
				expect(slot.y + slot.height).toBeLessThan(1 - 0.049 * PAGE_RATIO)
				if (slot.photo.width && slot.photo.height) {
					expect(slot.width / slot.height * PAGE_RATIO).toBeCloseTo(slot.photo.width / slot.photo.height)
				}
				for (const other of slots.slice(i + 1)) {
					const apart = slot.x + slot.width < other.x || slot.y + slot.height < other.y
					expect(apart).toBe(true)
				}
			})
		}
	})

	test('same input gives the same book', () => {
		expect(book(photos(MANY))).toEqual(book(photos(MANY)))
	})
})

test.each([
	['airy', 'LPPL', ['L', 'P', 'P', 'L']],
	['mixed', 'LLLL', ['LL', 'LL']],
	['mixed', 'PPL', ['PPL']],
	['mixed', 'PLP', ['P', 'L', 'P']],
	['mixed', 'PPPP', ['PP', 'PP']],
	['mixed', 'xx', ['xx']],
	['dense', 'PPPP', ['PPPP']],
	['dense', 'lllll', ['lll', 'll']],
	['dense', 'PLP', ['PL', 'P']],
] as const)('%s: %s', (density, formats, expected) => {
	expect(layout(formats, density)).toEqual(expected)
})

test('landscape fills the width, two portraits stand side by side', () => {
	const [wide] = book(photos('L')).flatMap(slotsOf)
	expect(wide.width).toBeCloseTo(0.9)
	const [left, right] = book(photos('PP')).flatMap(slotsOf)
	expect(left.y).toBe(right.y)
	expect(left.x + left.width).toBeLessThan(right.x)
})

describe('chapters', () => {
	const list = [...photos('LL', '2026-06'), ...photos('L', '2026-07'), ...photos('L', '2027-07')]
	const kinds = (pages: BookPage[]) => pages.map((page) => page.kind === 'chapter' ? page.month : page.kind)

	test('one per month, months never share a page', () => {
		expect(kinds(book(list, 'dense', 'takenAt'))).toEqual([
			'cover', '2026-06', 'photos', '2026-07', 'photos', '2027-07', 'photos', 'back',
		])
	})

	test.each(['name', 'modified'] as const)('none when sorted by %s', (sort) => {
		expect(kinds(book(list, 'airy', sort))).not.toContain('2026-06')
	})
})

test.each([0, 1, 2, 3, 24])('%i photos: covers stand alone', (count) => {
	const pages = book(photos('L'.repeat(count)), 'airy')
	expect(pages[0]).toEqual({ kind: 'cover', title: 'Ferien', coverFileId: count ? 1 : null })
	expect(pages.at(-1)).toEqual({ kind: 'back' })
	expect(pages.length % 2).toBe(0)
})

test('chosen cover', () => {
	const pages = paginate({ title: 'A', photos: photos('LL'), coverFileId: 2, settings: { density: 'airy', sort: 'name' } })
	expect(pages[0]).toMatchObject({ coverFileId: 2 })
})
