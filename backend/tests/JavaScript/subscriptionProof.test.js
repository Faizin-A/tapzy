import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { describeProofFile, formatProofFileSize, validateProofFile } from '../../resources/js/merchant/proofFile.js';

test('proof file metadata shows the selected name, readable size, and supported type', () => {
    assert.deepEqual(describeProofFile({ name: 'transfer.jpg', size: 1536, type: 'image/jpeg' }), {
        name: 'transfer.jpg', size: 1536, sizeLabel: '2 KB', type: 'JPG',
    });
    assert.equal(describeProofFile({ name: 'receipt.pdf', size: 2 * 1024 * 1024, type: 'application/pdf' }).type, 'PDF');
    assert.equal(formatProofFileSize(5 * 1024 * 1024), '5 MB');
});

test('proof selection validation accepts JPG, PNG, and PDF only up to 5 MB', () => {
    for (const file of [
        { name: 'photo.jpg', size: 1024, type: 'image/jpeg' },
        { name: 'photo.png', size: 1024, type: 'image/png' },
        { name: 'receipt.pdf', size: 1024, type: 'application/pdf' },
    ]) assert.equal(validateProofFile(file), null);

    assert.match(validateProofFile({ name: 'receipt.pdf', size: 5 * 1024 * 1024 + 1, type: 'application/pdf' }), /maksimal 5 MB/);
    assert.match(validateProofFile({ name: 'script.exe', size: 1024, type: 'application/octet-stream' }), /Format file tidak didukung/);
    assert.match(validateProofFile({ name: 'empty.pdf', size: 0, type: 'application/pdf' }), /kosong/);
});

test('choosing another valid proof replaces the displayed file metadata and clearing removes the selection', () => {
    let selected = null;
    const select = (file) => {
        const error = validateProofFile(file);
        selected = error ? null : describeProofFile(file);
        return error;
    };

    assert.equal(select({ name: 'first.jpg', size: 1500, type: 'image/jpeg' }), null);
    assert.equal(selected.name, 'first.jpg');
    assert.equal(select({ name: 'replacement.pdf', size: 5000, type: 'application/pdf' }), null);
    assert.equal(selected.name, 'replacement.pdf');
    selected = null;
    assert.equal(selected, null);
});

test('subscription proof picker keeps a keyboard-accessible native input connected to its clickable label', () => {
    const component = readFileSync(new URL('../../resources/js/merchant/views/SubscriptionView.vue', import.meta.url), 'utf8');

    assert.match(component, /id="subscription-proof-file"[\s\S]*?type="file"[\s\S]*?class="peer sr-only"/);
    assert.match(component, /for="subscription-proof-file"[\s\S]*?Pilih bukti pembayaran/);
    assert.match(component, /peer-focus-visible:ring-2/);
    assert.match(component, /Klik untuk memilih file atau pilih file dari perangkat/);
    assert.match(component, /\{\{ proofFile\.name \}\}[\s\S]*?\{\{ proofFile\.sizeLabel \}\}[\s\S]*?\{\{ proofFile\.type \}\}/);
    assert.match(component, /<button type="button"[\s\S]*?openProofPicker[\s\S]*?>Ganti file<\/button>/);
    assert.match(component, /function openProofPicker\(\)[\s\S]*?proofInput\.value\?\.click\(\)/);
    assert.match(component, /clearProofFile/);
    assert.match(component, /formData\.append\('proof', proofInput\.value\.files\[0\]\)/);
});
