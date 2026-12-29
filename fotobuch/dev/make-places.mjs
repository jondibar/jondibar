/*
 * Builds the list of places in places/ from the free data of GeoNames (CC BY 4.0). Only needed to bring it up to date.
 * Usage: node dev/make-places.mjs <directory with cities1000.zip and alternateNamesV2.zip>
 * Both are at https://download.geonames.org/export/dump/. Needs unzip.
 */
import { spawn } from 'node:child_process'
import { writeFileSync } from 'node:fs'
import { join } from 'node:path'
import { createInterface } from 'node:readline'

const source = process.argv[2]
const target = join(import.meta.dirname, '../places')

async function* rows(archive, file) {
	const unzip = spawn('unzip', ['-p', join(source, archive), file], { stdio: ['ignore', 'pipe', 'inherit'] })
	const exit = new Promise((resolve) => unzip.on('close', resolve))
	for await (const line of createInterface({ input: unzip.stdout, crlfDelay: Infinity })) {
		yield line.split('\t')
	}
	if (await exit !== 0) {
		throw new Error(`Cannot read ${archive}`)
	}
}

// Districts would split up cities, the others no longer exist
const SKIP = new Set(['PPLX', 'PPLH', 'PPLQ', 'PPLW', 'PPLCH'])

const places = new Map()
for await (const [id, name, , , latitude, longitude, , code, country, , , , , , population] of rows('cities1000.zip', 'cities1000.txt')) {
	if (!SKIP.has(code) && country) {
		places.set(id, { id, name, latitude: Number(latitude), longitude: Number(longitude), country, population: Number(population) })
	}
}

const ranks = new Map()
for await (const [, id, language, name, preferred, short, colloquial, historic] of rows('alternateNamesV2.zip', 'alternateNamesV2.txt')) {
	const place = language === 'de' ? places.get(id) : undefined
	if (place && !colloquial && !historic) {
		const rank = (preferred ? 2 : 0) + (short ? 0 : 1)
		if (rank > (ranks.get(id) ?? -1)) {
			ranks.set(id, rank)
			place.german = name
		}
	}
}

// Sorted into cells of one degree, so that only the surroundings of a photo have to be read
const cells = Array.from({ length: 180 * 360 }, () => [])
for (const place of places.values()) {
	const row = Math.min(Math.floor(place.latitude + 90), 179)
	const column = Math.min(Math.floor(place.longitude + 180), 359)
	cells[row * 360 + column].push(place)
}

const parts = []
const index = Buffer.alloc((cells.length + 1) * 4)
let offset = 0
cells.forEach((cell, i) => {
	index.writeUInt32LE(offset, i * 4)
	cell.sort((a, b) => a.id - b.id)
	for (const { id, name, latitude, longitude, country, population, german } of cell) {
		// Roughly how many km a town reaches out, so that suburbs do not swallow the edge of a city
		const radius = 0.008 * Math.sqrt(population)
		const line = [id, latitude.toFixed(3), longitude.toFixed(3), radius.toFixed(1), country, name, german === name ? '' : german ?? '']
		const part = Buffer.from(line.join('\t') + '\n')
		parts.push(part)
		offset += part.length
	}
})
index.writeUInt32LE(offset, cells.length * 4)
writeFileSync(join(target, 'places.tsv'), Buffer.concat(parts))
writeFileSync(join(target, 'places.idx'), index)
console.log(`${places.size} places, ${ranks.size} with a German name`)
