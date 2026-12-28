import type { Page } from 'page-flip'
import type { FlipEngine, FlipEngineOptions } from './FlipEngine.ts'

import { PageFlip } from 'page-flip'

/*
 * Adapter for page-flip 2.0.7, the only file that knows the library.
 *
 * The library is unmaintained, so its version is pinned, and these problems are solved here:
 * - Its render loop never ends, not even after destroy(), and touches every page of the
 *   book in each frame. Here the loop runs only while something moves and only
 *   touches the pages involved.
 * - Its touch handling lets the page follow the finger only after 250 ms. Here
 *   pointer events drive it directly.
 * - Turning back in single page view starts one page width outside of the screen, so
 *   nothing happens for half of the time. Here the page starts at the edge.
 * - Rotating the device can lose the current page. Here the page the reader
 *   turned to is remembered.
 */

const FLIP_MS = 700
/** Movement in px before a press counts as dragging */
const DRAG_START = 8
/** The page turns once its corner is less than this many page widths right of the fold */
const TURN_FROM = 0.5
/** Same for turning back a single page, where the corner starts at the fold */
const TURN_FROM_SINGLE_BACK = -0.2
/** px per ms from which letting go turns the page, however far it was dragged */
const FLICK_SPEED = 0.3

/**
 * @param options What to show and where
 */
