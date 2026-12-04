import { defineConfig } from 'vite';
import { resolve } from 'path';

export default defineConfig({
  base: '/build/',
  publicDir: false,
  build: {
    manifest: 'manifest.json',
    outDir: resolve(__dirname, 'public/build'),
    emptyOutDir: true,
    rollupOptions: {
      input: {
        app: resolve(__dirname, 'resources/js/app.js'),
        style: resolve(__dirname, 'resources/scss/app.scss'),
        scoring: resolve(__dirname, 'resources/js/scoring.js'),
        summernote: resolve(__dirname, 'resources/js/summernote-init.js'),
        filters: resolve(__dirname, 'resources/js/filters.js'),
        datatable: resolve(__dirname, 'resources/js/data-table.js'),
      },
    },
  },
  server: {
    host: '127.0.0.1',
    port: 5173,
    strictPort: true,
    cors: true,
  },
});
