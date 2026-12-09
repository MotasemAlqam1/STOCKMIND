'use strict';

const assert = require('node:assert/strict');
const { runOperations } = require('./stockmind-operations-newman.cjs');

const mode = process.argv[2];
const suites = { orders: 'Purchase_Orders', shipments: 'Shipments' };

function order(number, status, ordered, accepted, unitCost) {
    return { number, status, lines: [{ ordered_quantity: ordered, received_quantity: accepted, unit_cost: unitCost }] };
}

function shipment(number, status, received, rejected, allocated) {
    return { number, status, items: [[received, rejected, allocated]] };
}

function verifyState(before, after, desktopMode, fixture) {
    assert.deepEqual(after.protected, before.protected, 'Historical procurement, inventory, ledger or assignment rows changed.');
    if (mode === 'orders') {
        assert.deepEqual(after.orders, [
            order('HTTP-ORDER', 'cancelled', 11, 0, '19.450'),
            order('HTTP-REJECT', 'rejected', 2, 0, '27.125'),
        ]);
        assert.deepEqual([after.shipments, after.balances, after.movements], [[], [], []]);
        console.log('Verified frozen order price, final lifecycle states and zero stock changes.');
        return;
    }
    assert.deepEqual(after.orders, [
        order('HTTP-MAIN', 'received', 10, 10, '19.450'),
        order('HTTP-ROLLBACK', 'ordered', 5, 0, '19.450'),
    ]);
    assert.deepEqual(after.shipments, [
        shipment('HTTP-RECEIPT-A', 'confirmed', 6, 2, 4),
        shipment('HTTP-RESERVATION', 'cancelled', 4, 0, 0),
        shipment('HTTP-REPLACEMENT', 'confirmed', 6, 0, 6),
        shipment('HTTP-FAILED-POST', 'draft', 5, 0, 5),
    ]);
    const { procurement_part: part, assigned_shelf: left, other_shelf: right } = fixture;
    assert.deepEqual(after.balances, [
        { part_id: part, shelf_id: left, quantity: 11 },
        { part_id: part, shelf_id: right, quantity: 1 },
    ]);
    assert.deepEqual(after.movements, [
        [part, left, 'receipt', 3, 0, 3, true, true],
        [part, right, 'receipt', 1, 0, 1, true, true],
        [part, left, 'receipt', 2, 3, 5, false, true],
        [part, left, 'receipt', 6, 5, 11, true, true],
    ]);
    console.log('Verified 10 accepted, 2 rejected, 2 independent manual units, 4 ledger rows, failed draft preserved, and all original row hashes.');
}

const task = Object.hasOwn(suites, mode)
    ? runOperations({
        suite: suites[mode],
        requiredEndpoints: 9,
        script: 'scripts/stockmind-procurement-test-support.php',
        stateInput: ({ original_tails }) => original_tails,
        verifyState,
    })
    : Promise.reject(new Error('Choose orders or shipments.'));

task.catch(error => {
    console.error(error.message);
    process.exitCode = 1;
});
