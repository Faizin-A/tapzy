const TERMINAL_QUEUE_STATUSES = new Set(['completed', 'cancelled']);

export function isTerminalQueueStatus(status) {
    return TERMINAL_QUEUE_STATUSES.has(status);
}

export function canTakeAnotherQueue(status) {
    return isTerminalQueueStatus(status) || status === 'not_found';
}

export function isQueueRealtimeReady(socketStatus, channelSubscribed) {
    return socketStatus === 'connected' && channelSubscribed === true;
}
