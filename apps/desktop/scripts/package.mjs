#!/usr/bin/env node
/**
 * `pnpm --filter @fl/desktop package [--win|--linux|--mac] [dir]`: build -> stage -> electron-builder (never publishes: CI uploads the files).
 * electron-builder follows the package manager that started it; under pnpm it would walk the whole workspace for dependencies. The app is
 * staged in stage/ with a single dependency (highs), so the manager hint is removed for the electron-builder child only.
 */
import { spawnSync } from 'node:child_process';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const run = (command, args, env = process.env) => {
  const result = spawnSync(command, args, { cwd: root, stdio: 'inherit', env, shell: process.platform === 'win32' });
  if (result.status !== 0) {
    process.exit(result.status ?? 1);
  }
};

run(process.execPath, ['scripts/build.mjs']);
run(process.execPath, ['scripts/stage-app.mjs']);
const env = { ...process.env };
delete env.npm_config_user_agent;
delete env.npm_execpath;
run('npx', ['--no-install', 'electron-builder', '--config', 'electron-builder.yml', '--publish', 'never', ...process.argv.slice(2)], env);
