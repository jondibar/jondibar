export interface Photo {
	fileId: number
	name: string
	/** Local time where the photo was taken, YYYY-MM-DDTHH:MM:SS. Never convert it to another time zone. */
	takenAt: string
	width: number | null
	height: number | null
}

export type BookPage =
	| { kind: 'cover', title: string, photo: Photo | null }
	| { kind: 'photos', photos: Photo[] }
	| { kind: 'blank' }
	| { kind: 'back' }

export interface Book {
	id: number
	title: string
	folderId: number
	coverFileId: number | null
	settings: BookSettings
	/** Unix timestamps in seconds */
	createdAt: number
	updatedAt: number
}

export interface BookSettings {
	recursive: boolean
	sort: 'takenAt' | 'name' | 'modified'
	direction: 'asc' | 'desc'
	density: 'airy' | 'mixed' | 'dense'
	filters: {
		/** First and last day, YYYY-MM-DD, both included */
		from: string | null
		to: string | null
		favorites: boolean
		/** One of these tags is enough */
		tags: number[]
		orientation: 'portrait' | 'landscape' | null
	}
}
