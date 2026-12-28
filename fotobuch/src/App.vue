<template>
	<NcContent app-name="fotobuch">
		<NcAppContent>
			<NcEmptyContent v-if="loading" :name="t('fotobuch', 'Loading photos …')">
				<template #icon>
					<NcLoadingIcon />
				</template>
			</NcEmptyContent>
			<NcEmptyContent v-else-if="message" :name="message" />
			<BookView
				v-else
				:title="title"
				:pages="pages"
				:picture-url="pictureUrl" />
		</NcAppContent>
	</NcContent>
</template>

<script setup lang="ts">
import type { Book, BookPage, Photo } from './types.ts'

import axios, { isAxiosError } from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { onMounted, ref, shallowRef } from 'vue'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import BookView from './components/BookView.vue'
import { paginate } from './layout/paginate.ts'

const PAGE_PICTURE_SIZE = 1024

const loading = ref(true)
const message = ref('')
const title = ref('')
const pages = shallowRef<BookPage[]>([])

/**
 * Never the original file: browsers cannot show HEIC, and previews are smaller
 *
 * @param photo The photo
 */
function pictureUrl(photo: Photo): string {
	return generateUrl('/core/preview?fileId={fileId}&x={size}&y={size}&a=1&forceIcon=0', {
		fileId: photo.fileId,
		size: PAGE_PICTURE_SIZE,
	})
}

// Until the shelf comes in stage 3, open the newest book
onMounted(async () => {
	try {
		const { data: books } = await axios.get<Book[]>(generateUrl('/apps/fotobuch/api/books'))
		if (books.length === 0) {
			message.value = t('fotobuch', 'You have no books yet.')
			return
		}
		const { data: photos } = await axios.get<Photo[]>(generateUrl('/apps/fotobuch/api/books/{id}/photos', { id: books[0].id }))
		if (photos.length === 0) {
			message.value = t('fotobuch', 'No photos match this book.')
			return
		}
		title.value = books[0].title
		pages.value = paginate(books[0].title, photos)
	} catch (error) {
		message.value = isAxiosError(error) && error.response?.data?.error === 'folder'
			? t('fotobuch', 'The folder of this book no longer exists or is no longer shared with you.')
			: t('fotobuch', 'The photos could not be loaded.')
	} finally {
		loading.value = false
	}
})
</script>
