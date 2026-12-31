import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

export default defineConfig({
	plugins: [react()],
	define: {
		'process.env.NODE_ENV': JSON.stringify('production'),
	},
	build: {
		outDir: path.resolve(__dirname, 'assets/admin'),
		emptyOutDir: false,
		cssCodeSplit: false,
		minify: 'esbuild',
		lib: {
			entry: path.resolve(__dirname, 'src/radix/main.tsx'),
			name: 'InsightWebRadix',
			formats: ['iife'],
			fileName: () => 'insightweb-radix.js',
		},
		rollupOptions: {
			external: ['react', 'react-dom', 'react-dom/client', 'react/jsx-runtime'],
			output: {
				globals: {
					react: 'React',
					'react-dom': 'ReactDOM',
					'react-dom/client': 'ReactDOM',
					'react/jsx-runtime': 'ReactJSXRuntime',
				},
				assetFileNames: (assetInfo) => {
					if (assetInfo.name && assetInfo.name.endsWith('.css')) {
						return 'insightweb-radix.css';
					}
					return 'insightweb-radix-[name][extname]';
				},
			},
		},
	},
});
