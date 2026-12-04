/**
 * A tiny Electron app that proves T-04 inside Electron: it computes the corpus in the MAIN process (Node/V8), the optimizer's
 * hand case 2 (HiGHS WASM) in the main process, and loads determinism.html to compute the corpus again inside a RENDERER (Chromium, no Node).
 * It prints one line `DETERMINISM_REPORT {json}` and exits. Used by tests/electron/determinism.electron.spec.ts; never shipped.
 */
import { app, BrowserWindow } from 'electron';
import { join } from 'node:path';
import { optimize } from '@fl/optimizer';
import { case2 } from '../../../../packages/optimizer/src/test-fixtures';
import { collect } from './collect';

app.whenReady().then(async () => {
  const main = collect();
  const optimizer = await optimize(case2());

  const win = new BrowserWindow({ show: false, webPreferences: { sandbox: true, contextIsolation: true, nodeIntegration: false } });
  await win.loadFile(join(__dirname, 'determinism.html'));
  const renderer = (await win.webContents.executeJavaScript('window.__DETERMINISM__')) as unknown;

  const report = {
    electron: process.versions.electron,
    chrome: process.versions.chrome,
    v8: process.versions.v8,
    node: process.versions.node,
    main,
    renderer,
    optimizer: { outputHash: optimizer.outputHash, status: optimizer.status, costPerKg: optimizer.costPerKg, formula: optimizer.formula },
  };
  process.stdout.write(`DETERMINISM_REPORT ${JSON.stringify(report)}\n`);
  app.exit(0);
}).catch((error: unknown) => {
  console.error(error);
  app.exit(1);
});
