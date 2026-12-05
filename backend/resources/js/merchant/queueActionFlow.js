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
                const data = await handler(queue.id);
                const resolvedQueue = data?.formatted_number ? data : queue;
                const message = queueActionSuccessMessage(key, resolvedQueue);
                onSuccess?.(message, data, key, queue);
                await refresh();
                return { status: 'success', message, data };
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
