import type { Book, BookSettings, BookSummary, Photo, PlaceList } from './types.ts'

import axios, { isAxiosError } from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

export type BookInput = Pick<Book, 'title' | 'folderId' | 'coverFileId' | 'settings'>

const url = (path: string) => generateUrl(`/apps/fotobuch/api/${path}`)

export const getBooks = async () => (await axios.get<Book[]>(url('books'))).data
export const getBook = async (id: number) => (await axios.get<Book>(url(`books/${id}`))).data
export const getSummary = async (id: number) => (await axios.get<BookSummary>(url(`books/${id}/summary`))).data
export const getPhotos = async (id: number) => (await axios.get<Photo[]>(url(`books/${id}/photos`))).data
export const getPlaces = async (folderId: number, recursive: boolean) => (await axios.post<PlaceList>(url('places'), { folderId, recursive })).data
export const createBook = async (book: BookInput) => (await axios.post<Book>(url('books'), book)).data
export const updateBook = async (id: number, book: BookInput) => (await axios.put<Book>(url(`books/${id}`), book)).data
export const deleteBook = async (id: number) => { await axios.delete(url(`books/${id}`)) }

/**
 * Photos for settings that are not saved yet
 *
 * @param folderId The folder
 * @param settings What to show
 * @param signal To cancel outdated requests
 */
export async function getPreviewList(folderId: number, settings: BookSettings, signal: AbortSignal): Promise<Photo[]> {
	return (await axios.post<Photo[]>(url('preview-list'), { folderId, settings }, { signal })).data
}

/**
 * Never the original file: browsers cannot show HEIC, and previews are smaller
 *
 * @param fileId The photo
 * @param size Longest side in px
 */
export function previewUrl(fileId: number, size: number): string {
	return generateUrl('/core/preview?fileId={fileId}&x={size}&y={size}&a=1&forceIcon=0', { fileId, size })
}

/**
 * @param error Whatever a request has thrown
 */
export function errorMessage(error: unknown): string {
	const { error: code, field } = (isAxiosError(error) && error.response?.data) || {}
	if (code === 'folder') {
		return t('fotobuch', 'The folder of this book no longer exists or is no longer shared with you.')
	}
	if (code === 'book') {
		return t('fotobuch', 'This book does not exist.')
	}
	if (field === 'settings.filters.to') {
		return t('fotobuch', 'The period ends before it starts.')
	}
	return t('fotobuch', 'That did not work. Please try again.')
}
