import type { Photo } from '../../src/types.ts'

import { expect, test } from 'vitest'
import { paginate } from '../../src/layout/paginate.ts'

const photos = (count: number): Photo[] => Array.from({ length: count }, (_, i) => ({
	fileId: i + 1, name: `${i + 1}.jpg`, takenAt: '2026-07-01T12:00:00', width: 3, height: 2,
}))

test.each([0, 1, 2, 3, 24, 2000])('%i photos: covers stand alone and every photo appears once, in order', (count) => {
	const pages = paginate('Ferien', photos(count))
	expect(pages[0]).toMatchObject({ kind: 'cover', title: 'Ferien' })
	expect(pages.at(-1)).toEqual({ kind: 'back' })
	expect(pages.length % 2).toBe(0)
	expect(pages.flatMap((page) => page.kind === 'photos' ? page.photos : [])).toEqual(photos(count))
})

test('same input gives the same book', () => {
	expect(paginate('A', photos(7))).toEqual(paginate('A', photos(7)))
})
