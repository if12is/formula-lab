import { contextBridge, ipcRenderer } from 'electron';
import { CHANNELS, EVENTS, IPC_PREFIX, type AppEvent, type Channel } from './channels';

/** The renderer's only door to the main process: named calls from CHANNELS, structured-clone arguments, JSON-safe answers. */
contextBridge.exposeInMainWorld('fl', {
  channels: CHANNELS,
  call: (channel: Channel, ...args: unknown[]): Promise<unknown> => {
    if (!(CHANNELS as readonly string[]).includes(channel)) {
      return Promise.reject(new Error(`unknown channel ${String(channel)}`));
    }
    return ipcRenderer.invoke(IPC_PREFIX + channel, ...args);
  },
  /** Listens to one of the main process's events (EVENTS only); returns the function that stops listening. */
  subscribe: (event: AppEvent, handler: () => void): (() => void) => {
    if (!(EVENTS as readonly string[]).includes(event)) {
      throw new Error(`unknown event ${String(event)}`);
    }
    const listener = (): void => handler();
    ipcRenderer.on(IPC_PREFIX + event, listener);
    return () => {
      ipcRenderer.removeListener(IPC_PREFIX + event, listener);
    };
  },
});
