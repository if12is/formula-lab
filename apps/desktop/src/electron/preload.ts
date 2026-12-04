import { contextBridge, ipcRenderer } from 'electron';
import { CHANNELS, IPC_PREFIX, type Channel } from './channels';

/** The renderer's only door to the main process: named calls from CHANNELS, structured-clone arguments, JSON-safe answers. */
contextBridge.exposeInMainWorld('fl', {
  channels: CHANNELS,
  call: (channel: Channel, ...args: unknown[]): Promise<unknown> => {
    if (!(CHANNELS as readonly string[]).includes(channel)) {
      return Promise.reject(new Error(`unknown channel ${String(channel)}`));
    }
    return ipcRenderer.invoke(IPC_PREFIX + channel, ...args);
  },
});
