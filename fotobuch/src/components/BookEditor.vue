<template>
	<div class="editor">
		<h2>{{ id === null ? t('fotobuch', 'New book') : t('fotobuch', 'Edit book') }}</h2>
		<NcLoadingIcon v-if="loading" :size="48" />
		<form v-else @submit.prevent="save">
			<fieldset>
				<legend>{{ t('fotobuch', 'Folder') }}</legend>
				<NcButton wide alignment="start" @click="chooseFolder">
					<template #icon>
						<BookIcon name="folder" />
					</template>
					{{ folderPath || t('fotobuch', 'Choose folder') }}
				</NcButton>
				<NcCheckboxRadioSwitch v-model="settings.recursive" type="switch">
					{{ t('fotobuch', 'Include subfolders') }}
				</NcCheckboxRadioSwitch>
			</fieldset>

			<NcTextField v-model="title" :label="t('fotobuch', 'Title')" maxlength="255" />

			<fieldset>
				<legend>{{ t('fotobuch', 'Order and layout') }}</legend>
				<div class="editor__grid">
					<label>
						{{ t('fotobuch', 'Sort by') }}
						<select v-model="settings.sort">
							<option value="takenAt">{{ t('fotobuch', 'Date taken') }}</option>
							<option value="name">{{ t('fotobuch', 'File name') }}</option>
							<option value="modified">{{ t('fotobuch', 'File date') }}</option>
						</select>
					</label>
					<label>
						{{ t('fotobuch', 'Direction') }}
						<select v-model="settings.direction">
							<option value="asc">{{ settings.sort === 'name' ? t('fotobuch', 'A to Z') : t('fotobuch', 'Oldest first') }}</option>
							<option value="desc">{{ settings.sort === 'name' ? t('fotobuch', 'Z to A') : t('fotobuch', 'Newest first') }}</option>
						</select>
					</label>
					<label>
						{{ t('fotobuch', 'Photos per page') }}
						<select v-model="settings.density">
							<option value="airy">{{ t('fotobuch', 'Airy (1)') }}</option>
							<option value="mixed">{{ t('fotobuch', 'Mixed (1 to 3)') }}</option>
							<option value="dense">{{ t('fotobuch', 'Dense (up to 4)') }}</option>
						</select>
					</label>
				</div>
				<p v-if="settings.sort === 'takenAt'">
					{{ t('fotobuch', 'Every month starts with a chapter page.') }}
				</p>
			</fieldset>

			<fieldset>
				<legend>{{ t('fotobuch', 'Show only') }}</legend>
				<div class="editor__grid">
					<label>
						{{ t('fotobuch', 'Taken from') }}
						<input
							type="date"
							:value="settings.filters.from ?? ''"
							:max="settings.filters.to ?? undefined"
							@change="settings.filters.from = dateOf($event)">
					</label>
					<label>
						{{ t('fotobuch', 'Taken until') }}
						<input
							type="date"
							:value="settings.filters.to ?? ''"
							:min="settings.filters.from ?? undefined"
							@change="settings.filters.to = dateOf($event)">
					</label>
					<label>
						{{ t('fotobuch', 'Format') }}
						<select v-model="settings.filters.orientation">
							<option :value="null">{{ t('fotobuch', 'All') }}</option>
							<option value="landscape">{{ t('fotobuch', 'Landscape') }}</option>
							<option value="portrait">{{ t('fotobuch', 'Portrait') }}</option>
						</select>
					</label>
				</div>
				<NcSelectTags
					v-model="settings.filters.tags"
					multiple
					:input-label="t('fotobuch', 'Tags (one of them is enough)')" />
				<PlacePicker
					v-if="folderId !== null"
					v-model:countries="settings.filters.countries"
					v-model:places="settings.filters.places"
					:folder-id="folderId"
					:recursive="settings.recursive" />
				<NcCheckboxRadioSwitch v-model="settings.filters.favorites" type="switch">
					{{ t('fotobuch', 'Favorites only') }}
				</NcCheckboxRadioSwitch>
			</fieldset>

			<fieldset>
				<legend>{{ t('fotobuch', 'Selection') }}</legend>
				<NcCheckboxRadioSwitch
					type="switch"
					:model-value="settings.sample !== null"
					@update:model-value="settings.sample = $event ? { count: DEFAULT_SAMPLE, seed: randomSeed() } : null">
					{{ t('fotobuch', 'Random selection') }}
				</NcCheckboxRadioSwitch>
				<template v-if="settings.sample">
					<div class="editor__grid">
						<label>
							{{ t('fotobuch', 'Number of photos') }}
							<input
								type="number"
								inputmode="numeric"
								min="1"
								:max="MAX_SAMPLE"
								:value="settings.sample.count"
								@change="setSampleCount">
						</label>
					</div>
					<p>{{ t('fotobuch', 'Spread over the days. Of photos taken in quick succession and of copies, only one is used.') }}</p>
					<p v-if="photos && photos.length < settings.sample.count">
						{{ t('fotobuch', 'There are not that many different photos here.') }}
					</p>
					<NcButton @click="settings.sample.seed = randomSeed()">
						<template #icon>
							<BookIcon name="shuffle" />
						</template>
						{{ t('fotobuch', 'Shuffle again') }}
					</NcButton>
				</template>
			</fieldset>

			<fieldset v-if="photos?.length">
				<legend>{{ t('fotobuch', 'Cover') }}</legend>
				<div class="editor__cover">
					<PhotoThumb :key="shownCover" :file-id="shownCover" :name="shownCoverName" />
					<div>
						<p>{{ coverFileId === null ? t('fotobuch', 'First photo') : t('fotobuch', 'Chosen photo') }}</p>
						<NcButton @click="choosingCover = true">
							{{ t('fotobuch', 'Choose cover') }}
						</NcButton>
						<NcButton v-if="coverFileId !== null" variant="tertiary" @click="coverFileId = null">
							{{ t('fotobuch', 'Use the first photo') }}
						</NcButton>
					</div>
				</div>
			</fieldset>

			<NcNoteCard v-if="photos?.length === 0" type="warning" :text="explainEmpty(settings)" />
			<NcNoteCard v-if="message" type="error" :text="message" />
			<footer>
				<output aria-live="polite">{{ summary }}</output>
				<NcButton variant="tertiary" @click="cancel">
					{{ t('fotobuch', 'Cancel') }}
				</NcButton>
				<NcButton type="submit" variant="primary" :disabled="folderId === null || !title.trim() || saving">
					{{ t('fotobuch', 'Save') }}
				</NcButton>
			</footer>
		</form>

		<NcDialog
			v-if="choosingCover"
			:name="t('fotobuch', 'Choose cover')"
			size="large"
			@closing="choosingCover = false">
			<div class="editor__choice">
				<button
					v-for="photo in photos"
					:key="photo.fileId"
					type="button"
					:aria-label="photo.name"
					:aria-pressed="photo.fileId === shownCover"
					@click="chooseCover(photo.fileId)">
					<PhotoThumb :file-id="photo.fileId" :name="photo.name" />
				</button>
			</div>
		</NcDialog>
	</div>
