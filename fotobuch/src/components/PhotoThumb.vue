<template>
	<span v-if="failed" class="thumb thumb--missing">{{ t('fotobuch', 'No preview for {name}', { name }, { escape: false }) }}</span>
	<img
		v-else
		class="thumb"
		:src="previewUrl(fileId, 256)"
		alt=""
		loading="lazy"
		@error="failed = true">
</template>

<script setup lang="ts">
import { translate as t } from '@nextcloud/l10n'
import { ref } from 'vue'
import { previewUrl } from '../api.ts'

defineProps<{
	fileId: number
	name: string
}>()

const failed = ref(false)
</script>

<style scoped>
.thumb {
	display: block;
	width: 100%;
	height: 100%;
	object-fit: contain;
}

.thumb--missing {
	overflow: hidden;
	padding: 4px;
	font-size: 12px;
	font-weight: normal;
	line-height: 1.3;
	overflow-wrap: anywhere;
}
</style>
