/*
 * What can go wrong: empty and deleted folders, shares that end, damaged pictures and 2000 photos.
 * Runs in the running test Nextcloud: npm run test:e2e:hardening
 * Needs Playwright like flow.cjs. SHOTS=<directory> also saves screenshots.
 */
const assert = require('node:assert/strict')
const { execFileSync } = require('node:child_process')
const { chromium, devices } = require('playwright')

const HOST = 'http://localhost:8080'
const APP = `${HOST}/apps/fotobuch/`
const RUN = `Test-${Date.now()}`
const USERS = { admin: 'admin', gast: 'Fotobuch-Gast-2026!' }

/** Request as a user, outside of the browser */
async function request(user, method, url, body, headers = {}) {
	const isJson = body !== undefined && !(body instanceof Uint8Array)
	const response = await fetch(HOST + url, {
		method,
		body: isJson ? JSON.stringify(body) : body,
		headers: {
			Authorization: 'Basic ' + Buffer.from(`${user}:${USERS[user]}`).toString('base64'),
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
			...(isJson && { 'Content-Type': 'application/json' }),
			...headers,
		},
	})
	const text = await response.text()
	assert.ok(response.ok, `${method} ${url}: ${response.status} ${text.slice(0, 200)}`)
	return text.startsWith('{') || text.startsWith('[') ? JSON.parse(text) : text
}

const dav = (method, path, body, headers) => request('admin', method, `/remote.php/dav/files/admin/${path}`, body, headers)
const copy = (from, to) => dav('COPY', from, undefined, { Destination: `${HOST}/remote.php/dav/files/admin/${to}` })
const nextcloud = (...command) => execFileSync('docker', ['compose', 'exec', '-T', '-u', 'www-data', 'nextcloud', ...command], { encoding: 'utf8' })

async function idOf(user, path) {
	const xml = await request(user, 'PROPFIND', `/remote.php/dav/files/${user}/${path}`,
		Buffer.from('<d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>'), { Depth: '0' })
	return Number(/<oc:fileid>(\d+)/.exec(xml)[1])
}

/** To clean up after a failure, too */
const books = []

async function makeBook(user, title, path, settings = {}, coverFileId = null) {
	const folderId = await idOf(user, path)
	const { id } = await request(user, 'POST', '/apps/fotobuch/api/books', { title, folderId, coverFileId, settings })
	books.push([user, id])
	return id
}

const removeBook = (user, id) => request(user, 'DELETE', `/apps/fotobuch/api/books/${id}`)

