import test from 'node:test';
import assert from 'node:assert/strict';
import {matchPosCustomers, posCustomerPicker} from '../../resources/js/posCustomerPicker.js';

const options = [
    {value: '', label: 'Walk-in Customer', staff: false},
    {value: 'staff:7', label: 'Staff: Sameera — 077 123 4567', staff: true},
    {value: '12', label: 'Samira Customer — 0712345678', staff: false},
];

test('customer and staff search matches names and formatted phone numbers', () => {
    assert.deepEqual(matchPosCustomers(options, 'SAMEERA').map(item => item.value), ['staff:7']);
    assert.deepEqual(matchPosCustomers(options, '077-123-4567').map(item => item.value), ['staff:7']);
    assert.deepEqual(matchPosCustomers(options, '071 234 5678').map(item => item.value), ['12']);
    assert.equal(matchPosCustomers(options, 'missing').length, 0);
});

test('search filters the whole directory before limiting visible results', () => {
    const many = Array.from({length: 120}, (_, i) => ({value: String(i), label: `Customer ${i}`, staff: false}));
    assert.equal(matchPosCustomers(many, '').length, 80);
    assert.equal(matchPosCustomers(many, 'Customer 119')[0].value, '119');
});

function setup() {
    const picker = posCustomerPicker();
    picker.cart = {customerId: '', customerName: ''};
    picker.$refs = {select: {options: options.map(item => ({value: item.value, textContent: item.label, dataset: {kind: item.staff ? 'staff' : 'customer'}}))}, results: {querySelector() { return null; }}};
    picker.$nextTick = callback => callback();
    return picker;
}

test('choosing staff retains its purchaser ID and staff highlight while closing search', () => {
    const picker = setup();
    picker.show(); picker.query = 'sameera'; picker.chooseActive();
    assert.equal(picker.cart.customerId, 'staff:7');
    assert.equal(picker.staffSelected, true);
    assert.equal(picker.selectedLabel, options[1].label);
    assert.equal(picker.open, false);
});

test('keyboard selection can switch from staff to a customer or walk-in', () => {
    const picker = setup();
    picker.cart.customerId = 'staff:7'; picker.show(); picker.move(1); picker.move(1); picker.chooseActive();
    assert.equal(picker.cart.customerId, '12'); assert.equal(picker.staffSelected, false);
    picker.show(); picker.chooseActive(); assert.equal(picker.cart.customerId, '');
});

test('typing without choosing keeps the saved purchaser and new customers retain their label', () => {
    const picker = setup(); picker.cart.customerId = 'staff:7'; picker.show(); picker.query = 'unmatched'; picker.close();
    assert.equal(picker.cart.customerId, 'staff:7'); assert.equal(picker.selectedLabel, options[1].label);
    picker.cart.customerId = 'new'; picker.cart.customerName = 'New Customer'; assert.equal(picker.selectedLabel, 'New: New Customer');
});
