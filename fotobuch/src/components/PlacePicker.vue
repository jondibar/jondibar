<template>
	<div class="picker">
		<NcButton wide alignment="start" @click="openDialog">
			<template #icon>
				<BookIcon name="place" />
			</template>
			{{ chosen || t('fotobuch', 'All places') }}
		</NcButton>

		<NcDialog v-if="isOpen" :name="t('fotobuch', 'Choose places')" @closing="isOpen = false">
			<div class="picker__content">
				<NcNoteCard v-if="message" type="error" :text="message" />
				<NcLoadingIcon v-else-if="!list" :size="48" />
				<NcNoteCard
					v-else-if="groups.length === 0"
					type="info"
					:text="t('fotobuch', 'No photo in this folder says where it was taken.')" />
				<template v-else>
					<NcTextField v-if="list.places.length > 12" v-model="search" :label="t('fotobuch', 'Search')" />
					<section v-for="{ country, name, count, places: towns } in shownGroups" :key="country">
						<NcCheckboxRadioSwitch
							:model-value="countries.includes(country)"
							@update:model-value="countries = toggled(countries, country)">
							<strong>{{ name }}</strong> ({{ count }})
						</NcCheckboxRadioSwitch>
						<div class="picker__towns">
							<NcCheckboxRadioSwitch
								v-for="town in towns"
								:key="town.id"
								:model-value="countries.includes(country) || places.includes(town.id)"
								:disabled="countries.includes(country)"
								@update:model-value="places = toggled(places, town.id)">
								{{ town.name }} ({{ town.count }})
							</NcCheckboxRadioSwitch>
						</div>
					</section>
					<p v-if="list.without > 0">
						{{ n('fotobuch', '%n photo has no place.', '%n photos have no place.', list.without) }}
					</p>
					<p>{{ t('fotobuch', 'Photos without a position get the place of the closest photo of the same day.') }}</p>
					<p>{{ t('fotobuch', 'Places: {source}', { source: 'GeoNames, CC BY 4.0' }) }}</p>
				</template>
			</div>
			<template #actions>
				<NcButton v-if="countries.length + places.length > 0" variant="tertiary" @click="reset">
					{{ t('fotobuch', 'All places') }}
				</NcButton>
				<NcButton variant="primary" @click="isOpen = false">
					{{ t('fotobuch', 'Done') }}
				</NcButton>
			</template>
		</NcDialog>
	</div>
</template>

<script setup lang="ts">
import type { PlaceList } from '../types.ts'

import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { computed, onMounted, ref, shallowRef, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import BookIcon from './BookIcon.vue'
import { errorMessage, getPlaces } from '../api.ts'
import { formatCountry } from '../format.ts'

const props = defineProps<{
	folderId: number
	recursive: boolean
}>()

const countries = defineModel<string[]>('countries', { required: true })
const places = defineModel<number[]>('places', { required: true })

const isOpen = ref(false)
const message = ref('')
const search = ref('')
const list = shallowRef<PlaceList>()
let latest = 0

interface Group {
	country: string
	name: string
	count: number
	places: PlaceList['places']
}

/** Countries with their towns. What is chosen stays listed even without photos, so that it can be removed. */
const groups = computed<Group[]>(() => {
	const all = [...list.value?.places ?? []]
	for (const id of places.value) {
		if (!all.some((place) => place.id === id)) {
			all.push({ id, name: t('fotobuch', 'Place without photos'), country: '', count: 0 })
		}
	}
	const codes = new Set([...all.map(({ country }) => country), ...countries.value])
	return [...codes].map((country) => {
		const towns = all.filter((place) => place.country === country)
		return {
			country,
			name: country ? formatCountry(country) : t('fotobuch', 'Others'),
			count: towns.reduce((sum, { count }) => sum + count, 0),
			places: towns,
		}
	}).sort((a, b) => b.count - a.count || a.name.localeCompare(b.name))
})

const shownGroups = computed(() => {
	const term = search.value.trim().toLocaleLowerCase()
	const matches = (name: string) => name.toLocaleLowerCase().includes(term)
	return groups.value
		.map((group) => matches(group.name) ? group : { ...group, places: group.places.filter(({ name }) => matches(name)) })
		.filter((group) => group.places.length > 0 || matches(group.name))
})

const chosen = computed(() => [
	...countries.value.map(formatCountry),
	...groups.value
		.filter(({ country }) => !countries.value.includes(country))
		.flatMap((group) => group.places)
		.filter(({ id }) => places.value.includes(id))
		.map(({ name }) => name),
].join(', '))

/**
 * @param values Chosen values
 * @param value Added, or removed if it is there already
 */
function toggled<T>(values: T[], value: T): T[] {
	return values.includes(value) ? values.filter((other) => other !== value) : [...values, value]
}

function reset() {
	countries.value = []
	places.value = []
}

async function load() {
	const request = ++latest
	message.value = ''
	list.value = undefined
	try {
		const result = await getPlaces(props.folderId, props.recursive)
		if (request === latest) {
			list.value = result
		}
	} catch (error) {
		if (request === latest) {
			message.value = errorMessage(error)
		}
	}
}

function openDialog() {
	isOpen.value = true
	search.value = ''
	if (!list.value) {
		load()
	}
}

/** The names of chosen towns are only known with the list, otherwise it can wait until it is opened */
function loadIfNeeded() {
	if (places.value.length > 0) {
		load()
	}
}

watch(() => [props.folderId, props.recursive], () => {
	latest++
	list.value = undefined
	loadIfNeeded()
})
onMounted(loadIfNeeded)
</script>

<style scoped>
.picker__content {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 4px 4px 12px;
}

.picker__towns {
	padding-inline-start: 28px;
}

.picker__content p {
	color: var(--color-text-maxcontrast);
	font-size: 14px;
}
</style>
