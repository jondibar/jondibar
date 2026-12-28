import { register } from '@nextcloud/l10n'
import { createApp } from 'vue'
import german from '../../l10n/de.json'
import Demo from './Demo.vue'

document.documentElement.dataset.locale = 'de_CH'
register('fotobuch', german.translations)
createApp(Demo).mount('#app')
