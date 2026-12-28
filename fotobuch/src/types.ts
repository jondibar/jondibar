export interface Photo {
	fileId: number
	name: string
	/** Unix timestamp in seconds */
	takenAt: number
	width: number | null
	height: number | null
}

export type BookPage =
	| { kind: 'cover', title: string, photo: Photo | null }
	| { kind: 'photos', photos: Photo[] }
	| { kind: 'blank' }
	| { kind: 'back' }
