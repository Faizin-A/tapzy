export function merchantRealtimeStatus(socketStatus, subscriptionActive) {
    if (socketStatus === 'connected') return subscriptionActive ? 'connected' : 'connecting';
    return socketStatus ?? 'disconnected';
}
