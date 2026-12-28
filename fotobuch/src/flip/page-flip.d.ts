/** page-flip 2.0.7 ships without typings. Only what the adapter uses, internals included. */
declare module 'page-flip' {
	export interface Point { x: number, y: number }

	export interface Page {
		getElement(): HTMLElement
		getTemporaryCopy(): Page | null
		hideTemporaryCopy(): void
	}

	export interface Render {
		animation: { startedAt: number } | null
		leftPage: Page | null
		rightPage: Page | null
		flippingPage: Page | null
		bottomPage: Page | null
		render(timer: number): void
		finishAnimation(): void
		clear(): void
		getRect(): { left: number, top: number, height: number, pageWidth: number }
	}

	export class PageFlip {
		constructor(root: HTMLElement, settings: Record<string, string | number | boolean>)
		render: Render
		flipController: {
			calc: { getPosition(): Point, getCorner(): string } | null
			animateFlippingTo(from: Point, to: Point, isTurned: boolean): void
		}

		ui: { removeHandlers(): void }
		loadFromHTML(pages: HTMLElement[]): void
		on(event: string, callback: (event: { data: unknown }) => void): this
		update(): void
		destroy(): void
		turnToPage(page: number): void
		turnToNextPage(): void
		turnToPrevPage(): void
		flipNext(corner: 'top' | 'bottom'): void
		flipPrev(corner: 'top' | 'bottom'): void
		startUserTouch(position: Point): void
		userMove(position: Point, isTouch: boolean): void
		getCurrentPageIndex(): number
		getOrientation(): 'portrait' | 'landscape'
		getPageCollection(): { getPages(): Page[] }
	}
}
