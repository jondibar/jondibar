<template>
	<NcContent app-name="fotobuch">
		<NcAppContent>
			<BookReader v-if="route.view === 'book'" :id="route.id" :key="route.id" />
			<BookEditor v-else-if="route.view === 'edit'" :id="route.id" :key="route.id" />
			<BookEditor v-else-if="route.view === 'new'" :id="null" />
			<BookShelf v-else />
		</NcAppContent>
	</NcContent>
</template>

<script setup lang="ts">
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcContent from '@nextcloud/vue/components/NcContent'
import BookEditor from './components/BookEditor.vue'
import BookReader from './components/BookReader.vue'
import BookShelf from './components/BookShelf.vue'
import { route } from './route.ts'
</script>
