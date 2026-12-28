/** Number that decides which photos a random selection shows */
export function randomSeed(): number {
	return Math.floor(Math.random() * 2 ** 31)
}
