/**
 * The ONLY calls the renderer may make, by name. The preload exposes `window.fl.call(name, ...args)` and the main process answers
 * exactly these (anything else is refused). One list, so the two sides cannot drift.
 */
export const CHANNELS = [
  'status', 'materials', 'formulas', 'formula', 'costReport', 'weighing',
  'createFormula', 'addDraftVersion', 'addPrice',
  'conflicts', 'resolve',
  /** user actions that open a file dialog in the main process */
  'updateStatus', 'updateCheck', 'updateStage', 'updateInstall',
  /** the user's one network permission (shared by updates and sync) and the server sync */
  'networkSet', 'syncStatus', 'syncNow',
  'pullFromFile', 'exportPushBatch', 'importPushResults', 'installLicense',
] as const;

export type Channel = (typeof CHANNELS)[number];

export const IPC_PREFIX = 'fl:';

/** Events the main process pushes to the renderer (the preload only lets these names through). */
export const EVENTS = ['syncChanged'] as const;

export type AppEvent = (typeof EVENTS)[number];
