import { defineConfig } from 'vite';
import { fileURLToPath } from 'node:url';
export default defineConfig({
    build: {
        outDir: 'packages/forum-core/resources/editor/build',
        emptyOutDir: true,
        license: { fileName: 'LICENSES.txt' },
        lib: {
            entry: fileURLToPath(new URL('./packages/forum-core/resources/editor/editor.js', import.meta.url)),
            formats: ['es'], fileName: () => 'editor.js', cssFileName: 'editor',
        },
    },
});
