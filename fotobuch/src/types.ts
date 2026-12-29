export interface Photo {
	fileId: number
	name: string
	/** Local time where the photo was taken, YYYY-MM-DDTHH:MM:SS. Never convert it to another time zone. */
	takenAt: string
	width: number | null
	height: number | null
}

/** Position on the page, all values are shares of the page width or height */
export interface Slot {
	photo: Photo
	x: number
	y: number
	width: number
	height: number
}

export type BookPage =
	| { kind: 'cover', title: string, coverFileId: number | null }
	/** First page of a month, YYYY-MM */
	| { kind: 'chapter', month: string }
	| { kind: 'photos', slots: Slot[] }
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
		/** Two letters each. A photo matches if its country or its place is listed. */
		countries: string[]
		/** Ids of places */
		places: number[]
	}
	/** Only some photos, picked at random. Another seed gives another selection. */
	sample: { count: number, seed: number } | null
}

export interface BookSummary {
	photoCount: number
	coverFileId: number | null
	folderPath: string
}

export interface PlaceList {
	places: { id: number, name: string, country: string, count: number }[]
	/** Photos without a place */
	without: number
}
