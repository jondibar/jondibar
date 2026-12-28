import { getCanonicalLocale } from '@nextcloud/l10n'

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
