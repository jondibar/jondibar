/**
 * Video Reels – vertical swipe video feed for Nextcloud.
 * Plain JavaScript, no build step.
 *
 * Latency strategy:
 *  - a small pool of <video> elements is kept around the current position
 *    (prev, current, next, next+1)
 *  - the current video always loads first; neighbours get their source only once
 *    the current one can play, so they do not steal bandwidth on slow connections
 *  - optional SD mode uses small 720p versions created on the server (ffmpeg)
 *  - elements are matched by file path, so re-ordering (shuffle, list refresh)
 *    never reloads the video that is currently playing
 *  - play() is called immediately on navigation, not after the slide animation
 *  - the video list is cached in localStorage and shown instantly while a fresh
 *    list is fetched in the background
 *  - files are streamed directly via WebDAV, which supports HTTP range requests
 */
(function () {
	'use strict'

	const APP = 'videoreels'
	const WINDOW = [-1, 0, 1, 2] // relative positions kept in the DOM
	const SWIPE_DISTANCE = 0.15 // fraction of the stage height
	const SWIPE_VELOCITY = 0.45 // px per ms
	const ANIMATION_MS = 220
	const WHEEL_THRESHOLD = 40
	const WHEEL_LOCK_MS = 350

	// ------------------------------------------------------------------ helpers

	function loadState(key, fallback) {
		const el = document.getElementById('initial-state-' + APP + '-' + key)
		if (!el) return fallback
		try {
			// base64 -> UTF-8 safe decoding
			const bytes = Uint8Array.from(atob(el.value), (c) => c.charCodeAt(0))
			return JSON.parse(new TextDecoder().decode(bytes))
		} catch (e) {
			return fallback
		}
	}

	function requestToken() {
		return (window.OC && window.OC.requestToken)
			|| document.head.dataset.requesttoken
			|| ''
	}

	async function api(method, url, body) {
		const res = await fetch(url, {
			method,
			credentials: 'same-origin',
			headers: {
				requesttoken: requestToken(),
				'Content-Type': 'application/json',
				Accept: 'application/json',
			},
			body: body ? JSON.stringify(body) : undefined,
		})
		let data = null
		try { data = await res.json() } catch (e) { /* ignore */ }
		return { ok: res.ok, status: res.status, data }
	}

	function storageGet(key) {
		try { return JSON.parse(localStorage.getItem(APP + ':' + key)) } catch (e) { return null }
	}
	function storageSet(key, value) {
		try { localStorage.setItem(APP + ':' + key, JSON.stringify(value)) } catch (e) { /* quota */ }
	}

	function mod(n, m) { return ((n % m) + m) % m }

	function shuffled(arr) {
		const a = arr.slice()
		for (let i = a.length - 1; i > 0; i--) {
			const j = Math.floor(Math.random() * (i + 1))
			const t = a[i]; a[i] = a[j]; a[j] = t
		}
		return a
	}

	function el(tag, cls, text) {
		const e = document.createElement(tag)
		if (cls) e.className = cls
		if (text !== undefined) e.textContent = text
		return e
	}

	function formatTime(s) {
		if (!isFinite(s)) return '0:00'
		s = Math.floor(s)
		return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0')
	}

	const ICONS = {
		shuffle: '<svg viewBox="0 0 24 24"><path d="M14.8 4H20v5.2l-1.9-1.9-3.4 3.4-1.4-1.4 3.4-3.4L14.8 4zM4 5.4 5.4 4 20 18.6 18.6 20 4 5.4zM14.8 20l1.9-1.9-2.8-2.8 1.4-1.4 2.8 2.8L20 14.8V20h-5.2z"/></svg>',
		volume: '<svg viewBox="0 0 24 24"><path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3A4.5 4.5 0 0 0 14 8v8a4.5 4.5 0 0 0 2.5-4zM14 3.2v2.1a7 7 0 0 1 0 13.4v2.1a9 9 0 0 0 0-17.6z"/></svg>',
		muted: '<svg viewBox="0 0 24 24"><path d="M16.5 12A4.5 4.5 0 0 0 14 8v2.2l2.5 2.5V12zM19 12a7 7 0 0 1-.6 2.8l1.5 1.5A9 9 0 0 0 14 3.2v2.1a7 7 0 0 1 5 6.7zM4.3 3 3 4.3 7.7 9H3v6h4l5 5v-6.7l4.3 4.3a7 7 0 0 1-2.3 1.2v2.1a9 9 0 0 0 3.7-1.8l2 2 1.3-1.3L4.3 3zM12 4 9.9 6.1 12 8.2V4z"/></svg>',
		fullscreen: '<svg viewBox="0 0 24 24"><path d="M7 14H5v5h5v-2H7v-3zm-2-4h2V7h3V5H5v5zm12 7h-3v2h5v-5h-2v3zM14 5v2h3v3h2V5h-5z"/></svg>',
		settings: '<svg viewBox="0 0 24 24"><path d="M10 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-8l-2-2z"/></svg>',
		play: '<svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>',
		pause: '<svg viewBox="0 0 24 24"><path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/></svg>',
		up: '<svg viewBox="0 0 24 24"><path d="M7.4 15.4 12 10.8l4.6 4.6L18 14l-6-6-6 6z"/></svg>',
		down: '<svg viewBox="0 0 24 24"><path d="M7.4 8.6 12 13.2l4.6-4.6L18 10l-6 6-6-6z"/></svg>',
	}

	function iconButton(name, title) {
		const b = el('button', 'vr-btn vr-btn-' + name)
		b.type = 'button'
		b.title = title
		b.setAttribute('aria-label', title)
		b.innerHTML = ICONS[name]
		return b
	}

	// -------------------------------------------------------------------- state

	const config = loadState('config', {})
	const root = document.getElementById('videoreels')
	if (!root) return

	const state = {
		folder: config.folder || '',
		items: [], // sorted list from server
		order: [], // current play order (shuffled or sorted)
		pos: 0, // virtual, unbounded position; item = order[mod(pos, n)]
		shuffle: storageGet('shuffle') ?? !!config.shuffle,
		muted: storageGet('muted') ?? false, // user's explicit choice
		quality: storageGet('quality') === 'sd' ? 'sd' : 'hd',
		mobile: storageGet('mobile') || { available: false, ready: 0, total: 0 }, // server side SD versions
		autoMuted: false, // forced by browser autoplay policy
		paused: false,
		slides: [], // pool of slide objects
		dragging: null,
		wheelAcc: 0,
		wheelLockUntil: 0,
		keyLockUntil: 0,
		animating: false,
	}

	// ---------------------------------------------------------------------- DOM

	root.innerHTML = ''
	const stage = el('div', 'vr-stage')
	const overlay = el('div', 'vr-overlay')
	const topBar = el('div', 'vr-top')
	const btnShuffle = iconButton('shuffle', 'Zufallswiedergabe (S)')
	const btnMute = iconButton('volume', 'Ton an/aus (M)')
	const btnFull = iconButton('fullscreen', 'Vollbild (F)')
	const btnSettings = iconButton('settings', 'Ordner wählen')
	const btnQuality = el('button', 'vr-btn vr-btn-quality', 'HD')
	btnQuality.type = 'button'
	topBar.append(btnQuality, btnShuffle, btnMute, btnFull, btnSettings)

	const sideNav = el('div', 'vr-side')
	const btnPrev = iconButton('up', 'Vorheriges Video (↑)')
	const btnNext = iconButton('down', 'Nächstes Video (↓)')
	sideNav.append(btnPrev, btnNext)

	const info = el('div', 'vr-info')
	const infoName = el('div', 'vr-name')
	const infoMeta = el('div', 'vr-meta')
	info.append(infoName, infoMeta)

	const progress = el('div', 'vr-progress')
	const progressBar = el('div', 'vr-progress-bar')
	progress.append(progressBar)

	const centerIcon = el('div', 'vr-center-icon')
	const hint = el('div', 'vr-hint')
	const message = el('div', 'vr-message')
	message.hidden = true

	overlay.append(topBar, sideNav, info, progress, centerIcon, hint)
	root.append(stage, overlay, message)

	// ------------------------------------------------------------- slide pool

	function createSlide() {
		const node = el('div', 'vr-slide')
		const video = document.createElement('video')
		video.playsInline = true
		video.setAttribute('playsinline', '')
		video.setAttribute('webkit-playsinline', '')
		video.loop = true
		video.preload = 'auto'
		video.disablePictureInPicture = false
		video.controls = false
		const spinner = el('div', 'vr-spinner')
		spinner.hidden = true
		const error = el('div', 'vr-slide-error')
		error.hidden = true
		node.append(video, spinner, error)
		stage.append(node)

		// url: wanted source, loaded: whether it was handed to the <video> yet
		const slide = { node, video, spinner, error, path: null, vpos: null, url: null, loaded: false, item: null }

		video.addEventListener('waiting', () => { if (isCurrent(slide)) spinner.hidden = false })
		video.addEventListener('playing', () => { spinner.hidden = true })
		video.addEventListener('canplay', () => {
			spinner.hidden = true
			if (isCurrent(slide)) scheduleNeighbors(0)
		})
		video.addEventListener('error', () => {
			if (!slide.path || !slide.loaded) return
			if (slide.item && isMobileUrl(slide.url)) {
				// SD version missing (e.g. just cleaned up) -> fall back to the original
				slide.item.mobile = null
				loadSlide(slide, urlFor(slide.item))
				if (isCurrent(slide)) playCurrent()
				return
			}
			spinner.hidden = true
			error.hidden = false
			error.textContent = 'Video kann nicht abgespielt werden (Format vom Browser nicht unterstützt?)'
		})
		video.addEventListener('timeupdate', () => { if (isCurrent(slide)) updateProgress() })
		video.addEventListener('loadedmetadata', () => { if (isCurrent(slide)) updateInfo() })
		return slide
	}

	for (let i = 0; i < WINDOW.length; i++) state.slides.push(createSlide())

	function isCurrent(slide) { return slide.vpos === state.pos && slide.path !== null }
	function currentSlide() { return state.slides.find(isCurrent) || null }

	function itemAt(vpos) {
		const n = state.order.length
		return n ? state.items[state.order[mod(vpos, n)]] : null
	}

	function useSd(item) {
		return state.quality === 'sd' && item.mobile === 'ready'
	}

	function isMobileUrl(url) {
		return !!url && url.indexOf(config.apiBase + '/mobile/') === 0
	}

	function urlFor(item) {
		const v = '?v=' + encodeURIComponent(item.etag || '')
		if (useSd(item)) return config.apiBase + '/mobile/' + item.id + v
		const encoded = item.path.split('/').map(encodeURIComponent).join('/')
		// etag as cache buster so changed files are not served stale
		return config.davBase + encoded + v
	}

	/** Hand the source to the <video> element (starts the download). */
	function loadSlide(slide, url) {
		const v = slide.video
		// keep the position when switching HD <-> SD of the same video
		const keepTime = slide.loaded && slide.url !== url && isCurrent(slide) ? v.currentTime : 0
		slide.url = url
		slide.loaded = true
		slide.error.hidden = true
		v.src = url
		if (keepTime > 0) {
			v.addEventListener('loadedmetadata', () => {
				try { v.currentTime = keepTime } catch (e) { /* ignore */ }
			}, { once: true })
		}
	}

	function unloadVideo(slide) {
		slide.loaded = false
		slide.video.pause()
		if (slide.video.hasAttribute('src')) {
			slide.video.removeAttribute('src')
			slide.video.load() // abort pending download
		}
	}

	function assignSlide(slide, vpos, item) {
		slide.vpos = vpos
		slide.item = item
		const url = urlFor(item)
		if (slide.path === item.path && slide.url === url) {
			// already loaded or waiting for its turn
			if (!slide.loaded && vpos === state.pos) loadSlide(slide, url)
			return
		}
		const sameVideo = slide.path === item.path
		slide.path = item.path
		slide.spinner.hidden = true
		if (vpos === state.pos) {
			loadSlide(slide, url) // current video: load immediately
		} else {
			if (!sameVideo) unloadVideo(slide)
			slide.url = url
			slide.loaded = false // neighbours: loaded by scheduleNeighbors()
		}
	}

	function releaseSlide(slide) {
		slide.vpos = null
		slide.path = null
		slide.url = null
		slide.item = null
		unloadVideo(slide)
	}

	/**
	 * Load the neighbours once the current video can play (or after a timeout),
	 * next video first.
	 */
	let neighbourTimer = null
	function scheduleNeighbors(delay) {
		clearTimeout(neighbourTimer)
		const cur = currentSlide()
		const ready = !cur || cur.video.readyState >= 3 || cur.error.hidden === false
		neighbourTimer = setTimeout(loadNeighbors, ready ? delay : 2500)
	}

	function loadNeighbors() {
		const pendingSlides = state.slides
			.filter((s) => s.vpos !== null && s.url && !s.loaded)
			.sort((a, b) => rank(a.vpos - state.pos) - rank(b.vpos - state.pos))
		for (const s of pendingSlides) loadSlide(s, s.url)
	}

	function rank(off) { return off === 1 ? 0 : off === -1 ? 1 : 2 }

	/** Make sure the slides for the visible window exist and are loaded. */
	function syncSlides() {
		const n = state.order.length
		if (!n) {
			state.slides.forEach(releaseSlide)
			return
		}
		const wanted = WINDOW
			.filter((off) => n > 1 || off === 0)
			.sort((a, b) => Math.abs(a) - Math.abs(b)) // current first
			.map((off) => ({ vpos: state.pos + off, item: itemAt(state.pos + off) }))
			// the +2 preload slot is useless if that file is already in the window (tiny lists)
			.filter((w, i, all) => Math.abs(w.vpos - state.pos) <= 1
				|| !all.some((o) => Math.abs(o.vpos - state.pos) <= 1 && o.item.path === w.item.path))

		const free = new Set(state.slides)
		const pending = []
		// 1) exact matches (same vpos & file)
		for (const w of wanted) {
			const s = [...free].find((sl) => sl.vpos === w.vpos && sl.path === w.item.path)
			if (s) { free.delete(s); assignSlide(s, w.vpos, w.item) } else pending.push(w)
		}
		// 2) same file somewhere else (re-ordered list) -> keep buffer
		const rest = []
		for (const w of pending) {
			const s = [...free].find((sl) => sl.path === w.item.path)
			if (s) { free.delete(s); assignSlide(s, w.vpos, w.item) } else rest.push(w)
		}
		// 3) recycle free slides; nearest positions first
		rest.sort((a, b) => Math.abs(a.vpos - state.pos) - Math.abs(b.vpos - state.pos))
		for (const w of rest) {
			const s = free.values().next().value
			free.delete(s)
			assignSlide(s, w.vpos, w.item)
		}
		free.forEach(releaseSlide)

		for (const s of state.slides) {
			if (s.vpos === null) continue
			const off = s.vpos - state.pos
			// buffer the current and the next video; for the others only the start
			s.video.preload = off === 0 || off === 1 ? 'auto' : 'metadata'
		}
		scheduleNeighbors(150)
	}

	function layout(dragPx, animate) {
		const h = stage.clientHeight || 1
		for (const s of state.slides) {
			if (s.vpos === null) {
				s.node.style.visibility = 'hidden'
				continue
			}
			const off = s.vpos - state.pos
			s.node.style.visibility = Math.abs(off) <= 1 ? 'visible' : 'hidden'
			s.node.style.transition = animate ? 'transform ' + ANIMATION_MS + 'ms cubic-bezier(.2,.8,.2,1)' : 'none'
			s.node.style.transform = 'translate3d(0,' + (off * h + (dragPx || 0)) + 'px,0)'
		}
	}

	// ---------------------------------------------------------------- playback

	function effectiveMuted() { return state.muted || state.autoMuted }

	function playCurrent() {
		for (const s of state.slides) {
			if (!isCurrent(s)) {
				if (!s.video.paused) s.video.pause()
				continue
			}
			const v = s.video
			v.muted = effectiveMuted()
			if (state.paused) { v.pause(); continue }
			const p = v.play()
			if (p && p.catch) {
				p.catch((err) => {
					if (err && err.name === 'NotAllowedError' && !v.muted) {
						// Autoplay with sound blocked -> play muted until the first interaction
						state.autoMuted = true
						v.muted = true
						updateButtons()
						showHint('Tippen oder Taste drücken für Ton')
						v.play().catch(() => {})
					}
				})
			}
		}
		updateButtons()
	}

	function rewindOthers() {
		for (const s of state.slides) {
			if (!isCurrent(s) && s.vpos !== null && s.video.currentTime > 0) {
				try { s.video.currentTime = 0 } catch (e) { /* not seekable yet */ }
			}
		}
	}

	function go(delta) {
		if (state.order.length < 2 || !delta) {
			layout(0, true)
			return
		}
		state.pos += delta
		state.paused = false
		syncSlides()
		// start the new video right away; the slide animation runs in parallel
		playCurrent()
		layout(0, true)
		updateInfo()
		updateProgress()
		rememberPosition()
		clearTimeout(go._t)
		go._t = setTimeout(rewindOthers, ANIMATION_MS + 50)
	}

	function togglePause() {
		const s = currentSlide()
		if (!s) return
		state.paused = !state.paused
		if (state.paused) s.video.pause()
		else playCurrent()
		flashIcon(state.paused ? 'pause' : 'play')
	}

	function toggleMute() {
		if (state.autoMuted) {
			state.autoMuted = false
			state.muted = false
		} else {
			state.muted = !state.muted
		}
		storageSet('muted', state.muted)
		const s = currentSlide()
		if (s) s.video.muted = effectiveMuted()
		updateButtons()
		hideHint()
	}

	/** Any real user gesture lifts the autoplay restriction. */
	function onUserGesture() {
		if (!state.autoMuted) return
		state.autoMuted = false
		hideHint()
		const s = currentSlide()
		if (s) {
			s.video.muted = effectiveMuted()
			if (!state.paused) s.video.play().catch(() => {})
		}
		updateButtons()
	}

	function seek(seconds) {
		const s = currentSlide()
		if (!s || !isFinite(s.video.duration)) return
		s.video.currentTime = Math.max(0, Math.min(s.video.duration - 0.1, s.video.currentTime + seconds))
		updateProgress()
	}

	// ------------------------------------------------------------------ order

	function buildOrder(keepPath) {
		const n = state.items.length
		const indices = state.items.map((_, i) => i)
		let keepIndex = keepPath ? state.items.findIndex((it) => it.path === keepPath) : -1
		if (state.shuffle) {
			let order = shuffled(indices)
			if (keepIndex >= 0) order = [keepIndex].concat(order.filter((i) => i !== keepIndex))
			state.order = order
			state.pos = 0
		} else {
			state.order = indices
			if (keepIndex < 0 && keepPath === undefined) {
				const saved = storageGet('last:' + state.folder)
				keepIndex = saved ? state.items.findIndex((it) => it.path === saved) : -1
			}
			state.pos = keepIndex >= 0 ? keepIndex : 0
		}
		if (!n) state.pos = 0
	}

	function toggleShuffle() {
		const cur = itemAt(state.pos)
		state.shuffle = !state.shuffle
		storageSet('shuffle', state.shuffle)
		api('PUT', config.apiBase + '/settings', { shuffle: state.shuffle })
		buildOrder(cur ? cur.path : null)
		syncSlides()
		layout(0, false)
		playCurrent()
		updateInfo()
		flashText(state.shuffle ? 'Zufall an' : 'Zufall aus')
	}

	function toggleQuality() {
		if (!state.mobile.available && state.quality === 'hd') {
			flashText('SD nicht verfügbar (ffmpeg fehlt auf dem Server)')
			return
		}
		state.quality = state.quality === 'sd' ? 'hd' : 'sd'
		storageSet('quality', state.quality)
		syncSlides()
		playCurrent()
		updateInfo()
		const m = state.mobile
		flashText(state.quality === 'sd'
			? 'SD' + (m.ready < m.total ? ' (' + m.ready + '/' + m.total + ' bereit)' : '')
			: 'HD (Original)')
	}

	function rememberPosition() {
		const cur = itemAt(state.pos)
		if (cur && !state.shuffle) storageSet('last:' + state.folder, cur.path)
	}

	// --------------------------------------------------------------------- UI

	function updateButtons() {
		btnShuffle.classList.toggle('vr-active', state.shuffle)
		btnShuffle.setAttribute('aria-pressed', String(state.shuffle))
		btnMute.innerHTML = effectiveMuted() ? ICONS.muted : ICONS.volume
		btnQuality.textContent = state.quality === 'sd' ? 'SD' : 'HD'
		btnQuality.classList.toggle('vr-active', state.quality === 'sd')
		btnQuality.title = state.quality === 'sd'
			? 'Kleine Versionen für mobile Daten (Q) – ' + state.mobile.ready + '/' + state.mobile.total + ' bereit'
			: 'Originalqualität (Q)'
		const single = state.order.length < 2
		btnPrev.disabled = single
		btnNext.disabled = single
	}

	function updateInfo() {
		const item = itemAt(state.pos)
		if (!item) {
			infoName.textContent = ''
			infoMeta.textContent = ''
			return
		}
		const n = state.order.length
		const folderPrefix = state.folder === '/' ? '/' : state.folder + '/'
		let dir = item.path.startsWith(folderPrefix) ? item.path.slice(folderPrefix.length) : item.path
		dir = dir.includes('/') ? dir.slice(0, dir.lastIndexOf('/')) : ''
		infoName.textContent = item.name.replace(/\.[^.]+$/, '')
		const date = new Date(item.mtime * 1000).toLocaleDateString()
		infoMeta.textContent = (mod(state.pos, n) + 1) + ' / ' + n
			+ (state.shuffle ? ' · Zufall' : '')
			+ (state.quality === 'sd' ? (useSd(item) || item.mobile === 'original' ? ' · SD' : ' · HD (SD noch nicht bereit)') : '')
			+ ' · ' + date
			+ (dir ? ' · ' + dir : '')
	}

	function updateProgress() {
		const s = currentSlide()
		if (!s || !isFinite(s.video.duration) || s.video.duration <= 0) {
			progressBar.style.transform = 'scaleX(0)'
			progress.title = ''
			return
		}
		progressBar.style.transform = 'scaleX(' + (s.video.currentTime / s.video.duration) + ')'
		progress.title = formatTime(s.video.currentTime) + ' / ' + formatTime(s.video.duration)
	}

	function flashIcon(name) {
		centerIcon.innerHTML = ICONS[name]
		centerIcon.classList.remove('vr-flash')
		void centerIcon.offsetWidth
		centerIcon.classList.add('vr-flash')
	}

	function flashText(text) {
		centerIcon.innerHTML = ''
		centerIcon.textContent = text
		centerIcon.classList.remove('vr-flash')
		void centerIcon.offsetWidth
		centerIcon.classList.add('vr-flash')
	}

	function showHint(text) { hint.textContent = text; hint.hidden = false }
	function hideHint() { hint.hidden = true }
	hideHint()

	function showMessage(html, withButton) {
		message.hidden = false
		message.innerHTML = ''
		const p = el('div')
		p.textContent = html
		message.append(p)
		if (withButton) {
			const b = el('button', 'vr-primary', 'Ordner wählen')
			b.type = 'button'
			b.addEventListener('click', openSettings)
			message.append(b)
		}
		overlay.hidden = true
	}

	function hideMessage() {
		message.hidden = true
		overlay.hidden = false
	}

	function toggleFullscreen() {
		if (document.fullscreenElement) {
			document.exitFullscreen().catch(() => {})
		} else if (root.requestFullscreen) {
			root.requestFullscreen().catch(() => {})
		} else {
			// iOS Safari: only the video element itself can go fullscreen
			const s = currentSlide()
			if (s && s.video.webkitEnterFullscreen) s.video.webkitEnterFullscreen()
		}
	}

	// -------------------------------------------------------------- settings

	function openSettings() {
		const pick = window.OC && window.OC.dialogs && window.OC.dialogs.filepicker
		if (typeof pick === 'function') {
			try {
				pick.call(window.OC.dialogs, 'Video-Ordner wählen', (path) => {
					if (typeof path === 'string' && path) saveFolder(path)
				}, false, 'httpd/unix-directory', true, window.OC.dialogs.FILEPICKER_TYPE_CHOOSE || 1, state.folder || '/')
				return
			} catch (e) { /* fall back to the simple dialog */ }
		}
		openFolderDialog()
	}

	function openFolderDialog() {
		const backdrop = el('div', 'vr-dialog-backdrop')
		const dialog = el('form', 'vr-dialog')
		const label = el('label', null, 'Ordner in deinen Dateien (inkl. Unterordner):')
		const input = el('input')
		input.type = 'text'
		input.value = state.folder || '/'
		input.placeholder = '/Videos/Reels'
		label.append(input)
		const err = el('div', 'vr-dialog-error')
		const buttons = el('div', 'vr-dialog-buttons')
		const cancel = el('button', null, 'Abbrechen')
		cancel.type = 'button'
		const ok = el('button', 'vr-primary', 'Speichern')
		ok.type = 'submit'
		buttons.append(cancel, ok)
		dialog.append(label, err, buttons)
		backdrop.append(dialog)
		root.append(backdrop)
		input.focus()
		input.select()

		const close = () => backdrop.remove()
		cancel.addEventListener('click', close)
		backdrop.addEventListener('click', (e) => { if (e.target === backdrop) close() })
		dialog.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); e.stopPropagation() })
		dialog.addEventListener('submit', async (e) => {
			e.preventDefault()
			err.textContent = ''
			const result = await saveFolder(input.value)
			if (result === true) close()
			else err.textContent = result
		})
	}

	async function saveFolder(path) {
		const res = await api('PUT', config.apiBase + '/settings', { folder: path })
		if (!res.ok) {
			const msg = res.data && res.data.error === 'folder_not_found'
				? 'Ordner nicht gefunden.'
				: 'Speichern fehlgeschlagen.'
			if (!document.querySelector('.vr-dialog')) showMessage(msg, true)
			return msg
		}
		state.folder = res.data.folder
		await loadVideos(false)
		return true
	}

	// ------------------------------------------------------------------- data

	function sameList(a, b) {
		if (a.length !== b.length) return false
		for (let i = 0; i < a.length; i++) {
			if (a[i].path !== b[i].path || a[i].etag !== b[i].etag || a[i].mobile !== b[i].mobile) return false
		}
		return true
	}

	function applyItems(items, keepCurrent) {
		const cur = keepCurrent ? itemAt(state.pos) : null
		state.items = items
		buildOrder(cur ? cur.path : undefined)
		if (!items.length) {
			syncSlides()
			showMessage('In „' + state.folder + '“ wurden keine Videos gefunden.', true)
			return
		}
		hideMessage()
		syncSlides()
		layout(0, false)
		playCurrent()
		updateInfo()
		updateProgress()
	}

	async function loadVideos(useCache) {
		if (!state.folder) {
			showMessage('Wähle einen Ordner, aus dem die Videos abgespielt werden sollen.', true)
			return
		}
		const cacheKey = 'list:' + state.folder
		const cached = useCache ? storageGet(cacheKey) : null
		const hadCache = Array.isArray(cached) && cached.length > 0
		if (hadCache) applyItems(cached, false)
		else if (!state.items.length) showMessage('Lade Videos …', false)

		const res = await api('GET', config.apiBase + '/videos')
		if (!res.ok) {
			if (res.data && res.data.error === 'no_folder') {
				showMessage('Wähle einen Ordner, aus dem die Videos abgespielt werden sollen.', true)
			} else if (res.data && res.data.error === 'folder_not_found') {
				showMessage('Der Ordner „' + state.folder + '“ existiert nicht mehr.', true)
			} else if (!hadCache) {
				showMessage('Videos konnten nicht geladen werden (HTTP ' + res.status + ').', true)
			}
			return
		}
		if (res.data.mobile) {
			state.mobile = res.data.mobile
			storageSet('mobile', state.mobile)
			updateButtons()
		}
		const fresh = res.data.videos || []
		storageSet(cacheKey, fresh)
		if (!hadCache || !sameList(cached, fresh)) applyItems(fresh, hadCache)
	}

	// ----------------------------------------------------------------- input

	stage.addEventListener('pointerdown', (e) => {
		if (e.button !== undefined && e.button !== 0) return
		const wasAutoMuted = state.autoMuted
		onUserGesture()
		state.dragging = { wasAutoMuted, id: e.pointerId, y: e.clientY, x: e.clientX, t: performance.now(), dy: 0, moved: false }
		try { stage.setPointerCapture(e.pointerId) } catch (err) { /* ignore */ }
	})

	stage.addEventListener('pointermove', (e) => {
		const d = state.dragging
		if (!d || d.id !== e.pointerId) return
		d.dy = e.clientY - d.y
		if (!d.moved && Math.abs(d.dy) > 6) d.moved = true
		if (!d.moved) return
		let dy = d.dy
		if (state.order.length < 2) dy = dy / 4 // rubber band
		layout(dy, false)
	})

	function endDrag(e, cancelled) {
		const d = state.dragging
		if (!d || d.id !== e.pointerId) return
		state.dragging = null
		const dt = Math.max(1, performance.now() - d.t)
		const h = stage.clientHeight || 1
		if (!d.moved) {
			// a first tap that only enabled the sound should not pause the video
			if (!cancelled && !d.wasAutoMuted && Math.abs(e.clientX - d.x) < 10) togglePause()
			return
		}
		const velocity = d.dy / dt
		if (!cancelled && (Math.abs(d.dy) > h * SWIPE_DISTANCE || Math.abs(velocity) > SWIPE_VELOCITY)) {
			go(d.dy < 0 ? 1 : -1)
		} else {
			layout(0, true)
		}
	}
	stage.addEventListener('pointerup', (e) => endDrag(e, false))
	stage.addEventListener('pointercancel', (e) => endDrag(e, true))

	root.addEventListener('wheel', (e) => {
		if (e.target.closest('.vr-dialog')) return
		e.preventDefault()
		const now = performance.now()
		if (now < state.wheelLockUntil) return
		state.wheelAcc += e.deltaMode === 1 ? e.deltaY * 16 : e.deltaY
		if (Math.abs(state.wheelAcc) >= WHEEL_THRESHOLD) {
			go(state.wheelAcc > 0 ? 1 : -1)
			state.wheelAcc = 0
			state.wheelLockUntil = now + WHEEL_LOCK_MS
		}
		clearTimeout(root._wheelReset)
		root._wheelReset = setTimeout(() => { state.wheelAcc = 0 }, 150)
	}, { passive: false })

	document.addEventListener('keydown', (e) => {
		const t = e.target
		if (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName))) return
		if (e.ctrlKey || e.metaKey || e.altKey) return
		if (document.querySelector('.vr-dialog-backdrop, .oc-dialog, .modal-mask')) return
		let handled = true
		switch (e.key) {
		case 'ArrowDown': case 'PageDown': case 'j': case 'J':
			if (!e.repeat || performance.now() > state.keyLockUntil) {
				go(1); state.keyLockUntil = performance.now() + 150
			}
			break
		case 'ArrowUp': case 'PageUp': case 'k': case 'K':
			if (!e.repeat || performance.now() > state.keyLockUntil) {
				go(-1); state.keyLockUntil = performance.now() + 150
			}
			break
		case ' ': case 'Enter': togglePause(); break
		case 'ArrowRight': seek(5); break
		case 'ArrowLeft': seek(-5); break
		case 'm': case 'M': toggleMute(); break
		case 's': case 'S': toggleShuffle(); break
		case 'f': case 'F': toggleFullscreen(); break
		case 'q': case 'Q': toggleQuality(); break
		default: handled = false
		}
		if (handled) {
			e.preventDefault()
			onUserGesture()
		}
	})

	function btn(b, fn) {
		b.addEventListener('pointerdown', (e) => e.stopPropagation())
		b.addEventListener('click', (e) => { e.stopPropagation(); onUserGesture(); fn() })
	}
	btn(btnShuffle, toggleShuffle)
	btn(btnMute, toggleMute)
	btn(btnFull, toggleFullscreen)
	btn(btnSettings, openSettings)
	btn(btnQuality, toggleQuality)
	btn(btnPrev, () => go(-1))
	btn(btnNext, () => go(1))

	progress.addEventListener('pointerdown', (e) => {
		e.stopPropagation()
		const s = currentSlide()
		if (!s || !isFinite(s.video.duration)) return
		const r = progress.getBoundingClientRect()
		s.video.currentTime = Math.max(0, Math.min(1, (e.clientX - r.left) / r.width)) * s.video.duration
		updateProgress()
	})

	window.addEventListener('resize', () => layout(0, false))
	document.addEventListener('fullscreenchange', () => requestAnimationFrame(() => layout(0, false)))
	document.addEventListener('visibilitychange', () => {
		const s = currentSlide()
		if (!s) return
		if (document.hidden) s.video.pause()
		else if (!state.paused) s.video.play().catch(() => {})
	})

	// ------------------------------------------------------------------- start

	updateButtons()
	root.focus({ preventScroll: true })
	loadVideos(true)
})()
