import type { BookSettings } from './types.ts'

import { getCanonicalLocale, translate as t } from '@nextcloud/l10n'

/*
 * Capture times are local times without a time zone. They are formatted as UTC,
 * so that the browser does not shift them.
 */

/**
 * @param month YYYY-MM
 */
export function formatMonth(month: string): { month: string, year: string } {
	const date = new Date(`${month}-01T00:00:00Z`)
	const part = (options: Intl.DateTimeFormatOptions) => date.toLocaleDateString(getCanonicalLocale(), { timeZone: 'UTC', ...options })
	return { month: part({ month: 'long' }), year: part({ year: 'numeric' }) }
}

/**
 * @param takenAt YYYY-MM-DDTHH:MM:SS
 */
export function formatTakenAt(takenAt: string): string {
	return new Date(`${takenAt}Z`).toLocaleString(getCanonicalLocale(), { timeZone: 'UTC', dateStyle: 'long', timeStyle: 'short' })
}

/**
 * Why a book has no photos, and what to do about it
 *
 * @param settings Settings of the empty book
 */
export function explainEmpty({ recursive, filters }: BookSettings): string {
	if (filters.from || filters.to || filters.favorites || filters.tags.length > 0 || filters.orientation || filters.countries.length > 0 || filters.places.length > 0) {
		return t('fotobuch', 'No photo in this folder matches the filters. Loosen or remove them.')
	}
	return recursive
		? t('fotobuch', 'There are no photos in this folder yet. New ones appear here on their own.')
		: t('fotobuch', 'There are no photos directly in this folder. Subfolders are not included at the moment.')
}

/**
 * @param code Two letters, ISO 3166
 */
export function formatCountry(code: string): string {
	try {
		return new Intl.DisplayNames(getCanonicalLocale(), { type: 'region' }).of(code) ?? code
	} catch {
		return code
	}
}
