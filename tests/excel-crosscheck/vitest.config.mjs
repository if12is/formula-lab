// Plain config (no imports): this folder has no node_modules of its own, so `vitest`, `decimal.js` and `@fl/engine`
// are aliased to the engine package, which already depends on them. Run via `pnpm test:crosscheck`.
import { fileURLToPath } from 'node:url';

const engine = fileURLToPath(new URL('../../packages/engine/', import.meta.url));

export default {
  resolve: {
    alias: [
      { find: /^@fl\/engine$/, replacement: `${engine}src/index.ts` },
      { find: /^decimal\.js$/, replacement: `${engine}node_modules/decimal.js/decimal.mjs` },
      { find: /^vitest$/, replacement: `${engine}node_modules/vitest/dist/index.js` },
    ],
  },
  test: {
    include: ['*.test.ts'],
    testTimeout: 240000,
  },
};
