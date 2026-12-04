declare module '*.txt' {
  const text: string;
  export default text;
}

/** Baked in by scripts/build.mjs from package.json. */
declare const __APP_VERSION__: string;
