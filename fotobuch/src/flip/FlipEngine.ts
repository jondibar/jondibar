export interface FlipEngineOptions {
	/** Element that gets filled by the book. Must have a size of its own. */
	host: HTMLElement
	/** One element per page; the engine positions them */
	pages: HTMLElement[]
	startPage: number
	/** Page width divided by page height */
	pageRatio: number
	/** Hosts narrower than this show a single page, in px */
	singlePageBelow: number
	reducedMotion: () => boolean
	/** Called with the indexes of all visible pages */
	onChange: (visible: number[]) => void
	/** Called for taps on the book. Return true to keep the page from turning. */
	onTap: (target: Element) => boolean
}

/** All the rest of the app knows about the page flip library. */
export interface FlipEngine {
	next(): void
	prev(): void
	/** Jump without animation */
	goTo(page: number): void
	destroy(): void
}
