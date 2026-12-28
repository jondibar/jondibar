import { fileURLToPath } from 'node:url'
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'

/** Standalone page with the book view only, to try page turning on real phones */
export default defineConfig({
	root: fileURLToPath(new URL('.', import.meta.url)),
	base: './',
	plugins: [vue()],
	define: { appName: '"fotobuch"', appVersion: '"demo"' },
	build: {
		outDir: 'dist',
		emptyOutDir: true,
		modulePreload: false,
		rollupOptions: { output: { entryFileNames: 'demo.js', assetFileNames: 'demo[extname]' } },
	},
})
