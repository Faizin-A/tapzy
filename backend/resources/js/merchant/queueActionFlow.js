import { queueActionSuccessMessage } from './queueDisplay.js';

export function createQueueActions({ handlers, refresh, onPending, onIdle, onSuccess, onError }) {
    let inFlight = false;

    return {
        get inFlight() {
            return inFlight;
        },

        async run(queue, key) {
            if (inFlight) return { status: 'busy' };

            const handler = handlers[key];
            if (!handler || !queue) return { status: 'invalid' };

            inFlight = true;
            onPending?.(queue, key);

            try {
                await handler(queue.id);
                const message = queueActionSuccessMessage(key, queue);
                onSuccess?.(message);
                await refresh();
                return { status: 'success', message };
            } catch (error) {
                onError?.(error);
                return { status: 'error', error };
            } finally {
                inFlight = false;
                onIdle?.();
            }
        },
    };
}
