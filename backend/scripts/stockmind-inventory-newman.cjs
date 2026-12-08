'use strict';

const assert = require('node:assert/strict');
const { runOperations } = require('./stockmind-operations-newman.cjs');

runOperations({
    suite: 'Inventory',
    requiredEndpoints: 10,
    desktopMode: process.argv.includes('--desktop'),
    script: 'scripts/stockmind-inventory-test-support.php',
    stateInput: ({ inventory_tail, movement_tail }) => ({ inventory_tail, movement_tail }),
    verifyState(before, after, desktopMode, fixtures) {
        assert.deepEqual(after.protected, before.protected, 'Original stock, ledger, procurement, history or assignments changed.');
        if (!desktopMode) {
            const { inventory_part, assigned_shelf, other_shelf, foreign_part, foreign_shelf } = fixtures;
            assert.deepEqual(after.balances, [
                { part_id: inventory_part, shelf_id: assigned_shelf, quantity: 2 },
                { part_id: inventory_part, shelf_id: other_shelf, quantity: 10 },
                { part_id: foreign_part, shelf_id: foreign_shelf, quantity: 4 },
            ].sort((a, b) => a.part_id - b.part_id || a.shelf_id - b.shelf_id), 'Committed balance set differs from the fixture contract.');
            const ledger = after.movements.map(row => [row.part_id, row.movement_type, row.quantity, row.issue_reason, row.shipment_allocation_id]);
            assert.deepEqual(ledger, [
                [inventory_part, 'opening_balance', 12, null, null],
                [inventory_part, 'receipt', 5, null, null],
                [inventory_part, 'issue', 3, 'demand', null],
                [inventory_part, 'transfer', 10, null, null],
                [inventory_part, 'adjustment_out', 4, null, null],
                [inventory_part, 'adjustment_in', 3, null, null],
                [inventory_part, 'issue', 2, 'internal_use', null],
                [inventory_part, 'issue', 1, 'other', null],
                [foreign_part, 'opening_balance', 4, null, null],
                [inventory_part, 'receipt', 2, null, null],
            ], 'Committed ledger differs from the fixture contract.');
            console.log('Verified three new balances, ten new immutable movements, and all original row hashes.');
        } else {
            console.log('Verified original stock, ledger, procurement, history and assignment row hashes.');
        }
    },
}).catch(error => {
    console.error(error.message);
    process.exitCode = 1;
});
