import { createAppConfig } from '@nextcloud/vite-config'

export default createAppConfig({
	main: 'src/main.ts',
}, {
	inlineCSS: false,
	// The page-flip library is MIT licensed, keep all notices next to the bundle
	thirdPartyLicense: 'js/vendor.LICENSE.txt',
})
