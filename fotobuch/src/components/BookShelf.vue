<template>
	<div class="shelf">
		<header>
			<h2>{{ t('fotobuch', 'My photo books') }}</h2>
			<NcButton v-if="books?.length" variant="primary" @click="open('new')">
				<template #icon>
					<BookIcon name="plus" />
				</template>
				{{ t('fotobuch', 'New book') }}
			</NcButton>
		</header>

		<NcNoteCard v-if="message" type="error" :text="message" />
		<NcLoadingIcon v-if="!books && !message" :size="48" />
		<NcEmptyContent
			v-else-if="books?.length === 0"
			:name="t('fotobuch', 'You have no books yet')"
			:description="t('fotobuch', 'Choose a folder with photos and leaf through it like a book.')">
			<template #action>
				<NcButton variant="primary" @click="open('new')">
					<template #icon>
						<BookIcon name="plus" />
					</template>
					{{ t('fotobuch', 'New book') }}
				</NcButton>
			</template>
		</NcEmptyContent>
		<ul v-else-if="books">
			<li v-for="book in books" :key="book.id">
				<a :href="`#book/${book.id}`" class="cover">
					<span class="cover__picture">
						<img
							v-if="details[book.id]?.coverFileId"
							:src="previewUrl(details[book.id].coverFileId!, 512)"
							alt=""
							loading="lazy"
							@error="($event.target as HTMLElement).hidden = true">
					</span>
					<strong>{{ book.title }}</strong>
				</a>
				<div class="info">
					<span>{{ details[book.id]?.text ?? '…' }}</span>
					<NcActions :aria-label="t('fotobuch', 'Actions for {title}', { title: book.title })">
						<NcActionButton @click="open(`edit/${book.id}`)">
							<template #icon>
								<BookIcon name="edit" class="menu-icon" />
							</template>
							{{ t('fotobuch', 'Edit') }}
						</NcActionButton>
						<NcActionButton close-after-click @click="deleting = book">
							<template #icon>
								<BookIcon name="delete" class="menu-icon" />
							</template>
							{{ t('fotobuch', 'Delete') }}
						</NcActionButton>
					</NcActions>
				</div>
			</li>
		</ul>

		<NcDialog
			v-if="deleting"
			:name="t('fotobuch', 'Delete book?')"
			:message="t('fotobuch', '“{title}” is removed from the shelf. Your photos stay where they are.', { title: deleting.title }, { escape: false })"
			:buttons="[
				{ label: t('fotobuch', 'Cancel'), callback: () => { deleting = null } },
				{ label: t('fotobuch', 'Delete book'), variant: 'error', callback: confirmDelete },
			]"
			@closing="deleting = null" />
	</div>
</template>

<script setup lang="ts">
import type { Book } from '../types.ts'

import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { onMounted, ref, shallowRef } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import BookIcon from './BookIcon.vue'
import { deleteBook, errorMessage, getBooks, getSummary, previewUrl } from '../api.ts'
import { open } from '../route.ts'

const books = shallowRef<Book[]>()
const details = ref<Record<number, { text: string, coverFileId: number | null }>>({})
const deleting = shallowRef<Book | null>(null)
const message = ref('')

/**
 * One after the other: each one looks at all photos of a folder
 *
 * @param list Books on the shelf
 */
async function loadDetails(list: Book[]) {
	for (const { id } of list) {
		try {
			const { photoCount, coverFileId } = await getSummary(id)
			details.value[id] = { text: n('fotobuch', '%n photo', '%n photos', photoCount), coverFileId }
		} catch (error) {
			details.value[id] = { text: errorMessage(error), coverFileId: null }
		}
	}
}

async function confirmDelete() {
	const book = deleting.value!
	message.value = ''
	deleting.value = null
	try {
		await deleteBook(book.id)
		books.value = books.value?.filter(({ id }) => id !== book.id)
	} catch (error) {
		message.value = errorMessage(error)
	}
}

onMounted(async () => {
	try {
		books.value = await getBooks()
		await loadDetails(books.value)
	} catch (error) {
		message.value = errorMessage(error)
	}
})
</script>

<style scoped>
.shelf {
	max-width: 1200px;
	margin: 0 auto;
	padding: 16px clamp(16px, 4vw, 40px) 40px;
}

header {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 8px 16px;
	margin-bottom: 24px;
}

h2 {
	margin: 0;
}

ul {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(min(100%, 150px), 1fr));
	gap: 28px 24px;
}

@media (min-width: 700px) {
	ul {
		grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
	}
}

/* Looks like the cover in the book view */
.cover {
	display: flex;
	flex-direction: column;
	aspect-ratio: 3 / 4;
	padding: 12% 12% 6%;
	border-radius: 2px 6px 6px 2px;
	background: linear-gradient(to right, #252c2a 0, #38413f 5%);
	box-shadow: 0 2px 8px rgb(0 0 0 / 30%);
	color: #fdfcf9;
	transition: transform .15s;
}

.cover:hover,
.cover:focus-visible {
	transform: translateY(-4px);
}

.cover:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: 2px;
}

.cover__picture {
	flex: 1;
	min-height: 0;
}

.cover__picture img {
	display: block;
	width: 100%;
	height: 100%;
	object-fit: contain;
}

.cover strong {
	display: -webkit-box;
	flex: none;
	padding-top: 8px;
	overflow: hidden;
	-webkit-box-orient: vertical;
	-webkit-line-clamp: 2;
	line-height: 1.25;
	text-align: center;
	overflow-wrap: anywhere;
}

.info {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	min-height: 44px;
	color: var(--color-text-maxcontrast);
	font-size: 14px;
	line-height: 1.3;
}

/* The menu reserves a square for the icon */
.menu-icon {
	flex: none;
	width: var(--default-clickable-area);
	height: 20px;
	margin: auto 0;
}

@media (prefers-reduced-motion: reduce) {
	.cover {
		transition: none;
	}
}
</style>
