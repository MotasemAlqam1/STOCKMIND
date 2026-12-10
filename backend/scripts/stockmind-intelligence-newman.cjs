'use strict';

const assert = require('node:assert/strict');
const { runOperations } = require('./stockmind-operations-newman.cjs');

runOperations({
    suite: 'Intelligence',
    requiredEndpoints: 6,
    desktopMode: process.argv.includes('--desktop'),
    script: 'scripts/stockmind-intelligence-test-support.php',
    stateInput: ({ warehouse_id, zero_part, alert_id, main_subscription }) => ({ warehouse_id, zero_part, alert_id, main_subscription }),
    verifyState(before, after, desktopMode) {
        assert.deepEqual(after.protected, before.protected, 'Protected inventory, movements, purchasing, shipments or assignments changed.');
        if (!desktopMode) {
            assert.equal(before.settings, null);
            assert.deepEqual(after.settings, { minimum_stock: 0, safety_stock: 2, target_coverage_days: 20, preferred_supplier_id: null });
            assert.equal(after.settings_count, 1);
            assert.equal(after.alert_read, true);
            assert.equal(after.alert_count, 1);
            assert.equal(after.alert_id, before.alert_id);
            assert.equal(after.subscription_status, 'cancelled');
        }
        console.log('Verified original inventory, procurement, movements, shipments and assignments were unchanged.');
    },
}).catch(error => {
    console.error(error.message);
    process.exitCode = 1;
});
