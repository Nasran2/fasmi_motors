import test from 'node:test';
import assert from 'node:assert/strict';
import {advanceAccountDebit} from '../../resources/js/staffAdvanceAccount.js';

const sample = {gross: 6500, net: 4500, paymentDate: '2026-12-10', ruleStart: '2026-12-10'};

test('full is the default on December 10 and future dates', () => {
    assert.deepEqual(advanceAccountDebit(sample), {eligible: true, mode: 'full', cents: 650000});
    assert.equal(advanceAccountDebit({...sample, paymentDate: '2027-01-01'}).cents, 650000);
});

test('the net choice uses only the payment given after dues', () => {
    assert.deepEqual(advanceAccountDebit({...sample, mode: 'net'}), {eligible: true, mode: 'net', cents: 450000});
});

test('earlier and missing payment dates use legacy net treatment', () => {
    for (const paymentDate of ['2026-12-09', '2025-01-01', '']) {
        assert.deepEqual(advanceAccountDebit({...sample, paymentDate}), {eligible: false, mode: 'net', cents: 450000});
    }
});

test('an older record remains protected when its edited payment date changes', () => {
    assert.deepEqual(advanceAccountDebit({...sample, originalDate: '2026-12-09'}), {eligible: false, mode: 'net', cents: 450000});
});

test('full recovery of dues leaves a zero net debit only when that option is selected', () => {
    assert.equal(advanceAccountDebit({...sample, net: 0}).cents, 650000);
    assert.equal(advanceAccountDebit({...sample, net: 0, mode: 'net'}).cents, 0);
});