async function main(browser) {
	const contexts = {}
	const errors = []
	const step = (name) => console.log(name)
	const shot = (page, name) => process.env.SHOTS && page.screenshot({ path: `${process.env.SHOTS}/${name}.png` })

	async function login(user) {
		contexts[user] = await browser.newContext({ locale: 'de-CH', viewport: { width: 1280, height: 800 } })
		const page = await contexts[user].newPage()
		await page.goto(`${HOST}/login`)
		await page.fill('#user', user)
		await page.fill('#password', USERS[user])
		await page.press('#password', 'Enter')
		await page.waitForURL((url) => !url.pathname.includes('login'))
		await page.close()
	}

	async function open(user, hash, options) {
		const context = options
			? await browser.newContext({ locale: 'de-CH', ...options, storageState: await contexts[user].storageState() })
			: contexts[user]
		const page = await context.newPage()
		page.setDefaultTimeout(10000)
		page.on('pageerror', (error) => errors.push(error.message))
		page.previews = []
		page.on('request', (request) => request.url().includes('/core/preview') && page.previews.push(new URL(request.url()).searchParams))
		await page.goto(APP + hash)
		return page
	}
	const wait = (page, text) => page.getByText(text).first().waitFor()

	async function empty() {
		await dav('MKCOL', `${RUN}/leer`)
		const everything = await makeBook('admin', 'Leeres Buch', `${RUN}/leer`)
		const filtered = await makeBook('admin', 'Gefiltert', 'Fotobuch-Test', { filters: { to: '1990-01-01' } })
		const page = await open('admin', `#book/${everything}`)
		await wait(page, '«Leeres Buch» ist leer')
		await wait(page, 'In diesem Ordner sind noch keine Fotos.')
		await shot(page, 'empty')
		await page.getByRole('button', { name: 'Buch bearbeiten' }).click()
		await wait(page, 'In diesem Ordner sind noch keine Fotos.')
		await wait(page, '0 Fotos, 0 Seiten')
		await page.close()

		const other = await open('admin', `#book/${filtered}`)
		await wait(other, 'passt zu den Filtern')
		await other.getByRole('button', { name: 'Buch bearbeiten' }).click()
		await other.getByLabel('Aufgenommen ab').fill('2000-01-01')
		await other.getByLabel('Aufgenommen ab').blur()
		await wait(other, 'Der Zeitraum endet, bevor er beginnt.')
		await other.close()

		// The new photo appears without touching the book
		await copy('Fotobuch-Test/quer-01.jpg', `${RUN}/leer/neu.jpg`)
		const again = await open('admin', `#book/${everything}`)
		await again.locator('.fb-page--cover img').waitFor()
		await again.close()
	}

	async function deleted() {
		await dav('MKCOL', `${RUN}/weg`)
		await copy('Fotobuch-Test/quer-01.jpg', `${RUN}/weg/a.jpg`)
		const id = await makeBook('admin', 'Ordner weg', `${RUN}/weg`)
		await dav('DELETE', `${RUN}/weg`)
		const page = await open('admin', `#book/${id}`)
		await wait(page, 'Den Ordner dieses Buchs gibt es nicht mehr')
		await shot(page, 'deleted')
		await page.getByRole('button', { name: 'Zum Regal' }).click()
		const entry = page.locator('.shelf li', { hasText: 'Ordner weg' })
		await entry.getByText('Den Ordner dieses Buchs gibt es nicht mehr').waitFor()
		await shot(page, 'deleted-shelf')

		// Repair it by choosing another folder
		await entry.getByRole('button', { name: 'Aktionen für Ordner weg' }).click()
		await page.getByRole('menuitem', { name: 'Bearbeiten' }).click()
		await page.locator('.editor').getByText('Den Ordner dieses Buchs gibt es nicht mehr').waitFor()
		await page.getByRole('button', { name: 'Ordner wählen' }).click()
		await page.getByRole('dialog').getByText('Fotobuch-Test', { exact: true }).click()
		await page.getByRole('button', { name: 'Fotobuch-Test wählen' }).click()
		await wait(page, /^2\d Fotos, \d+ Seiten$/)
		await page.getByRole('button', { name: 'Speichern' }).click()
		await page.locator('.fb-title', { hasText: 'Ordner weg' }).waitFor()

		// Deleted in another window meanwhile: the shelf explains it and stays usable
		await page.goto(`${APP}#`)
		await entry.getByRole('button', { name: 'Aktionen für Ordner weg' }).click()
		await page.getByRole('menuitem', { name: 'Löschen' }).click()
		await removeBook('admin', id)
		await page.getByRole('dialog').getByRole('button', { name: 'Buch löschen' }).click()
		await wait(page, 'Dieses Buch gibt es nicht.')
		assert.ok(await page.getByRole('heading', { name: 'Meine Fotobücher' }).isVisible())
		await page.goto(`${APP}#book/${id}`)
		await wait(page, 'Dieses Buch gibt es nicht.')
		await page.close()
	}

	async function share() {
		const folder = `Geteilt-${RUN}`
		await dav('MKCOL', folder)
		for (let i = 1; i <= 16; i++) {
			await copy('Fotobuch-Test/quer-01.jpg', `${folder}/${String(i).padStart(2, '0')}.jpg`)
		}
		const { ocs } = await request('admin', 'POST', '/ocs/v2.php/apps/files_sharing/api/v1/shares', {
			path: `/${folder}`, shareType: 0, shareWith: 'gast', permissions: 1,
		})
		const id = await makeBook('gast', 'Von Admin', folder, { density: 'airy' })
		const page = await open('gast', `#book/${id}`)
		await page.locator('.fb-page--cover img').waitFor()
		await page.waitForTimeout(500)

		// While the book is open
		await request('admin', 'DELETE', `/ocs/v2.php/apps/files_sharing/api/v1/shares/${ocs.data.id}`)
		await page.keyboard.press('End')
		await page.waitForTimeout(500)
		await page.keyboard.press('ArrowLeft')
		await page.locator('.fb-missing:visible', { hasText: 'Keine Vorschau für 16.jpg' }).waitFor()
		await page.waitForTimeout(900)
		await shot(page, 'share-open')
		await page.locator('.fb-missing:visible').first().click()
		await page.locator('dialog.viewer').getByText(/Keine Vorschau für/).waitFor()

		// And afterwards
		await page.reload()
		await wait(page, 'oder er ist nicht mehr mit dir geteilt')
		await page.close()
		await dav('DELETE', folder)
	}

	async function damaged() {
		await dav('MKCOL', `${RUN}/defekt`)
		await copy('Fotobuch-Test/defekt.jpg', `${RUN}/defekt/1-defekt.jpg`)
		await dav('PUT', `${RUN}/defekt/2-leer.png`, new Uint8Array())
		await dav('PUT', `${RUN}/defekt/3-text.heic`, Buffer.from('not a picture'))
		await copy('Fotobuch-Test/quer-01.jpg', `${RUN}/defekt/4-gut.jpg`)
		await copy('Fotobuch-Test/quer-02.jpg', `${RUN}/defekt/titel.jpg`)
		const cover = await idOf('admin', `${RUN}/defekt/titel.jpg`)
		const id = await makeBook('admin', 'Defekte', `${RUN}/defekt`, { sort: 'name', density: 'airy' }, cover)
		await dav('DELETE', `${RUN}/defekt/titel.jpg`)

		const page = await open('admin', `#book/${id}`)
		await page.locator('.fb-title', { hasText: 'Defekte' }).waitFor()
		for (const name of ['1-defekt.jpg', '2-leer.png', '3-text.heic']) {
			await page.locator('.fb-missing', { hasText: name }).waitFor({ state: 'attached' })
		}
		await page.keyboard.press('ArrowRight')
		await page.waitForTimeout(1000)
		await shot(page, 'damaged')
		await page.keyboard.press('ArrowRight')
		await page.waitForTimeout(1000)
		assert.ok(await page.locator('.fb-page:visible img[alt="4-gut.jpg"]').evaluate((image) => image.naturalWidth > 0))

		await page.goto(`${APP}#edit/${id}`)
		await wait(page, 'Erstes Foto')
		await page.locator('.editor__cover').getByText('Keine Vorschau für 1-defekt.jpg').waitFor()
		await page.getByRole('button', { name: 'Titelbild wählen' }).click()
		await page.getByRole('dialog').getByText('Keine Vorschau für 3-text.heic').waitFor()
		await page.waitForTimeout(400)
		await shot(page, 'damaged-cover')
		await page.getByRole('button', { name: '4-gut.jpg' }).click()
		await page.getByRole('button', { name: 'Speichern' }).click()
		await page.locator('.fb-page--cover img').waitFor()
		await page.close()
	}

	async function many() {
		const path = `/var/www/html/data/admin/files/${RUN}/viele`
		nextcloud('php', 'custom_apps/fotobuch/dev/make-photos.php', path, '2000')
		nextcloud('php', 'occ', 'files:scan', `--path=/admin/files/${RUN}/viele`, '--quiet')
		const id = await makeBook('admin', 'Viele Fotos', `${RUN}/viele`, { density: 'dense' })
		const allowed = (pages) => 4 * pages

		for (const [device, options] of Object.entries({ pc: undefined, phone: { ...devices['Pixel 7'], defaultBrowserType: undefined } })) {
			const start = Date.now()
			const page = await open('admin', `#book/${id}`, options)
			await page.locator('.fb-page--cover img').waitFor()
			const time = Date.now() - start
			await page.waitForTimeout(1000)
			assert.ok(page.previews.every((query) => query.get('x') === '1024'))
			const ids = () => new Set(page.previews.map((query) => query.get('fileId'))).size
			const opened = ids()
			// The cover and four pages after it
			assert.ok(opened <= 1 + allowed(4), `${opened} pictures when opening`)

			await page.keyboard.press('ArrowRight')
			await page.waitForTimeout(1000)
			const before = ids()
			for (let i = 0; i < 60; i++) {
				await page.keyboard.press('ArrowRight')
				await page.waitForTimeout(33)
			}
			await page.waitForTimeout(1500)
			const position = await page.locator('.book-view__bar > span').textContent()
			const held = ids() - before
			// The first press may still load its own surroundings
			assert.ok(held <= 2 * allowed(10), `${held} pictures while holding the key`)

			await page.keyboard.press('End')
			await page.waitForTimeout(1000)
			const inMemory = await page.locator('.fb-page img').count()
			assert.ok(inMemory <= allowed(26), `${inMemory} pictures in memory`)
			console.log(`  ${device}: opened after ${time} ms, ${opened} pictures; key held to ${position}: ${held} more; at the end ${inMemory} in memory`)
			await page.close()
		}

		const still = await open('admin', `#book/${id}`, { reducedMotion: 'reduce' })
		await still.locator('.fb-page--cover img').waitFor()
		await still.keyboard.press('ArrowRight')
		await still.waitForTimeout(100)
		assert.match(await still.locator('.book-view__bar > span').textContent(), /^2.3 von/, 'turns at once with reduced motion')
		assert.ok(await still.locator('.fb-page--chapter:visible').isVisible())
		await still.close()

		const page = await open('admin', `#edit/${id}`)
		await wait(page, /^2000 Fotos/)
		await page.getByRole('button', { name: 'Titelbild wählen' }).click()
		await page.waitForTimeout(1500)
		// How far ahead lazy pictures load is up to the browser, Chrome takes about 3000 px
		assert.ok(page.previews.length < 400, `${page.previews.length} pictures to choose the cover`)
		console.log(`  choosing the cover: ${page.previews.length} of 2000 pictures`)
		await page.close()
	}

	async function sample() {
		// Uses the 2000 photos of the test before
		const id = await makeBook('admin', 'Zufall', `${RUN}/viele`, { density: 'airy' })
		const page = await open('admin', `#edit/${id}`, { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true })
		const photos = async () => (await request('admin', 'GET', `/apps/fotobuch/api/books/${id}/photos`)).map(({ fileId }) => fileId)
		await wait(page, /^2000 Fotos/)
		await page.getByText('Zufällige Auswahl').click()
		await wait(page, /^100 Fotos/)
		const number = page.getByLabel('Anzahl Fotos')
		await number.fill('200')
		await number.blur()
		await wait(page, /^200 Fotos/)
		await page.getByText('Zufällige Auswahl').scrollIntoViewIfNeeded()
		await shot(page, 'sample-editor')
		await number.fill('')
		await number.blur()
		assert.equal(await number.inputValue(), '100')
		await number.fill('3000')
		await number.blur()
		await wait(page, 'So viele verschiedene Fotos gibt es hier nicht.')
		await number.fill('150')
		await page.getByRole('button', { name: 'Speichern' }).click()
		await page.locator('.fb-title', { hasText: 'Zufall' }).waitFor()

		const first = await photos()
		assert.equal(new Set(first).size, 150)
		assert.deepEqual(await photos(), first, 'the selection stays')
		const cover = () => page.locator('.fb-page--cover img').getAttribute('src')
		const before = await cover()
		const shuffle = async () => {
			await page.getByRole('button', { name: 'Aktionen für dieses Buch' }).click()
			await page.waitForTimeout(300)
			await shot(page, 'sample-menu')
			await page.getByRole('menuitem', { name: 'Neu mischen' }).click()
		}
		await shuffle()
		await page.waitForFunction((old) => document.querySelector('.fb-page--cover img')?.getAttribute('src') !== old, before)
		const second = await photos()
		assert.equal(second.length, 150)
		assert.notDeepEqual(second, first)

		// Without a connection the book stays as it is
		await page.route('**/api/books/*', (route) => route.request().method() === 'PUT' ? route.abort() : route.continue())
		await shuffle()
		await wait(page, 'Das hat nicht geklappt.')
		await shot(page, 'sample-error')
		assert.deepEqual(await photos(), second)
		assert.ok(await page.locator('.fb-page--cover').isVisible())
		await page.getByRole('button', { name: 'Aktionen für dieses Buch' }).click()
		await page.getByRole('menuitem', { name: 'Buch bearbeiten' }).click()
		await wait(page, /^150 Fotos/)
		await page.close()
	}

	async function places() {
		const id = await makeBook('admin', 'Italien', 'Fotobuch-Test')
		const page = await open('admin', `#edit/${id}`, { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true })
		const dialog = page.getByRole('dialog')
		const box = (name) => dialog.getByRole('checkbox', { name })
		const toggle = (text) => dialog.getByText(text).click()
		await wait(page, /^2\d Fotos/)
		await page.getByRole('button', { name: 'Alle Orte' }).click()
		await dialog.getByText('Rom (5)').waitFor()
		await page.waitForTimeout(400)
		await shot(page, 'places')
		await toggle('Italien')
		assert.ok(await box('Rom (5)').isChecked())
		assert.ok(await box('Rom (5)').isDisabled())
		await toggle('Zermatt (5)')
		await dialog.getByRole('button', { name: 'Fertig' }).click()
		await wait(page, /^15 Fotos/)
		await page.getByRole('button', { name: 'Italien, Zermatt' }).scrollIntoViewIfNeeded()
		await shot(page, 'places-editor')
		await page.getByRole('button', { name: 'Speichern' }).click()
		await page.locator('.fb-title', { hasText: 'Italien' }).waitFor()

		// The names of saved towns are there again, and a town that has no photos any more can be removed
		const book = await request('admin', 'GET', `/apps/fotobuch/api/books/${id}`)
		const { settings } = book
		assert.deepEqual([settings.filters.countries, settings.filters.places], [['IT'], [2657928]])
		settings.filters = { ...settings.filters, countries: [], places: [2657928, 1] }
		await request('admin', 'PUT', `/apps/fotobuch/api/books/${id}`, book)
		await page.goto(`${APP}#edit/${id}`)
		await page.reload()
		await page.getByRole('button', { name: 'Zermatt, Ort ohne Fotos' }).click()
		await toggle('Ort ohne Fotos (0)')
		await dialog.getByText('Ort ohne Fotos').waitFor({ state: 'detached' })
		await dialog.getByRole('button', { name: 'Fertig' }).click()
		await wait(page, /^5 Fotos/)
		await page.getByRole('button', { name: 'Zermatt', exact: true }).click()
		await dialog.getByRole('button', { name: 'Alle Orte' }).click()
		await dialog.getByRole('button', { name: 'Fertig' }).click()
		await wait(page, /^2\d Fotos/)
		await page.close()
	}

	step('prepare')
	await request('admin', 'POST', '/ocs/v2.php/cloud/users', { userid: 'gast', password: USERS.gast }).catch(() => {})
	await dav('MKCOL', RUN)
	await login('admin')
	await login('gast')
	try {
		for (const test of [empty, deleted, share, damaged, many, sample, places]) {
			step(test.name)
			await test()
		}
		assert.deepEqual(errors, [])
	} finally {
		for (const [user, id] of books) {
			await removeBook(user, id).catch(() => {})
		}
		await dav('DELETE', RUN)
	}
}

(async () => {
	const browser = await chromium.launch()
	try {
		await main(browser)
		console.log('OK')
	} finally {
		await browser.close()
	}
})().catch((error) => {
	console.error(error)
	process.exit(1)
})
