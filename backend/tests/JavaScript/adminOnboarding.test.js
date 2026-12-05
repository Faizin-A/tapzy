import assert from 'node:assert/strict';
import test from 'node:test';
import { canIssueNfcCardForStore, nfcStoreAvailabilityLabel } from '../../resources/js/admin/nfcStoreAvailability.js';
import { emptyStoreForm } from '../../resources/js/admin/storeForm.js';

test('new Store form requires Super Admin to choose an expiry date', () => {
    const form = emptyStoreForm();

    assert.equal(form.expires_at, '');
});

test('an expired but active Store remains selectable for NFC; inactive or deleted Stores do not', () => {
    const expiredActiveStore = { id: 1, is_active: true, is_expired: true };
    const inactiveStore = { id: 2, is_active: false, is_expired: false };
    const expiredInactiveStore = { id: 3, is_active: false, is_expired: true };
    const softDeletedStore = { id: 4, is_active: true, is_expired: true, deleted_at: '2026-01-01T00:00:00Z' };

    assert.equal(canIssueNfcCardForStore(expiredActiveStore), true);
    assert.equal(nfcStoreAvailabilityLabel(expiredActiveStore), ' (expiry lewat — warning saja)');
    assert.equal(canIssueNfcCardForStore(inactiveStore), false);
    assert.equal(canIssueNfcCardForStore(expiredInactiveStore), false);
    assert.equal(canIssueNfcCardForStore(softDeletedStore), false);
});