</template>

<script setup lang="ts">
import type { BookSettings, Photo } from '../types.ts'

import { getFilePickerBuilder } from '@nextcloud/dialogs'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelectTags from '@nextcloud/vue/components/NcSelectTags'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import BookIcon from './BookIcon.vue'
import PhotoThumb from './PhotoThumb.vue'
import PlacePicker from './PlacePicker.vue'
import { createBook, errorMessage, getBook, getPreviewList, getSummary, updateBook } from '../api.ts'
import { explainEmpty } from '../format.ts'
import { paginate } from '../layout/paginate.ts'
import { randomSeed } from '../random.ts'
import { open } from '../route.ts'

const props = defineProps<{
	/** null for a new book */
	id: number | null
}>()

const DEFAULT_SAMPLE = 100
/** Same limit as on the server */
const MAX_SAMPLE = 5000

const loading = ref(props.id !== null)
const saving = ref(false)
const message = ref('')
const choosingCover = ref(false)

const title = ref('')
/** Follow the folder name until the user types a title */
let suggestedTitle = ''
const folderId = ref<number | null>(null)
const folderPath = ref('')
const coverFileId = ref<number | null>(null)
const settings = ref<BookSettings>({
	recursive: true,
	sort: 'takenAt',
	direction: 'asc',
	density: 'mixed',
	filters: { from: null, to: null, favorites: false, tags: [], orientation: null, countries: [], places: [] },
	sample: null,
})

/** undefined while loading */
const photos = shallowRef<Photo[]>()
const shownCover = computed(() => coverFileId.value ?? photos.value?.[0]?.fileId ?? 0)
const shownCoverName = computed(() => photos.value?.find(({ fileId }) => fileId === shownCover.value)?.name ?? '')

const summary = computed(() => {
	if (folderId.value === null || message.value) {
		return ''
	}
	if (!photos.value) {
		return t('fotobuch', 'Counting photos …')
	}
	const pages = paginate({ title: title.value, photos: photos.value, coverFileId: null, settings: settings.value })
	return t('fotobuch', '{photos}, {pages}', {
		photos: n('fotobuch', '%n photo', '%n photos', photos.value.length),
		pages: n('fotobuch', '%n page', '%n pages', photos.value.length === 0 ? 0 : pages.length),
	})
})

let request = new AbortController()
let timer: number | undefined

/** Everything that changes the photo list, so not the density */
watch(() => {
	const { density, ...relevant } = settings.value
	return JSON.stringify([folderId.value, relevant])
}, () => {
	window.clearTimeout(timer)
	request.abort()
	message.value = ''
	photos.value = undefined
	timer = window.setTimeout(loadPhotos, 300)
})

