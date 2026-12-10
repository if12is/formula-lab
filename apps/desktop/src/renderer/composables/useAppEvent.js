import { onBeforeUnmount, onMounted } from 'vue';

/** Runs `handler` whenever the main process pushes `event` (preload `window.fl.subscribe`), for as long as the component lives. */
export function useAppEvent(event, handler) {
    let stop = null;
    onMounted(() => { stop = window.fl.subscribe(event, handler); });
    onBeforeUnmount(() => stop?.());
}
