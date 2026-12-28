import { ref } from 'vue'

export type Route =
	| { view: 'shelf' }
	| { view: 'new' }
	| { view: 'book' | 'edit', id: number }

/** The view is kept in the address, so that the back button of the phone works */
function read(): Route {
	const hash = window.location.hash.slice(1)
	const match = /^(book|edit)\/(\d+)$/.exec(hash)
	if (match) {
		return { view: match[1] as 'book' | 'edit', id: Number(match[2]) }
	}
	return { view: hash === 'new' ? 'new' : 'shelf' }
}

export const route = ref<Route>(read())

window.addEventListener('hashchange', () => {
	route.value = read()
})

/**
 * @param target "" for the shelf, "new", "book/1" or "edit/1"
 */
export function open(target: string) {
	window.location.hash = target
}
