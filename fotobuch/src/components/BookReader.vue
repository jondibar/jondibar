<template>
	<NcEmptyContent v-if="message" :name="message" :description="hint">
		<template #icon>
			<BookIcon name="folder" />
		</template>
		<template #action>
			<div class="actions">
				<NcButton v-if="book" variant="primary" @click="open(`edit/${id}`)">
					{{ t('fotobuch', 'Edit book') }}
				</NcButton>
				<NcButton @click="open('')">
					{{ t('fotobuch', 'To the shelf') }}
				</NcButton>
			</div>
		</template>
	</NcEmptyContent>
	<NcEmptyContent v-else-if="pages.length === 0" :name="t('fotobuch', 'Loading photos …')">
		<template #icon>
			<NcLoadingIcon />
		</template>
	</NcEmptyContent>
	<BookView
		v-else
		:key="version"
		:title="book!.title"
		:pages="pages"
		:picture-url="previewUrl">
		<button
			type="button"
			:title="t('fotobuch', 'To the shelf')"
			:aria-label="t('fotobuch', 'To the shelf')"
			@click="open('')">
			<BookIcon name="back" />
		</button>
		<!-- One button for both, a third one has no room on a phone -->
		<NcActions v-if="book!.settings.sample" :aria-label="t('fotobuch', 'Actions for this book')">
			<template #icon>
				<BookIcon name="menu" />
			</template>
			<NcActionButton close-after-click :disabled="shuffling" @click="shuffle">
				<template #icon>
					<BookIcon name="shuffle" class="menu-icon" />
				</template>
				{{ t('fotobuch', 'Shuffle again') }}
			</NcActionButton>
			<NcActionButton @click="open(`edit/${id}`)">
				<template #icon>
					<BookIcon name="edit" class="menu-icon" />
				</template>
				{{ t('fotobuch', 'Edit book') }}
			</NcActionButton>
		</NcActions>
		<button
			v-else
			type="button"
			:title="t('fotobuch', 'Edit book')"
			:aria-label="t('fotobuch', 'Edit book')"
			@click="open(`edit/${id}`)">
			<BookIcon name="edit" />
		</button>
	</BookView>
</template>

<script setup lang="ts">
import type { Book, BookPage } from '../types.ts'

import { showError } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { onMounted, ref, shallowRef } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import BookIcon from './BookIcon.vue'
import BookView from './BookView.vue'
import { errorMessage, getBook, getPhotos, previewUrl, updateBook } from '../api.ts'
import { explainEmpty } from '../format.ts'
import { paginate } from '../layout/paginate.ts'
import { randomSeed } from '../random.ts'
import { open } from '../route.ts'

const props = defineProps<{ id: number }>()

const message = ref('')
const hint = ref('')
const book = shallowRef<Book>()
const pages = shallowRef<BookPage[]>([])

/** Counts up with every new selection, because the book takes its pages only once */
const version = ref(0)
const shuffling = ref(false)

async function shuffle() {
	const { title, folderId, coverFileId, settings } = book.value!
	shuffling.value = true
	try {
		const shuffled = await updateBook(props.id, {
			title,
			folderId,
			coverFileId,
			settings: { ...settings, sample: { ...settings.sample!, seed: randomSeed() } },
		})
		const photos = await getPhotos(props.id)
		book.value = shuffled
		pages.value = paginate({ ...shuffled, photos })
		version.value++
	} catch (error) {
		showError(errorMessage(error))
	} finally {
		shuffling.value = false
	}
}

onMounted(async () => {
	try {
		book.value = await getBook(props.id)
		const photos = await getPhotos(props.id)
		if (photos.length === 0) {
			message.value = t('fotobuch', '“{title}” is empty', { title: book.value.title }, { escape: false })
			hint.value = explainEmpty(book.value.settings)
			return
		}
		pages.value = paginate({ ...book.value, photos })
	} catch (error) {
		message.value = errorMessage(error)
	}
})
</script>

<style scoped>
.actions {
	display: flex;
	flex-wrap: wrap;
	justify-content: center;
	gap: 8px;
}

/* The menu reserves a square for the icon */
.menu-icon {
	flex: none;
	width: var(--default-clickable-area);
	height: 20px;
	margin: auto 0;
}
</style>