export function createPageFlipEngine(options: FlipEngineOptions): FlipEngine {
	const { host, pages, pageRatio, reducedMotion, onChange, onTap } = options

	// The library removes its root on destroy(), so give it one of its own
	const root = document.createElement('div')
	root.style.cssText = 'width: 100%; height: 100%'
	host.append(root)

	const book = new PageFlip(root, {
		width: 1000 * pageRatio,
		height: 1000,
		size: 'stretch',
		// Its limit for single pages is twice the minimum page width
		minWidth: options.singlePageBelow / 2,
		maxWidth: 4000,
		minHeight: 0,
		maxHeight: 4000,
		autoSize: false,
		showCover: true,
		useMouseEvents: false,
		flippingTime: FLIP_MS,
		maxShadowOpacity: 0.4,
		startPage: options.startPage,
	})

	let anchor = options.startPage
	let destroyed = false
	let frame = 0

	// loadFromHTML() starts the endless loop through requestAnimationFrame. Everything
	// happens synchronously, so swallow exactly this one call and run our own loop.
	const nativeRaf = window.requestAnimationFrame
	window.requestAnimationFrame = () => 0
	try {
		book.loadFromHTML(pages)
	} finally {
		window.requestAnimationFrame = nativeRaf
	}
	// It ignores moves unless a touch has started. The distance to this point is irrelevant.
	book.startUserTouch({ x: -1000, y: -1000 })
	// The library sets an inline min-width that would widen narrow phones
	root.style.minWidth = '0'

	let drawn = new Set<Page>(book.getPageCollection().getPages())
	book.render.clear = () => {
		const { leftPage, rightPage, flippingPage, bottomPage } = book.render
		const active = new Set([leftPage, rightPage, flippingPage, bottomPage].filter((page) => page !== null))
		for (const page of drawn) {
			if (!active.has(page)) {
				page.getElement().style.cssText = 'display: none'
			}
			const copy = page.getTemporaryCopy()
			if (copy !== null && copy !== flippingPage) {
				page.hideTemporaryCopy()
			}
		}
		// Pages with a copy have to stay listed until the copy is gone
		drawn = new Set([...active, ...[...drawn].filter((page) => page.getTemporaryCopy() !== null)])
	}

	/** Draw until everything is at rest */
	function wake() {
		if (frame !== 0 || destroyed) {
			return
		}
		let restFrames = 0
		let current: object | null = null
		const loop = (time: number) => {
			const { animation } = book.render
			if (animation !== null && animation !== current) {
				// The library starts at the time of the last frame, which may be long ago
				animation.startedAt = time
				current = animation
			}
			book.render.render(time)
			const moving = book.render.animation !== null || book.render.flippingPage !== null
			restFrames = moving ? 0 : restFrames + 1
			frame = restFrames < 2 ? requestAnimationFrame(loop) : 0
		}
		frame = requestAnimationFrame(loop)
	}

	function isSingle(): boolean {
		return book.getOrientation() === 'portrait'
	}

	function visiblePages(): number[] {
		const index = book.getCurrentPageIndex()
		const isPair = !isSingle() && index > 0 && index < pages.length - 1
		return isPair ? [index, index + 1] : [index]
	}

	function announce() {
		onChange(visiblePages())
	}

	/** Called after the reader turned a page, not after the layout changed */
	book.on('changeState', ({ data }) => {
		if (data === 'read') {
			anchor = book.getCurrentPageIndex()
			announce()
		}
	})

	/** Finish a running animation, so that quick turns are never lost */
	function settle() {
		book.render.finishAnimation()
	}

	function canTurn(forward: boolean): boolean {
		return forward ? !visiblePages().includes(pages.length - 1) : book.getCurrentPageIndex() > 0
	}

	function turn(forward: boolean) {
		settle()
		if (!canTurn(forward)) {
			return
		}
		wake()
		if (reducedMotion()) {
			forward ? book.turnToNextPage() : book.turnToPrevPage()
			anchor = book.getCurrentPageIndex()
			announce()
		} else if (forward) {
			book.flipNext('bottom')
		} else if (isSingle()) {
			foldBy(false, 1)
			release(true)
		} else {
			book.flipPrev('bottom')
		}
	}

	function goTo(page: number) {
		settle()
		anchor = Math.min(Math.max(page, 0), pages.length - 1)
		book.turnToPage(anchor)
		wake()
		announce()
	}

	// --- Dragging, swiping and clicking ---

	let press: { id: number, x: number, y: number, lastX: number, lastTime: number, speed: number } | null = null
	/** The browser reports a click after dragging, too */
	let wasDragged = false
	let drag: { forward: boolean, startX: number } | null = null

	/**
	 * Move the page corner along with the pointer
	 *
	 * @param forward Direction of the turn
	 * @param distance How far the pointer moved in this direction, in px
	 */
	function foldBy(forward: boolean, distance: number) {
		const { left, top, height, pageWidth } = book.render.getRect()
		const lift = Math.min(height * 0.25, distance * 0.3)
		const y = top + height - 2 - lift
		if (forward) {
			// The corner travels two page widths, but a single page leaves the finger only one
			book.userMove({ x: left + pageWidth * 2 - 10 - distance * (isSingle() ? 2 : 1.25), y }, true)
		} else if (isSingle()) {
			book.userMove({ x: left + pageWidth + distance, y }, true)
		} else {
			book.userMove({ x: left + 10 + distance * 1.25, y }, true)
		}
		wake()
	}

	/**
	 * Let go of the page
	 *
	 * @param turned Whether it falls to the other side or back
	 */
	function release(turned: boolean) {
		const { calc } = book.flipController
		if (calc === null) {
			return
		}
		const { pageWidth, height } = book.render.getRect()
		book.flipController.animateFlippingTo(
			calc.getPosition(),
			{ x: turned ? -pageWidth : pageWidth, y: calc.getCorner() === 'bottom' ? height : 0 },
			turned,
		)
		wake()
	}

	function onPointerDown(event: PointerEvent) {
		if (press !== null || !event.isPrimary || event.button !== 0) {
			return
		}
		wasDragged = false
		press = {
			id: event.pointerId,
			x: event.clientX,
			y: event.clientY,
			lastX: event.clientX,
			lastTime: event.timeStamp,
			speed: 0,
		}
	}

	function onPointerMove(event: PointerEvent) {
		if (press === null || event.pointerId !== press.id) {
			return
		}
		const elapsed = event.timeStamp - press.lastTime
		if (elapsed > 0) {
			press.speed = 0.6 * (event.clientX - press.lastX) / elapsed + 0.4 * press.speed
			press.lastX = event.clientX
			press.lastTime = event.timeStamp
		}

		const dx = event.clientX - press.x
		if (drag === null) {
			if (Math.abs(dx) < DRAG_START || Math.abs(dx) < Math.abs(event.clientY - press.y)) {
				return
			}
			settle()
			wasDragged = true
			drag = { forward: dx < 0, startX: event.clientX }
			host.setPointerCapture(event.pointerId)
		}
		if (canTurn(drag.forward) && !reducedMotion()) {
			const moved = event.clientX - drag.startX
			foldBy(drag.forward, Math.max(0, drag.forward ? -moved : moved))
		}
	}

	function onPointerEnd(event: PointerEvent) {
		if (press === null || event.pointerId !== press.id) {
			return
		}
		const { speed } = press
		const wasDrag = drag
		const cancelled = event.type === 'pointercancel'
		// Holding still before letting go is no flick
		const flick = event.timeStamp - press.lastTime < 80 ? speed : 0
		press = null
		drag = null

		if (wasDrag === null) {
			return
		}
		if (reducedMotion()) {
			if (!cancelled) {
				turn(wasDrag.forward)
			}
			return
		}

		const { calc } = book.flipController
		if (calc === null) {
			return
		}
		const corner = calc.getPosition().x / book.render.getRect().pageWidth
		const along = wasDrag.forward ? -flick : flick
		const isFar = corner < (isSingle() && !wasDrag.forward ? TURN_FROM_SINGLE_BACK : TURN_FROM)
		release(!cancelled && (along > FLICK_SPEED || (isFar && along > -FLICK_SPEED)))
	}

	function onClick(event: MouseEvent) {
		if (wasDragged || onTap(event.target as Element)) {
			return
		}
		const box = host.getBoundingClientRect()
		turn(event.clientX > box.left + box.width / (isSingle() ? 3 : 2))
	}

	host.addEventListener('click', onClick)
	host.addEventListener('pointerdown', onPointerDown)
	host.addEventListener('pointermove', onPointerMove)
	host.addEventListener('pointerup', onPointerEnd)
	host.addEventListener('pointercancel', onPointerEnd)

	const observer = new ResizeObserver(() => {
		if (host.clientWidth === 0 || host.clientHeight === 0) {
			return
		}
		settle()
		book.update()
		book.turnToPage(anchor)
		wake()
		announce()
	})
	observer.observe(host)

	return {
		next: () => turn(true),
		prev: () => turn(false),
		goTo,
		destroy() {
			destroyed = true
			cancelAnimationFrame(frame)
			observer.disconnect()
			host.removeEventListener('click', onClick)
			host.removeEventListener('pointerdown', onPointerDown)
			host.removeEventListener('pointermove', onPointerMove)
			host.removeEventListener('pointerup', onPointerEnd)
			host.removeEventListener('pointercancel', onPointerEnd)
			// destroy() skips this when its own mouse handling is off
			book.ui.removeHandlers()
			book.destroy()
		},
	}
}
