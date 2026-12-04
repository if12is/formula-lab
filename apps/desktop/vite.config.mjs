import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import kit from 'taif-kit/vite';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = dirname(fileURLToPath(import.meta.url));

// The renderer is a static bundle loaded from disk (file://): relative base, no dev server, nothing fetched at runtime.
export default defineConfig({
  root: join(root, 'src/renderer'),
  base: './',
  plugins: [tailwindcss(), vue(), kit({ iconDirs: [join(root, 'src/renderer')] })],
  build: { outDir: join(root, 'dist/renderer'), emptyOutDir: true, chunkSizeWarningLimit: 1500 },
});
