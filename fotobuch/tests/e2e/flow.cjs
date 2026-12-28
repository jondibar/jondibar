/*
 * The whole way from a folder to a saved book, on a PC and on a phone, in the running test Nextcloud:
 * npm run test:e2e
 * Needs Playwright (npm install --no-save playwright). SHOTS=<directory> also saves screenshots.
 */
const assert = require('node:assert/strict')
const { chromium, devices } = require('playwright')

const APP = 'http://localhost:8080/apps/fotobuch/'
const DEVICES = {
	pc: { viewport: { width: 1280, height: 800 } },
	phone: { ...devices['Pixel 7'], viewport: { width: 390, height: 844 }, defaultBrowserType: undefined },
}

/** Once for both: Nextcloud itself stumbles when a user logs in twice at the same time for the very first time */
async function login(browser) {
	const context = await browser.newContext()
	const page = await context.newPage()
	await page.goto('http://localhost:8080/login')
	await page.fill('#user', 'admin')
	await page.fill('#password', 'admin')
	await page.press('#password', 'Enter')
	await page.waitForURL((url) => !url.pathname.includes('login'))
	return context.storageState()
}

async function flow(browser, device, storageState) {
	const context = await browser.newContext({ locale: 'de-CH', timezoneId: 'America/New_York', storageState, ...DEVICES[device] })
	const page = await context.newPage()
	page.setDefaultTimeout(10000)
	const errors = []
	page.on('pageerror', (error) => errors.push(error.message))
	const shot = (name) => process.env.SHOTS && page.screenshot({ path: `${process.env.SHOTS}/${device}-${name}.png` })
	const step = (name) => console.log(`${device}: ${name}`)
	const position = () => page.locator('.book-view__bar > span').textContent()
	const summary = page.locator('.editor output')
	const visiblePhoto = page.locator('.fb-page:visible [data-file-id]').first()
	const next = async () => {
		await page.getByRole('button', { name: 'Nächste Seite' }).click()
		await page.waitForTimeout(900)
	}

	/* Real touches on the phone, the mouse on the PC */
	const drag = async (target, distance) => {
		const { x, y, width, height } = await target.boundingBox()
		const from = { x: x + width * 0.7, y: y + height / 2 }
		const session = device === 'phone' ? await context.newCDPSession(page) : null
		const send = (type, point) => session.send('Input.dispatchTouchEvent', { type, touchPoints: point ? [point] : [] })
		await (session ? send('touchStart', from) : page.mouse.move(from.x, from.y).then(() => page.mouse.down()))
		for (let i = 1; i <= 8; i++) {
			const point = { x: from.x + distance * i / 8, y: from.y }
			await (session ? send('touchMove', point) : page.mouse.move(point.x, point.y))
			await page.waitForTimeout(16)
		}
		await (session ? send('touchEnd') : page.mouse.up())
	}

	await page.goto(APP)
	await page.addStyleTag({ content: '#firstrunwizard { display: none !important }' })

	step('new book')
	await page.getByRole('button', { name: 'Neues Buch' }).click()
	await page.getByRole('button', { name: 'Ordner wählen' }).click()
	await page.getByRole('dialog').getByText('Fotobuch-Test', { exact: true }).click()
	await shot('picker')
	await page.getByRole('button', { name: 'Fotobuch-Test wählen' }).click()
	assert.equal(await page.getByLabel('Titel', { exact: true }).inputValue(), 'Fotobuch-Test')
	await summary.getByText(/^26 Fotos, \d+ Seiten$/).waitFor()
	await shot('editor')

	step('settings change the count')
	await page.getByText('Unterordner einschliessen').click()
	await summary.getByText(/^22 Fotos/).waitFor()
	await page.getByText('Unterordner einschliessen').click()
	await page.getByLabel('Format').selectOption('portrait')
	await summary.getByText(/^8 Fotos/).waitFor()
	await page.getByLabel('Format').selectOption({ index: 0 })
	await page.getByLabel('Aufgenommen ab').fill('2026-07-01')
	await page.getByLabel('Aufgenommen ab').blur()
	await page.getByLabel('Aufgenommen bis').fill('2026-08-31')
	await page.getByLabel('Aufgenommen bis').blur()
	await summary.getByText(/^24 Fotos/).waitFor()
	const mixed = await summary.textContent()
	await page.getByLabel('Fotos pro Seite').selectOption('airy')
	await summary.getByText('24 Fotos, 28 Seiten').waitFor()
	await page.getByLabel('Fotos pro Seite').selectOption('mixed')
	await summary.getByText(mixed).waitFor()

	await page.getByLabel('Tags (einer davon genügt)').click()
	await page.getByRole('option', { name: 'Reise' }).click()
	await summary.getByText('0 Fotos, 0 Seiten').waitFor()
	await page.keyboard.press('Escape')
	await page.locator('.editor .vs__deselect').click()
	await summary.getByText(mixed).waitFor()

	step('cover, title, save')
	await page.getByRole('button', { name: 'Titelbild wählen' }).click()
	await shot('cover')
	await page.getByRole('button', { name: 'hoch-03.jpg' }).click()
	const title = `Sommer ${device} ${Date.now() % 100000}`
	await page.getByLabel('Titel', { exact: true }).fill(title)
	await page.getByRole('button', { name: 'Speichern' }).click()

	step('chapters and pages')
	await page.locator('.fb-title', { hasText: title }).waitFor()
	await page.locator('.fb-page--cover img').waitFor()
	await page.waitForTimeout(500)
	await shot('book-cover')
	await next()
	assert.match(await page.locator('.fb-page--chapter:visible').textContent(), /Juli\s*2026/)
	await shot('chapter')
	await next()
	await shot('pages')

	step('large view')
	const id = await visiblePhoto.getAttribute('data-file-id')
	await visiblePhoto[device === 'phone' ? 'tap' : 'click']()
	const viewer = page.locator('dialog.viewer')
	await viewer.locator(`img[src*="fileId=${id}&"]`).waitFor()
	await page.waitForTimeout(500)
	assert.ok(await viewer.isVisible(), 'stays open after the tap')
	await shot('viewer')
	for (let i = 0; i < 6; i++) {
		await viewer.getByRole('button', { name: 'Nächstes Foto' }).click()
	}
	const last = new URL(await viewer.locator('img').getAttribute('src'), APP).searchParams.get('fileId')
	await page.keyboard.press('Escape')
	await viewer.waitFor({ state: 'detached' })
	await page.locator(`.fb-page:visible [data-file-id="${last}"]`).first().waitFor()

	step('dragging')
	const start = await position()
	await drag(visiblePhoto, -200)
	await page.waitForTimeout(1000)
	assert.notEqual(await position(), start, 'dragging a photo turns the page')
	assert.equal(await viewer.count(), 0, 'and does not open it')
	await visiblePhoto.click()
	const picture = viewer.locator('img')
	const shown = await picture.getAttribute('src')
	await drag(picture, -200)
	assert.notEqual(await picture.getAttribute('src'), shown, 'dragging goes to the next photo')
	await viewer.getByRole('button', { name: 'Schliessen' }).click()
	await viewer.waitFor({ state: 'detached' })

	step('full screen')
	await page.getByRole('button', { name: 'Vollbild', exact: true }).click()
	await page.waitForTimeout(500)
	const box = await page.locator('.book-view').boundingBox()
	assert.deepEqual([box.x, box.y, box.width], [0, 0, page.viewportSize().width])
	await shot('full')
	await visiblePhoto.click()
	await viewer.waitFor()
	await page.keyboard.press('Escape')
	await viewer.waitFor({ state: 'detached' })
	if (await page.locator('.book-view--full').count()) {
		await page.getByRole('button', { name: 'Vollbild verlassen' }).click()
	}
	await page.locator('.book-view--full').waitFor({ state: 'detached' })

	if (device === 'phone') {
		step('rotate')
		const before = await position()
		await page.setViewportSize({ width: 844, height: 390 })
		await page.waitForTimeout(500)
		await shot('landscape')
		assert.match(await position(), /–/)
		await page.setViewportSize({ width: 390, height: 844 })
		await page.waitForTimeout(500)
		assert.equal(await position(), before)
	}

	step('edit keeps the values')
	await page.getByRole('button', { name: 'Buch bearbeiten' }).click()
	await summary.getByText(mixed).waitFor()
	assert.equal(await page.getByLabel('Aufgenommen bis').inputValue(), '2026-08-31')
	await page.getByText('Gewähltes Foto').waitFor()
	await page.getByText('/Fotobuch-Test').waitFor()
	await page.getByLabel('Sortieren nach').selectOption('name')
	await summary.getByText(/^24 Fotos/).waitFor()
	await page.getByRole('button', { name: 'Speichern' }).click()
	await page.locator('.fb-title', { hasText: title }).waitFor()
	assert.equal(await page.locator('.fb-page--chapter').count(), 0, 'no chapters when sorted by name')

	step('shelf and delete')
	await page.getByRole('button', { name: 'Zum Regal' }).click()
	const entry = page.locator('.shelf li', { hasText: title })
	await entry.getByText('24 Fotos').waitFor()
	await page.waitForTimeout(500)
	await shot('shelf')
	await entry.getByRole('button', { name: `Aktionen für ${title}` }).click()
	await page.getByRole('menuitem', { name: 'Löschen' }).click()
	await page.getByRole('dialog').getByText(`«${title}»`).waitFor()
	await shot('delete')
	await page.getByRole('dialog').getByRole('button', { name: 'Buch löschen' }).click()
	await entry.waitFor({ state: 'detached' })

	assert.deepEqual(errors, [])
	await context.close()
}

(async () => {
	const browser = await chromium.launch()
	try {
		const storageState = await login(browser)
		const results = await Promise.allSettled(Object.keys(DEVICES).map((device) => flow(browser, device, storageState)))
		const failed = results.filter(({ status }) => status === 'rejected')
		if (failed.length) {
			throw new AggregateError(failed.map(({ reason }) => reason))
		}
		console.log('OK')
	} finally {
		await browser.close()
	}
})().catch((error) => {
	console.error(error)
	process.exit(1)
})
