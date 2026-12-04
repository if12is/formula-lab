import { toast } from '@kit';
import { useT } from './useT';

/**
 * The renderer's only door to data: named calls to the main process (preload `window.fl.call`). Every failure becomes a toast with
 * the translated message of its code, and rethrows so the caller can stop.
 */
export function useApi() {
    const { errorText } = useT();

    const call = async (channel, ...args) => {
        try {
            return await window.fl.call(channel, ...args);
        } catch (error) {
            toast.error(errorText(error));
            throw error;
        }
    };

    return { call };
}
