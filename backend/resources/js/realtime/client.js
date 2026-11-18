import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { reactive, ref } from 'vue';

window.Pusher = Pusher;

function connectionStatus(state) {
    if (state === 'connected') return 'connected';
    if (state === 'connecting' || state === 'initialized' || state === 'reconnecting') {
        return 'connecting';
    }

    return 'disconnected';
}

/**
 * Create the shared Echo client for a single Vue application instance.
 * Channel authorization remains a backend responsibility; subscriptions are
 * reference-counted here so merchant views can share one Echo channel.
 */
export function createRealtimeClient() {
    const status = reactive({ value: 'disconnected' });
    let echo = null;
    let connection = null;
    let stateHandler = null;
    const subscriptions = new Map();

    function connect() {
        if (echo) return echo;

        const key = import.meta.env.VITE_REVERB_APP_KEY;

        if (!key) {
            status.value = 'disconnected';
            return null;
        }

        echo = new Echo({
            broadcaster: 'reverb',
            key,
            wsHost: import.meta.env.VITE_REVERB_HOST ?? window.location.hostname,
            wsPort: Number(import.meta.env.VITE_REVERB_PORT ?? 80),
            wssPort: Number(import.meta.env.VITE_REVERB_PORT ?? 443),
            forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
            enabledTransports: ['ws', 'wss'],
            authEndpoint: '/broadcasting/auth',
        });

        connection = echo.connector?.pusher?.connection;
        stateHandler = (states) => {
            status.value = connectionStatus(states.current);
            if (status.value !== 'connected') {
                subscriptions.forEach((subscription) => { subscription.active.value = false; });
            }
        };

        connection?.bind('state_change', stateHandler);
        status.value = connectionStatus(connection?.state ?? 'connecting');

        return echo;
    }

    function disconnect() {
        if (connection && stateHandler) {
            connection.unbind('state_change', stateHandler);
        }

        subscriptions.forEach((subscription) => echo?.leave(subscription.channelName));
        subscriptions.clear();
        echo?.disconnect();
        echo = null;
        connection = null;
        stateHandler = null;
        status.value = 'disconnected';
    }

    function subscribe(channelName, eventName, listener, privateChannel) {
        const client = connect();

        if (!client) {
            return { active: ref(false), unsubscribe() {} };
        }

        let subscription = subscriptions.get(channelName);
        if (!subscription) {
            const channel = privateChannel ? client.private(channelName) : client.channel(channelName);
            const listeners = new Set();
            const active = ref(false);

            channel
                .subscribed(() => { active.value = true; })
                .error(() => { active.value = false; })
                .listen(eventName, (payload) => listeners.forEach((callback) => callback(payload)));

            subscription = { channelName, channel, listeners, active };
            subscriptions.set(channelName, subscription);
        }

        subscription.listeners.add(listener);

        return {
            active: subscription.active,
            unsubscribe() {
                subscription.listeners.delete(listener);
                if (subscription.listeners.size === 0) {
                    echo?.leave(subscription.channelName);
                    subscriptions.delete(subscription.channelName);
                }
            },
        };
    }

    function subscribePrivate(channelName, eventName, listener) {
        return subscribe(channelName, eventName, listener, true);
    }

    function subscribePublic(channelName, eventName, listener) {
        return subscribe(channelName, eventName, listener, false);
    }

    return {
        status,
        connect,
        subscribePrivate,
        subscribePublic,
        disconnect,
        get echo() {
            return echo;
        },
    };
}
