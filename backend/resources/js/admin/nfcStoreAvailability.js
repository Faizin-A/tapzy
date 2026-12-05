export function canIssueNfcCardForStore(store) {
    return Boolean(store && store.is_active && !store.deleted_at);
}

export function nfcStoreAvailabilityLabel(store) {
    if (!canIssueNfcCardForStore(store)) return ' (nonaktif)';
    if (store.is_expired) return ' (expiry lewat — warning saja)';

    return '';
}