async function loadPhotos() {
	if (folderId.value === null) {
		return
	}
	request = new AbortController()
	const { signal } = request
	try {
		const list = await getPreviewList(folderId.value, settings.value, signal)
		if (!signal.aborted) {
			photos.value = list
		}
	} catch (error) {
		if (!signal.aborted) {
			message.value = errorMessage(error)
		}
	}
}

async function chooseFolder() {
	const picker = getFilePickerBuilder(t('fotobuch', 'Choose folder'))
		.setMimeTypeFilter(['httpd/unix-directory'])
		.allowDirectories(true)
		.setMultiSelect(false)
		.setButtonFactory((nodes, path) => [{
			label: nodes.length > 0 || path !== '/'
				? t('fotobuch', 'Choose {folder}', { folder: nodes[0]?.displayname || path.split('/').pop()! }, { escape: false })
				: t('fotobuch', 'Choose all files'),
			variant: 'primary',
			callback: () => {},
		}])
		.startAt(folderPath.value || '/')
		.build()
	try {
		const [node] = await picker.pickNodes()
		if (!node?.fileid) {
			return
		}
		folderId.value = node.fileid
		folderPath.value = node.path
		coverFileId.value = null
		if (title.value === '' || title.value === suggestedTitle) {
			suggestedTitle = node.path === '/' ? '' : node.displayname
			title.value = suggestedTitle
		}
	} catch {
		// Closed without choosing
	}
}

/**
 * @param fileId The chosen photo
 */
function chooseCover(fileId: number) {
	coverFileId.value = fileId
	choosingCover.value = false
}

/**
 * @param event Change of a date field
 */
function dateOf(event: Event): string | null {
	return (event.target as HTMLInputElement).value || null
}

/**
 * @param event Change of the number field
 */
function setSampleCount(event: Event) {
	const input = event.target as HTMLInputElement
	const sample = settings.value.sample!
	sample.count = Math.min(Math.max(Math.round(input.valueAsNumber) || DEFAULT_SAMPLE, 1), MAX_SAMPLE)
	// Vue does not touch the field when the number stays the same
	input.value = String(sample.count)
}

function cancel() {
	open(props.id === null ? '' : `book/${props.id}`)
}

async function save() {
	if (folderId.value === null) {
		return
	}
	saving.value = true
	message.value = ''
	const input = { title: title.value, folderId: folderId.value, coverFileId: coverFileId.value, settings: settings.value }
	try {
		const book = props.id === null ? await createBook(input) : await updateBook(props.id, input)
		open(`book/${book.id}`)
	} catch (error) {
		message.value = errorMessage(error)
	} finally {
		saving.value = false
	}
}

onMounted(async () => {
	if (props.id === null) {
		return
	}
	try {
		const book = await getBook(props.id)
		title.value = book.title
		settings.value = book.settings
		coverFileId.value = book.coverFileId
		folderId.value = book.folderId
		folderPath.value = (await getSummary(props.id)).folderPath
	} catch (error) {
		message.value = errorMessage(error)
	} finally {
		loading.value = false
	}
})

onBeforeUnmount(() => {
	window.clearTimeout(timer)
	request.abort()
})
</script>

<style scoped>
.editor {
	max-width: 720px;
	margin: 0 auto;
	padding: 16px 16px 0;
}

form {
	display: flex;
	flex-direction: column;
	gap: 24px;
}

fieldset {
	display: flex;
	flex-direction: column;
	gap: 8px;
	min-width: 0;
}

legend {
	margin-bottom: 4px;
	font-weight: bold;
}

fieldset p {
	color: var(--color-text-maxcontrast);
}

.editor__grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr));
	gap: 8px 16px;
}

.editor__grid label {
	display: block;
}

.editor__grid select,
.editor__grid input {
	display: block;
	width: 100%;
	margin: 4px 0 0;
}

.editor__cover {
	display: flex;
	align-items: center;
	gap: 16px;
}

.editor__cover .thumb {
	flex: none;
	width: 120px;
	height: 120px;
	background: var(--color-background-dark);
}

.editor__choice {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
	gap: 8px;
	padding: 4px;
}

.editor__choice button {
	height: 110px;
	margin: 0;
	padding: 4px;
	border: 0;
	border-radius: var(--border-radius);
	background: var(--color-background-dark);
	cursor: pointer;
}

.editor__choice button[aria-pressed=true],
.editor__choice button:focus-visible {
	outline: 3px solid var(--color-primary-element);
}

/* The count stays in sight while the filters change */
footer {
	position: sticky;
	bottom: 0;
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
	padding: 12px 0;
	border-top: 1px solid var(--color-border);
	background: var(--color-main-background);
}

footer output {
	flex: 1;
	min-width: 160px;
	font-weight: bold;
}

@media (max-width: 500px) {
	footer {
		justify-content: flex-end;
	}

	footer output {
		flex-basis: 100%;
	}
}
</style>
