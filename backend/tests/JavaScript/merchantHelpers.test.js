import assert from 'node:assert/strict';
import test from 'node:test';
import { toProfilePayload } from '../../resources/js/merchant/profilePayload.js';
import { createQueueActions } from '../../resources/js/merchant/queueActionFlow.js';
import { queueActionSuccessMessage, queueActions, formatCurrency, queueStatusLabel } from '../../resources/js/merchant/queueDisplay.js';
import { merchantRealtimeStatus } from '../../resources/js/merchant/realtimeStatus.js';
import { normalizeWhatsAppNumber, whatsappUrl } from '../../resources/js/merchant/whatsapp.js';
import { canTakeAnotherQueue, isQueueRealtimeReady, isTerminalQueueStatus } from '../../resources/js/customer/queueState.js';

test('WhatsApp normalizes Indonesian local and international mobile numbers', () => {
    assert.equal(normalizeWhatsAppNumber('081234567890'), '6281234567890');
    assert.equal(normalizeWhatsAppNumber('6281234567890'), '6281234567890');
    assert.equal(normalizeWhatsAppNumber('+62 (812) 3456-7890'), '6281234567890');
    assert.equal(normalizeWhatsAppNumber('0812 3456 7890'), '6281234567890');
});

test('WhatsApp does not guess ambiguous or invalid numbers', () => {
    assert.equal(normalizeWhatsAppNumber(null), null);
    assert.equal(normalizeWhatsAppNumber(''), null);
    assert.equal(normalizeWhatsAppNumber('12345'), null);
    assert.equal(normalizeWhatsAppNumber('021123456'), null);
    assert.equal(whatsappUrl('', 'Pesan'), null);
});

test('WhatsApp URL encodes the editable message and preserves explicit foreign country codes', () => {
    const message = 'Halo merchant & pelanggan';
    assert.equal(normalizeWhatsAppNumber('+1 (415) 555-2671'), '14155552671');
    assert.equal(whatsappUrl('081234567890', message), `https://wa.me/6281234567890?text=${encodeURIComponent(message)}`);
});

test('profile payload only contains editable fields and nulls empty optional fields', () => {
    const payload = toProfilePayload({
        name: 'TAPZY', description: '', phone: '', address: '', google_maps_url: '',
        avg_service_time: 10, queue_prefix: 'A', ordering_mode: 'queue_and_order',
        slug: 'must-not-be-sent', is_operational: true, store_id: 99,
    });

    assert.deepEqual(payload, {
        name: 'TAPZY', description: null, phone: null, address: null, google_maps_url: null,
        avg_service_time: 10, queue_prefix: 'A', ordering_mode: 'queue_and_order',
    });
});

test('merchant fallback remains active until the channel subscription succeeds', () => {
    assert.equal(merchantRealtimeStatus('connected', false), 'connecting');
    assert.equal(merchantRealtimeStatus('connected', true), 'connected');
    assert.equal(merchantRealtimeStatus('disconnected', false), 'disconnected');
});

test('completed and cancelled queues allow a new ticket while active and skipped statuses block it', () => {
    for (const status of ['waiting', 'called', 'in_service', 'skipped']) {
        assert.equal(canTakeAnotherQueue(status), false, `${status} must keep the existing queue lock`);
        assert.equal(isTerminalQueueStatus(status), false);
    }

    assert.equal(canTakeAnotherQueue('completed'), true);
    assert.equal(canTakeAnotherQueue('cancelled'), true);
    assert.equal(canTakeAnotherQueue('not_found'), true);
    assert.equal(canTakeAnotherQueue(undefined), false);
});

test('customer realtime is ready only after both socket and channel subscription succeed', () => {
    assert.equal(isQueueRealtimeReady('connected', false), false);
    assert.equal(isQueueRealtimeReady('connecting', true), false);
    assert.equal(isQueueRealtimeReady('connected', true), true);
});

test('queue actions never expose transitions rejected by the backend', () => {
    assert.deepEqual(queueActions('waiting').map((action) => action.key), ['call', 'cancel']);
    assert.deepEqual(queueActions('skipped').map((action) => action.key), ['call']);
    assert.deepEqual(queueActions('called').map((action) => action.key), ['start', 'skip', 'cancel']);
    assert.deepEqual(queueActions('in_service').map((action) => action.key), ['complete']);
    assert.deepEqual(queueActions('completed'), []);
    assert.deepEqual(queueActions('cancelled'), []);
    assert.deepEqual(queueActions(undefined), []);
});

test('queue display formats status labels and Indonesian rupiah values', () => {
    assert.equal(queueStatusLabel('in_service'), 'Sedang dilayani');
    assert.equal(queueStatusLabel('cancelled'), 'Dibatalkan');
    assert.equal(queueStatusLabel('unknown'), 'unknown');
    assert.equal(formatCurrency('5000.00'), 'Rp 5.000');
    assert.equal(formatCurrency(20000), 'Rp 20.000');
    assert.equal(formatCurrency(null), 'Rp 0');
    assert.equal(formatCurrency('not-a-number'), 'Rp 0');
});

test('queue action flow runs start, skip, and cancel against the selected queue and refreshes', async () => {
    const messages = {
        start: 'Antrean A-002 mulai dilayani.',
        skip: 'Antrean A-002 dilewati.',
        cancel: 'Antrean A-002 dibatalkan.',
    };

    for (const [key, message] of Object.entries(messages)) {
        const calls = [];
        const flow = createQueueActions({
            handlers: { [key]: async (id) => calls.push([key, id]) },
            refresh: async () => calls.push(['refresh']),
        });

        const result = await flow.run({ id: 2, formatted_number: 'A-002' }, key);

        assert.equal(result.status, 'success');
        assert.equal(result.message, message);
        assert.deepEqual(calls, [[key, 2], ['refresh']]);
    }
});

test('queue action flow refuses repeated clicks while a request is in flight', async () => {
    let release;
    const gate = new Promise((resolve) => { release = resolve; });
    let actionCalls = 0;
    let refreshes = 0;
    const flow = createQueueActions({
        handlers: { start: async () => { actionCalls++; await gate; } },
        refresh: async () => { refreshes++; },
    });

    const first = flow.run({ id: 2, formatted_number: 'A-002' }, 'start');
    const second = await flow.run({ id: 2, formatted_number: 'A-002' }, 'start');
    release();

    assert.equal(second.status, 'busy');
    assert.equal((await first).status, 'success');
    assert.equal(actionCalls, 1);
    assert.equal(refreshes, 1);
});

test('queue action flow reports failures without faking success or refreshing', async () => {
    const failure = new Error('backoffice rejected');
    const events = [];
    let refreshCalls = 0;
    const flow = createQueueActions({
        handlers: { skip: async () => { throw failure; } },
        refresh: async () => { refreshCalls++; },
        onPending: () => events.push('pending'),
        onIdle: () => events.push('idle'),
        onSuccess: () => events.push('success'),
        onError: (error) => events.push(error),
    });

    const result = await flow.run({ id: 2, formatted_number: 'A-002' }, 'skip');

    assert.equal(result.status, 'error');
    assert.equal(result.error, failure);
    assert.equal(refreshCalls, 0);
    assert.deepEqual(events, ['pending', failure, 'idle']);
});

test('queue action success messages cover every merchant transition', () => {
    const queue = { formatted_number: 'A-002' };
    assert.equal(queueActionSuccessMessage('call', queue), 'Antrean A-002 berhasil dipanggil.');
    assert.equal(queueActionSuccessMessage('start', queue), 'Antrean A-002 mulai dilayani.');
    assert.equal(queueActionSuccessMessage('skip', queue), 'Antrean A-002 dilewati.');
    assert.equal(queueActionSuccessMessage('cancel', queue), 'Antrean A-002 dibatalkan.');
    assert.equal(queueActionSuccessMessage('complete', queue), 'Antrean A-002 selesai.');
    assert.equal(queueActionSuccessMessage('next', queue), 'Antrean berikutnya berhasil dipanggil.');
});
